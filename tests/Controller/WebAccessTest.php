<?php

namespace App\Tests\Controller;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\ContributionRole;
use App\Enum\ReservationStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Tests fonctionnels : rôles, catalogue public, espace adhérent.
 */
final class WebAccessTest extends WebTestCase
{
    use ResetDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Site $site;
    private Edition $edition;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->site = (new Site())->setName('Talborjt');
        $this->em->persist($this->site);
        $author = (new Contributor())->setName('Albert Camus');
        $work = (new Work())->setTitle('La Peste');
        $work->addContribution((new Contribution())->setContributor($author)->setRole(ContributionRole::Author));
        $this->edition = (new Edition())->setIsbn('9782070360420')->setPublisher('Folio');
        $work->addEdition($this->edition);
        $copy = (new Copy())->setBarcode('TB000001')->setHomeSite($this->site);
        $this->edition->addCopy($copy);
        foreach ([$author, $work, $copy] as $o) {
            $this->em->persist($o);
        }
        $this->em->flush();
    }

    private function user(string $role): User
    {
        $u = (new User())->setEmail(strtolower(substr($role, 5)).'@test.local')->setFirstName('Test')->setLastName($role)
            ->setRoles([$role])->setPassword('x');
        $this->em->persist($u);
        if ($role === User::ROLE_MEMBER) {
            $plan = (new SubscriptionPlan())->setName('Standard');
            $this->em->persist($plan);
            $this->em->persist((new Member())->setUser($u)->setCardNumber('C1')->setPlan($plan)->setHomeSite($this->site));
        }
        $this->em->flush();

        return $u;
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/login');

        $this->client->request('GET', '/mon-espace');
        self::assertResponseRedirects('/login');
    }

    public function testPublicCatalogueSearchByAuthor(): void
    {
        $crawler = $this->client->request('GET', '/?q=camus');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.doc-card', 'La Peste');
        self::assertSelectorTextContains('.avail', 'Talborjt · 1 dispo');

        $this->client->request('GET', '/?q=inexistant');
        self::assertSelectorTextContains('main', 'Aucun document');
    }

    public function testSearchByIsbn(): void
    {
        $this->client->request('GET', '/?q=978-2-07-036042-0');
        self::assertSelectorTextContains('.doc-card', 'La Peste');
    }

    public function testMemberCannotAccessBackOffice(): void
    {
        $this->client->loginUser($this->user(User::ROLE_MEMBER));

        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/mon-espace');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour');
    }

    public function testLibrarianAccessesBackOfficeButNotAdministration(): void
    {
        $this->client->loginUser($this->user(User::ROLE_LIBRARIAN));

        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/admin/circulation');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/user');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminAccessesAdministration(): void
    {
        $this->client->loginUser($this->user(User::ROLE_ADMIN));

        $this->client->request('GET', '/admin/user');
        self::assertResponseIsSuccessful();
    }

    public function testMemberReservesFromTheCatalogue(): void
    {
        $user = $this->user(User::ROLE_MEMBER);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/oeuvre/'.$this->edition->getWork()->getId());
        $this->client->submit($crawler->selectButton('Réserver')->form());

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'vous attend');

        $reservation = $this->em->getRepository(Reservation::class)->findOneBy(['edition' => $this->edition]);
        self::assertSame(ReservationStatus::Ready, $reservation->getStatus());
    }
}
