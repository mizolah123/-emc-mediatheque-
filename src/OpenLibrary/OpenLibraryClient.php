<?php

namespace App\OpenLibrary;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client de l'API Books d'Open Library (gratuite, sans clé) :
 * GET /api/books?bibkeys=ISBN:a,ISBN:b&format=json&jscmd=data
 * Un seul appel HTTP pour tout un lot d'ISBN.
 */
class OpenLibraryClient
{
    public const BATCH_SIZE = 20;

    public function __construct(
        #[Autowire(service: 'openlibrary.client')] private readonly HttpClientInterface $http,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function findByIsbn(string $isbn13): ?BookData
    {
        return $this->findMany([$isbn13])[$isbn13] ?? null;
    }

    /**
     * @param list<string> $isbns ISBN-13 normalisés
     *
     * @return array<string, BookData> indexé par ISBN ; les ISBN introuvables sont absents
     *
     * @throws OpenLibraryUnavailableException si l'API ne répond pas
     */
    public function findMany(array $isbns): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($isbns)), self::BATCH_SIZE) as $chunk) {
            try {
                $response = $this->http->request('GET', '/api/books', ['query' => [
                    'bibkeys' => implode(',', array_map(fn ($i) => 'ISBN:'.$i, $chunk)),
                    'format' => 'json',
                    'jscmd' => 'data',
                ]]);
                $data = $response->toArray();
            } catch (ExceptionInterface $e) {
                $this->logger->warning('Open Library indisponible : {msg}', ['msg' => $e->getMessage()]);
                throw new OpenLibraryUnavailableException('Open Library ne répond pas pour le moment. Réessayez plus tard ou saisissez la fiche manuellement.', 0, $e);
            }

            foreach ($chunk as $isbn) {
                if (isset($data['ISBN:'.$isbn]) && is_array($data['ISBN:'.$isbn])) {
                    $out[$isbn] = $this->map($isbn, $data['ISBN:'.$isbn]);
                }
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $d */
    private function map(string $isbn, array $d): BookData
    {
        $title = isset($d['title']) ? trim((string) $d['title']) : null;
        if ($title !== null && !empty($d['subtitle'])) {
            $title .= ' : '.trim((string) $d['subtitle']);
        }

        $authors = [];
        foreach ($d['authors'] ?? [] as $a) {
            if (!empty($a['name'])) {
                $key = isset($a['url']) && preg_match('#/authors/(OL\w+)#', (string) $a['url'], $m) ? $m[1] : null;
                $authors[] = ['name' => trim((string) $a['name']), 'key' => $key];
            }
        }

        $publishers = [];
        foreach ($d['publishers'] ?? [] as $p) {
            if (!empty($p['name'])) {
                $publishers[] = trim((string) $p['name']);
            }
        }

        // publish_date est libre : "1997", "March 2003", "2003-05-01"…
        $year = null;
        if (!empty($d['publish_date']) && preg_match('/\b(1[4-9]\d\d|20\d\d)\b/', (string) $d['publish_date'], $m)) {
            $year = (int) $m[1];
        }

        $cover = $d['cover']['large'] ?? $d['cover']['medium'] ?? null;

        return new BookData(
            isbn: $isbn,
            title: $title ?: null,
            authors: $authors,
            publishers: $publishers,
            publishedYear: $year,
            pageCount: isset($d['number_of_pages']) ? (int) $d['number_of_pages'] : null,
            coverUrl: $cover ? str_replace('http://', 'https://', (string) $cover) : null,
            openLibraryUrl: $d['url'] ?? null,
        );
    }
}
