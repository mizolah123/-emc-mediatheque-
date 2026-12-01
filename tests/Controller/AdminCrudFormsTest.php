<?php

namespace App\Tests\Controller;

use App\Entity\Edition;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Entity\Work;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Formulaires CRUD EasyAdmin : une saisie vide ou invalide doit afficher des erreurs
 * de validation (HTTP 422), jamais une erreur serveur.
 */
final class AdminCrudFormsTest extends WebTestCase
{
    use ResetDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = (new User())->setEmail('admin@test.local')->setFirstName('A')->setLastName('A')->setRoles([User::ROLE_ADMIN])->setPassword('x');
        $site = (new Site())->setName('Talborjt');
        $plan = (new SubscriptionPlan())->setName('Standard');
        $work = (new Work())->setTitle('Antigone');
        $work->addEdition((new Edition())->setIsbn('9780306406157'));
        foreach ([$admin, $site, $plan, $work] as $o) {
            $this->em->persist($o);
        }
        $this->em->flush();
        $this->client->loginUser($admin);
    }

    /** @return iterable<string, array{string}> */
    public static function cruds(): iterable
    {
        foreach (['work', 'edition', 'copy', 'contributor', 'contribution', 'member', 'penalty', 'site', 'subscription-plan', 'user'] as $crud) {
            yield $crud => [$crud];
        }
    }

    #[DataProvider('cruds')]
    public function testEmptyNewFormShowsValidationErrors(string $crud): void
    {
        $crawler = $this->client->request('GET', "/admin/$crud/new");
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name]')->form();
        foreach ($form->all() as $name => $field) {
            $isText = $field instanceof \Symfony\Component\DomCrawler\Field\TextareaFormField
                || ($field instanceof \Symfony\Component\DomCrawler\Field\InputFormField && !str_ends_with($name, '[_token]'));
            if ($isText) {
                $form[$name] = '';
            }
        }
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422, "/admin/$crud/new soumis vide doit afficher des erreurs de validation");
        self::assertSelectorExists('.invalid-feedback, .form-error-message, .is-invalid');
    }

    public function testInvalidIsbnIsRejectedByValidation(): void
    {
        $crawler = $this->client->request('GET', '/admin/edition/new');
        $form = $crawler->filter('form[name]')->form();
        $form['Edition[isbn]'] = '12-34';
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'ISBN-10 ou ISBN-13 attendu');
    }

    public function testDuplicateEmailIsRejected(): void
    {
        $crawler = $this->client->request('GET', '/admin/user/new');
        $form = $crawler->filter('form[name]')->form();
        $form['User[email]'] = 'admin@test.local';
        $form['User[firstName]'] = 'X';
        $form['User[lastName]'] = 'Y';
        $form['User[plainPassword]'] = 'motdepasse';
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
    }

    public function testCreateMemberWithAccount(): void
    {
        $crawler = $this->client->request('GET', '/admin/member/new');
        $form = $crawler->filter('form[name]')->form();
        $form['Member[cardNumber]'] = 'C999999';
        $form['Member[user][firstName]'] = 'Nadia';
        $form['Member[user][lastName]'] = 'Benali';
        $form['Member[user][email]'] = 'nadia@test.local';
        $form['Member[user][plainPassword]'] = 'motdepasse';
        $this->client->submit($form);

        self::assertResponseRedirects();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'nadia@test.local']);
        self::assertNotNull($user->getMember());
        self::assertContains(User::ROLE_MEMBER, $user->getRoles());
        self::assertNotSame('motdepasse', $user->getPassword(), 'Mot de passe haché');
    }
}
