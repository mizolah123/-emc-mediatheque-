<?php

namespace App\Tests\Controller;

use App\Controller\Admin\CirculationController;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Exception\BusinessRuleException;
use App\OpenLibrary\OpenLibraryClient;
use App\Tests\OpenLibrary\OpenLibraryClientTest;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Formulaires du back-office : banque de prêt et import Open Library,
 * soumis comme le ferait un bibliothécaire (y compris avec des champs vides ou erronés).
 */
final class BackOfficeFormsTest extends WebTestCase
{
    use ResetDatabase;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Site $site;
    private Copy $copy;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot(); // garder le client Open Library simulé entre deux requêtes
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->site = (new Site())->setName('Talborjt');
        $plan = (new SubscriptionPlan())->setName('Standard')->setMaxLoans(5)->setLoanDurationDays(21);
        $user = (new User())->setEmail('m@test.local')->setFirstName('Salma')->setLastName('A')->setRoles([User::ROLE_MEMBER])->setPassword('x');
        $member = (new Member())->setUser($user)->setCardNumber('C000001')->setPlan($plan)->setHomeSite($this->site);
        $work = (new Work())->setTitle('Antigone');
        $edition = (new Edition())->setIsbn('9780306406157');
        $work->addEdition($edition);
        $this->copy = (new Copy())->setBarcode('TB000001')->setHomeSite($this->site);
        $edition->addCopy($this->copy);
        $librarian = (new User())->setEmail('b@test.local')->setFirstName('B')->setLastName('B')->setRoles([User::ROLE_LIBRARIAN])->setPassword('x');
        foreach ([$this->site, $plan, $member, $work, $this->copy, $librarian] as $o) {
            $this->em->persist($o);
        }
        $this->em->flush();
        $this->client->loginUser($librarian);
    }

    private function desk(array $fields): string
    {
        $crawler = $this->client->request('GET', '/admin/circulation?site='.$this->site->getId());
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/admin/circulation', $fields + ['_token' => $token, 'site' => (string) $this->site->getId()]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        return $this->client->getResponse()->getContent();
    }

    public function testDeskPageWithOddQueryParams(): void
    {
        foreach (['/admin/circulation?site=', '/admin/circulation?site=abc', '/admin/circulation?card=', '/admin/circulation?card=INCONNU', '/admin/circulation?card[]=x'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testCheckoutThenReturnWithEmptyDamageField(): void
    {
        $html = $this->desk(['op' => 'checkout', 'card' => 'c000001', 'barcodes' => "tb000001\nINCONNU"]);
        self::assertStringContainsString('prêté à Salma', $html, 'Carte et code-barres insensibles à la casse');
        self::assertStringContainsString('INCONNU : Code-barres INCONNU inconnu', $html, 'Un code refusé n\'empêche pas les autres');

        $html = $this->desk(['op' => 'return', 'barcode' => 'TB000001', 'damage' => '', 'damage_note' => '']);
        self::assertStringContainsString('Retour de', $html);
        $this->em->clear();
        self::assertSame(CopyStatus::Available, $this->em->find(Copy::class, $this->copy->getId())->getStatus());
    }

    public function testDamagedReturnAcceptsCommaDecimal(): void
    {
        $this->desk(['op' => 'checkout', 'card' => 'C000001', 'barcodes' => 'TB000001']);
        $this->desk(['op' => 'return', 'barcode' => 'TB000001', 'damage' => '12,50', 'damage_note' => 'Couverture déchirée']);

        $penalty = $this->em->getRepository(Penalty::class)->findOneBy([]);
        self::assertSame(1250, $penalty->getAmountCents());
    }

    public function testNegativeDamageIsRejectedAndLoanStaysOpen(): void
    {
        $this->desk(['op' => 'checkout', 'card' => 'C000001', 'barcodes' => 'TB000001']);
        $html = $this->desk(['op' => 'return', 'barcode' => 'TB000001', 'damage' => '-5']);

        self::assertStringContainsString('Montant de dégradation invalide', $html);
        self::assertNull($this->em->getRepository(Loan::class)->findOneBy([])->getReturnedAt());
    }

    public function testEmptyAndUnknownFieldsGiveFriendlyMessages(): void
    {
        // Un DVD sans ISBN : un ISBN vide ne doit surtout pas le réserver (bug corrigé).
        $dvd = (new Work())->setTitle('Casablanca');
        $dvdEdition = new Edition();
        $dvd->addEdition($dvdEdition);
        $dvdCopy = (new Copy())->setBarcode('HM000001')->setHomeSite($this->site);
        $dvdEdition->addCopy($dvdCopy);
        $this->em->persist($dvd);
        $this->em->persist($dvdCopy);
        $this->em->flush();

        self::assertStringContainsString('Carte  inconnue', $this->desk(['op' => 'checkout', 'card' => '', 'barcodes' => 'TB000001']));
        self::assertStringContainsString('Aucun prêt en cours', $this->desk(['op' => 'return', 'barcode' => '']));
        self::assertStringContainsString('Édition introuvable', $this->desk(['op' => 'reserve', 'card' => 'C000001', 'isbn' => '']));
        self::assertStringContainsString('Site inconnu', $this->desk(['op' => 'transfer', 'barcode' => 'TB000001', 'to_site' => '']));
        self::assertStringContainsString('Opération inconnue', $this->desk(['op' => '']));
    }

    /** @return iterable<string, array{string, int}> */
    public static function amounts(): iterable
    {
        yield 'vide' => ['', 0];
        yield 'entier' => ['40', 4000];
        yield 'virgule' => ['12,50', 1250];
        yield 'point' => ['12.5', 1250];
        yield 'espaces' => [' 1 000 ', 100000];
    }

    #[DataProvider('amounts')]
    public function testAmountParsing(string $input, int $cents): void
    {
        self::assertSame($cents, CirculationController::amountCents($input));
    }

    public function testInvalidAmounts(): void
    {
        foreach (['-5', 'abc', '1.234', '20000'] as $bad) {
            try {
                CirculationController::amountCents($bad);
                self::fail("« $bad » aurait dû être refusé");
            } catch (BusinessRuleException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testIsbnPageWithOddQueries(): void
    {
        $this->mockOpenLibrary();
        foreach (['/admin/isbn', '/admin/isbn?isbn=', '/admin/isbn?isbn=abc', '/admin/isbn?isbn[]=1'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
        $this->client->request('GET', '/admin/isbn?isbn=abc');
        self::assertSelectorTextContains('.alert-danger', 'ISBN invalide');
    }

    public function testCreateFromIsbnWithEmptyOptionalFields(): void
    {
        $this->mockOpenLibrary();
        $crawler = $this->client->request('GET', '/admin/isbn?isbn=9780140328721');
        $form = $crawler->selectButton('Créer la fiche')->form();
        $form['publishedYear'] = '';   // bug : un champ numérique vide provoquait une erreur 400
        $form['pageCount'] = '';
        $form['coverUrl'] = 'javascript:alert(1)';
        $this->client->submit($form);

        self::assertResponseRedirects();
        $edition = $this->em->getRepository(Edition::class)->findOneBy(['isbn' => '9780140328721']);
        self::assertSame('Fantastic Mr. Fox', $edition->getWork()->getTitle());
        self::assertNull($edition->getPublishedYear());
        self::assertNull($edition->getCoverUrl(), 'URL non http(s) ignorée');
    }

    public function testBatchImportWithBlankLinesAndGarbage(): void
    {
        $this->mockOpenLibrary();
        $crawler = $this->client->request('GET', '/admin/isbn');
        $form = $crawler->selectButton('Importer le lot')->form();
        $form['isbns'] = "\n\n0140328726\n   \nnimportequoi\n";
        $form['copies'] = '';
        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Créée');
        self::assertSelectorTextContains('table', 'Invalide');
    }

    private function mockOpenLibrary(): void
    {
        $http = new MockHttpClient(fn () => new MockResponse(json_encode(OpenLibraryClientTest::FANTASTIC_MR_FOX)), 'https://openlibrary.org');
        static::getContainer()->set(OpenLibraryClient::class, new OpenLibraryClient($http, new NullLogger()));
    }
}
