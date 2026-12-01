<?php

namespace App\Tests\Service;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Work;
use App\Enum\ContributionRole;
use App\Enum\DocumentType;
use App\OpenLibrary\OpenLibraryClient;
use App\Service\IsbnImportService;
use App\Tests\OpenLibrary\OpenLibraryClientTest;
use App\Tests\Support\DomainTestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class IsbnImportServiceTest extends DomainTestCase
{
    private function service(array $payload): IsbnImportService
    {
        $http = new MockHttpClient(fn () => new MockResponse(json_encode($payload)), 'https://openlibrary.org');
        self::getContainer()->set(OpenLibraryClient::class, new OpenLibraryClient($http, new NullLogger()));

        return self::getContainer()->get(IsbnImportService::class);
    }

    public function testBatchCreatesCompleteRecordsAndReportsTheOthers(): void
    {
        $payload = OpenLibraryClientTest::FANTASTIC_MR_FOX + [
            'ISBN:9782070612758' => ['title' => 'Le Petit Prince'], // pas d'auteur → incomplète
        ];
        $existing = $this->edition([$this->siteA]);
        $existing->setIsbn('9780306406157');
        $this->em->flush();

        $report = $this->service($payload)->importBatch(
            ['0140328726', '9782070612758', '9791000000008', '9780306406157', '123', '9780140328721'],
            $this->siteA, 2, DocumentType::Book,
        );

        self::assertSame(
            ['created', 'incomplete', 'not_found', 'exists', 'invalid', 'duplicate'],
            array_column($report, 'status'),
        );

        $created = $report[0]['edition'];
        self::assertInstanceOf(Edition::class, $created);
        self::assertSame('9780140328721', $created->getIsbn(), 'ISBN-10 converti en ISBN-13');
        self::assertSame('Fantastic Mr. Fox', $created->getWork()->getTitle());
        self::assertSame('Roald Dahl', $created->getWork()->getCreatorsLabel());
        self::assertCount(2, $created->getCopies());
        self::assertStringStartsWith('Œuvre', $existing->getWork()->getTitle(), 'Fiche existante intacte');
    }

    public function testExistingRecordIsNeverOverwrittenButDiffsAreReported(): void
    {
        $edition = $this->edition([$this->siteA]);
        $edition->setIsbn('9780140328721')->setPublisher('Gallimard');
        $this->em->flush();

        $service = $this->service(OpenLibraryClientTest::FANTASTIC_MR_FOX);
        $lookup = $service->lookup('9780140328721');

        self::assertSame($edition, $lookup['existing']);
        self::assertArrayHasKey('publisher', $lookup['diffs']);
        self::assertSame('Gallimard', $lookup['diffs']['publisher']['catalog']);
        self::assertSame('Puffin', $lookup['diffs']['publisher']['openlibrary']);
        self::assertSame('Gallimard', $edition->getPublisher(), 'Rien n\'est modifié sans validation');

        $service->applyDiffs($edition, $lookup['data'], ['publisher']);
        self::assertSame('Puffin', $edition->getPublisher());
        self::assertStringStartsWith('Œuvre', $edition->getWork()->getTitle(), 'Le titre, non coché, reste inchangé');
    }

    public function testSecondEditionOfSameWorkIsAttachedToExistingWork(): void
    {
        $author = (new Contributor())->setName('Roald Dahl');
        $work = (new Work())->setTitle('Fantastic Mr. Fox');
        $work->addContribution((new Contribution())->setContributor($author)->setRole(ContributionRole::Author));
        $this->em->persist($author);
        $this->em->persist($work);
        $this->em->flush();

        $report = $this->service(OpenLibraryClientTest::FANTASTIC_MR_FOX)
            ->importBatch(['9780140328721'], $this->siteB, 1, DocumentType::Book);

        self::assertSame($work, $report[0]['edition']->getWork(), 'Même titre + même auteur = même œuvre (décision n° 1)');
        self::assertCount(1, $this->em->getRepository(Contributor::class)->findBy(['name' => 'Roald Dahl']), 'Pas de doublon de contributeur');
    }
}
