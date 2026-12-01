<?php

namespace App\Tests\OpenLibrary;

use App\OpenLibrary\OpenLibraryClient;
use App\OpenLibrary\OpenLibraryUnavailableException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Le client est testé contre des réponses enregistrées : aucun appel réseau en test.
 */
final class OpenLibraryClientTest extends TestCase
{
    public const FANTASTIC_MR_FOX = [
        'ISBN:9780140328721' => [
            'url' => 'https://openlibrary.org/books/OL7353617M/Fantastic_Mr._Fox',
            'title' => 'Fantastic Mr. Fox',
            'authors' => [['url' => 'https://openlibrary.org/authors/OL34184A/Roald_Dahl', 'name' => 'Roald Dahl']],
            'publishers' => [['name' => 'Puffin']],
            'publish_date' => 'October 1, 1988',
            'number_of_pages' => 96,
            'cover' => ['small' => 'https://covers.openlibrary.org/b/id/8739161-S.jpg', 'large' => 'https://covers.openlibrary.org/b/id/8739161-L.jpg'],
        ],
    ];

    public function testMapsOpenLibraryPayload(): void
    {
        $requested = null;
        $http = new MockHttpClient(function (string $method, string $url) use (&$requested) {
            $requested = $url;

            return new MockResponse(json_encode(self::FANTASTIC_MR_FOX));
        }, 'https://openlibrary.org');

        $book = (new OpenLibraryClient($http, new NullLogger()))->findByIsbn('9780140328721');

        self::assertStringContainsString('bibkeys=ISBN:9780140328721', $requested);
        self::assertStringContainsString('jscmd=data', $requested);
        self::assertSame('Fantastic Mr. Fox', $book->title);
        self::assertSame(['Roald Dahl'], $book->authorNames());
        self::assertSame('OL34184A', $book->authors[0]['key']);
        self::assertSame('Puffin', $book->publisher());
        self::assertSame(1988, $book->publishedYear, 'Année extraite d\'une date libre');
        self::assertSame(96, $book->pageCount);
        self::assertSame('https://covers.openlibrary.org/b/id/8739161-L.jpg', $book->coverUrl);
        self::assertTrue($book->isComplete());
        self::assertSame([], $book->missingFields());
    }

    public function testIncompleteRecordReportsMissingFields(): void
    {
        $http = new MockHttpClient(new MockResponse(json_encode(['ISBN:9782070612758' => ['title' => 'Le Petit Prince']])), 'https://openlibrary.org');

        $book = (new OpenLibraryClient($http, new NullLogger()))->findByIsbn('9782070612758');

        self::assertFalse($book->isComplete());
        self::assertSame(['auteurs', 'éditeur', 'année', 'couverture'], $book->missingFields());
    }

    public function testUnknownIsbnReturnsNull(): void
    {
        $http = new MockHttpClient(new MockResponse('{}'), 'https://openlibrary.org');

        self::assertNull((new OpenLibraryClient($http, new NullLogger()))->findByIsbn('9791000000000'));
    }

    public function testBatchUsesOneRequestPerChunk(): void
    {
        $calls = 0;
        $http = new MockHttpClient(function () use (&$calls) {
            ++$calls;

            return new MockResponse(json_encode(self::FANTASTIC_MR_FOX));
        }, 'https://openlibrary.org');

        $isbns = array_merge(['9780140328721'], array_map(fn ($i) => sprintf('97910000%05d', $i), range(1, 24)));
        $found = (new OpenLibraryClient($http, new NullLogger()))->findMany($isbns);

        self::assertSame(2, $calls, '25 ISBN = 2 appels (lots de 20)');
        // Attention : PHP convertit les clés numériques en entiers
        self::assertSame(['9780140328721'], array_map('strval', array_keys($found)));
    }

    public function testServerErrorRaisesUnavailableException(): void
    {
        $http = new MockHttpClient(new MockResponse('oops', ['http_code' => 503]), 'https://openlibrary.org');

        $this->expectException(OpenLibraryUnavailableException::class);
        (new OpenLibraryClient($http, new NullLogger()))->findByIsbn('9780140328721');
    }
}
