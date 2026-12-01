<?php

namespace App\Tests\Controller;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\ContributionRole;
use App\Enum\DocumentType;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Champs du catalogue public : recherche, filtres type et site, pagination.
 * Aucune saisie, même vide ou fantaisiste, ne doit produire une erreur.
 */
final class CatalogInputTest extends WebTestCase
{
    use ResetDatabase;

    private KernelBrowser $client;
    private Site $talborjt;
    private Site $hay;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $this->talborjt = (new Site())->setName('Médiathèque Talborjt');
        $this->hay = (new Site())->setName('Médiathèque Hay Mohammadi');
        $em->persist($this->talborjt);
        $em->persist($this->hay);

        $anouilh = (new Contributor())->setName('Jean Anouilh');
        $em->persist($anouilh);
        $make = function (string $title, DocumentType $type, Site $site, ?Contributor $author = null) use ($em): void {
            $w = (new Work())->setTitle($title)->setType($type);
            if ($author) {
                $w->addContribution((new Contribution())->setContributor($author)->setRole(ContributionRole::Author));
            }
            $e = (new Edition())->setPublisher('Éditeur test');
            $w->addEdition($e);
            $c = (new Copy())->setBarcode('X'.substr(md5($title), 0, 8))->setHomeSite($site);
            $e->addCopy($c);
            $em->persist($w);
            $em->persist($c);
        };
        $make('Antigone', DocumentType::Book, $this->talborjt, $anouilh);
        $make('Astérix le Gaulois', DocumentType::Comic, $this->hay);
        $make('Casablanca', DocumentType::Dvd, $this->hay);
        for ($i = 1; $i <= 25; ++$i) {
            $make(sprintf('Zzz roman %02d', $i), DocumentType::Book, $this->talborjt);
        }
        $em->flush();
    }

    /** @return iterable<string, array{string}> */
    public static function oddInputs(): iterable
    {
        yield 'site vide (bug signalé)' => ['/?q=antigone&site='];
        yield 'page vide' => ['/?page='];
        yield 'page non numérique' => ['/?page=abc'];
        yield 'page négative' => ['/?page=-3'];
        yield 'page au-delà de la fin' => ['/?page=999'];
        yield 'site non numérique' => ['/?site=abc'];
        yield 'site inexistant' => ['/?site=99999'];
        yield 'type inconnu' => ['/?type=xyz'];
        yield 'type vide' => ['/?type='];
        yield 'q en tableau' => ['/?q[]=x'];
        yield 'type en tableau' => ['/?type[]=livre'];
        yield 'site en tableau' => ['/?site[]=1'];
        yield 'joker SQL %' => ['/?q=%25'];
        yield 'joker SQL _' => ['/?q=_'];
        yield 'apostrophe' => ['/?q=l%27art'];
        yield 'balises HTML' => ['/?q=%3Cscript%3Ealert(1)%3C/script%3E'];
        yield 'très longue recherche' => ['/?q='.str_repeat('a', 5000)];
        yield 'espaces seuls' => ['/?q=%20%20%20'];
    }

    #[DataProvider('oddInputs')]
    public function testOddInputsNeverBreakTheCatalogue(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public function testSearchIsCaseAndAccentFriendlyOnTitle(): void
    {
        $this->client->request('GET', '/?q=antigone&site=');
        self::assertSelectorTextContains('.doc-grid', 'Antigone');
        self::assertSelectorCount(1, '.doc-card');
    }

    public function testSearchByAuthor(): void
    {
        $this->client->request('GET', '/?q=anouilh');
        self::assertSelectorTextContains('.doc-grid', 'Antigone');
    }

    public function testSqlWildcardIsSearchedLiterally(): void
    {
        $this->client->request('GET', '/?q=%25');
        self::assertSelectorNotExists('.doc-card');
    }

    public function testHtmlInSearchIsEscaped(): void
    {
        $this->client->request('GET', '/?q=%3Cscript%3Ealert(1)%3C/script%3E');
        self::assertStringNotContainsString('<script>alert(1)</script>', $this->client->getResponse()->getContent());
    }

    public function testTypeFilter(): void
    {
        $this->client->request('GET', '/?type=dvd');
        self::assertSelectorCount(1, '.doc-card');
        self::assertSelectorTextContains('.doc-grid', 'Casablanca');
    }

    public function testSiteFilterKeepsOnlyDocumentsAvailableThere(): void
    {
        $this->client->request('GET', '/?site='.$this->hay->getId());
        self::assertSelectorCount(2, '.doc-card');
        self::assertSelectorTextNotContains('.doc-grid', 'Antigone');
    }

    public function testPaginationAndOutOfRangePage(): void
    {
        $this->client->request('GET', '/?page=2');
        self::assertSelectorCount(8, '.doc-card', '28 documents : 20 en page 1, 8 en page 2');

        $this->client->request('GET', '/?page=999');
        self::assertSelectorCount(8, '.doc-card', 'Une page trop loin affiche la dernière');
    }

    public function testNoResultMessage(): void
    {
        $this->client->request('GET', '/?q=introuvable');
        self::assertSelectorTextContains('main', 'Aucun document');
    }
}
