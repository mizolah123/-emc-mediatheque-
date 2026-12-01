<?php

namespace App\Service;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\ContributionRole;
use App\Enum\DocumentType;
use App\OpenLibrary\BookData;
use App\OpenLibrary\Isbn;
use App\OpenLibrary\OpenLibraryClient;
use App\Repository\ContributorRepository;
use App\Repository\EditionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création de fiches à partir d'ISBN via Open Library.
 *
 * Politique (cf. docs/DECISIONS.md, question 5) :
 *  - on ne remplace jamais silencieusement une donnée du catalogue ;
 *  - unitaire : formulaire prérempli, champs manquants signalés, validation humaine ;
 *  - ISBN déjà connu : différences affichées, le bibliothécaire choisit champ par champ ;
 *  - lot : fiches complètes créées, les autres listées dans un rapport.
 */
final class IsbnImportService
{
    public const FIELDS = ['title' => 'Titre', 'authors' => 'Auteurs', 'publisher' => 'Éditeur', 'publishedYear' => 'Année', 'pageCount' => 'Pages', 'coverUrl' => 'Couverture'];

    public function __construct(
        private readonly \App\Service\Transaction $tx,
        private readonly OpenLibraryClient $client,
        private readonly EditionRepository $editions,
        private readonly ContributorRepository $contributors,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array{isbn: string, data: ?BookData, existing: ?Edition, diffs: array<string, array{label: string, catalog: mixed, openlibrary: mixed}>}
     *
     * @throws \InvalidArgumentException ISBN invalide
     */
    public function lookup(string $raw): array
    {
        $isbn = Isbn::toIsbn13($raw);
        $data = $this->client->findByIsbn($isbn);
        $existing = $this->findExisting($isbn, $raw);

        return [
            'isbn' => $isbn,
            'data' => $data,
            'existing' => $existing,
            'diffs' => $existing && $data ? $this->diff($existing, $data) : [],
        ];
    }

    /**
     * Crée œuvre + édition + exemplaires depuis le formulaire validé par le bibliothécaire.
     *
     * @param array{isbn: string, title: string, authors?: ?string, publisher?: ?string, publishedYear?: ?int, pageCount?: ?int, coverUrl?: ?string, type?: ?string, authorKeys?: array<string, string>} $f
     */
    public function create(array $f, Site $site, int $copies): Edition
    {
        $isbn = Isbn::toIsbn13($f['isbn']);
        if ($this->findExisting($isbn, $f['isbn'])) {
            throw new \InvalidArgumentException('Cet ISBN existe déjà au catalogue.');
        }
        $title = trim($f['title']);
        if ($title === '') {
            throw new \InvalidArgumentException('Le titre est obligatoire.');
        }
        $authors = $this->splitNames($f['authors'] ?? '');

        return $this->tx->run(function () use ($f, $isbn, $title, $authors, $site, $copies): Edition {
            $type = DocumentType::tryFrom((string) ($f['type'] ?? '')) ?? DocumentType::Book;
            $work = $this->findSameWork($title, $authors);
            if ($work === null) {
                $work = (new Work())->setTitle($title)->setType($type)->setFirstPublishedYear($f['publishedYear'] ?? null);
                foreach ($authors as $i => $name) {
                    $work->addContribution((new Contribution())->setRole(ContributionRole::Author)->setPosition($i)
                        ->setContributor($this->contributor($name, $f['authorKeys'][$name] ?? null)));
                }
                $this->em->persist($work);
            }

            $edition = (new Edition())->setIsbn($isbn)
                ->setPublisher($f['publisher'] ?? null ?: null)
                ->setPublishedYear($f['publishedYear'] ?? null ?: null)
                ->setPageCount($f['pageCount'] ?? null ?: null)
                ->setCoverUrl($f['coverUrl'] ?? null ?: null);
            $work->addEdition($edition);
            $this->em->persist($edition);

            $next = $this->nextImportBarcodeNumber();
            for ($i = 0; $i < $copies; ++$i) {
                $copy = (new Copy())->setBarcode(sprintf('EX%06d', $next + $i))->setHomeSite($site);
                $edition->addCopy($copy);
                $this->em->persist($copy);
            }

            $this->em->flush();

            return $edition;
        });
    }

    /**
     * Applique les champs choisis par le bibliothécaire sur une édition existante.
     *
     * @param list<string> $fields
     */
    public function applyDiffs(Edition $edition, BookData $data, array $fields): void
    {
        $work = $edition->getWork();
        foreach ($fields as $field) {
            match ($field) {
                'title' => $data->title ? $work->setTitle($data->title) : null,
                'publisher' => $edition->setPublisher($data->publisher()),
                'publishedYear' => $edition->setPublishedYear($data->publishedYear),
                'pageCount' => $edition->setPageCount($data->pageCount),
                'coverUrl' => $edition->setCoverUrl($data->coverUrl),
                'authors' => $this->replaceAuthors($work, $data),
                default => null,
            };
        }
        $this->em->flush();
    }

    /**
     * Import par lot.
     *
     * @param list<string> $rawIsbns
     *
     * @return list<array{input: string, isbn: ?string, status: string, message: string, edition: ?Edition}>
     */
    public function importBatch(array $rawIsbns, Site $site, int $copies, DocumentType $type): array
    {
        $report = [];
        $valid = [];
        foreach ($rawIsbns as $raw) {
            $raw = trim($raw);
            if ($raw === '') {
                continue;
            }
            if (!Isbn::isValid($raw)) {
                $report[$raw] = ['input' => $raw, 'isbn' => null, 'status' => 'invalid', 'message' => 'ISBN invalide (clé de contrôle incorrecte ou longueur erronée).', 'edition' => null];
                continue;
            }
            $isbn = Isbn::toIsbn13($raw);
            if (isset($valid[$isbn])) {
                $report[$raw] = ['input' => $raw, 'isbn' => $isbn, 'status' => 'duplicate', 'message' => 'Doublon dans le lot.', 'edition' => null];
                continue;
            }
            $valid[$isbn] = $raw;
        }

        $found = $valid ? $this->client->findMany(array_keys($valid)) : [];

        foreach ($valid as $isbn => $raw) {
            $existing = $this->findExisting($isbn, $raw);
            $data = $found[$isbn] ?? null;
            if ($existing) {
                $diffs = $data ? $this->diff($existing, $data) : [];
                $report[$raw] = ['input' => $raw, 'isbn' => $isbn, 'status' => 'exists',
                    'message' => $diffs ? sprintf('Déjà au catalogue ; écarts avec Open Library : %s. Non modifié.', implode(', ', array_column($diffs, 'label'))) : 'Déjà au catalogue, données identiques.',
                    'edition' => $existing];
                continue;
            }
            if ($data === null) {
                $report[$raw] = ['input' => $raw, 'isbn' => $isbn, 'status' => 'not_found', 'message' => 'Introuvable sur Open Library : saisie manuelle nécessaire.', 'edition' => null];
                continue;
            }
            if (!$data->isComplete()) {
                $report[$raw] = ['input' => $raw, 'isbn' => $isbn, 'status' => 'incomplete',
                    'message' => sprintf('Fiche incomplète (manque : %s) : à valider à l\'unité.', implode(', ', $data->missingFields())), 'edition' => null];
                continue;
            }

            $edition = $this->create($this->formDataFrom($data, $type), $site, $copies);
            $missing = $data->missingFields();
            $report[$raw] = ['input' => $raw, 'isbn' => $isbn, 'status' => 'created',
                'message' => 'Créée'.($missing ? sprintf(' (non renseigné : %s)', implode(', ', $missing)) : '').'.', 'edition' => $edition];
        }

        // Conserver l'ordre de saisie
        $ordered = [];
        foreach ($rawIsbns as $raw) {
            if (isset($report[trim($raw)])) {
                $ordered[] = $report[trim($raw)];
                unset($report[trim($raw)]);
            }
        }

        return $ordered;
    }

    /** @return array{isbn: string, title: string, authors: string, publisher: ?string, publishedYear: ?int, pageCount: ?int, coverUrl: ?string, type: string, authorKeys: array<string, string>} */
    public function formDataFrom(BookData $d, DocumentType $type = DocumentType::Book): array
    {
        $keys = [];
        foreach ($d->authors as $a) {
            if ($a['key']) {
                $keys[$a['name']] = $a['key'];
            }
        }

        return [
            'isbn' => $d->isbn, 'title' => (string) $d->title, 'authors' => implode(', ', $d->authorNames()),
            'publisher' => $d->publisher(), 'publishedYear' => $d->publishedYear, 'pageCount' => $d->pageCount,
            'coverUrl' => $d->coverUrl, 'type' => $type->value, 'authorKeys' => $keys,
        ];
    }

    /** @return array<string, array{label: string, catalog: mixed, openlibrary: mixed}> */
    public function diff(Edition $e, BookData $d): array
    {
        $work = $e->getWork();
        $catalogAuthors = [];
        foreach ($work->getContributions() as $c) {
            if ($c->getRole() === ContributionRole::Author) {
                $catalogAuthors[] = $c->getContributor()->getName();
            }
        }
        $pairs = [
            'title' => [$work->getTitle(), $d->title],
            'authors' => [implode(', ', $catalogAuthors), implode(', ', $d->authorNames())],
            'publisher' => [$e->getPublisher(), $d->publisher()],
            'publishedYear' => [$e->getPublishedYear(), $d->publishedYear],
            'pageCount' => [$e->getPageCount(), $d->pageCount],
            'coverUrl' => [$e->getCoverUrl(), $d->coverUrl],
        ];

        $diffs = [];
        foreach ($pairs as $field => [$catalog, $ol]) {
            // Une valeur absente d'Open Library n'est pas un écart : on ne propose pas d'effacer.
            if ($ol === null || $ol === '') {
                continue;
            }
            if ($this->normalizeForCompare($catalog) !== $this->normalizeForCompare($ol)) {
                $diffs[$field] = ['label' => self::FIELDS[$field], 'catalog' => $catalog, 'openlibrary' => $ol];
            }
        }

        return $diffs;
    }

    private function findExisting(string $isbn13, string $raw): ?Edition
    {
        $isbn10 = Isbn::normalize($raw);

        return $this->editions->findOneBy(['isbn' => $isbn13])
            ?? (strlen($isbn10) === 10 ? $this->editions->findOneBy(['isbn' => $isbn10]) : null);
    }

    /** Deux éditions d'un même titre par un même auteur = même œuvre (décision n° 1). */
    private function findSameWork(string $title, array $authors): ?Work
    {
        if ($authors === []) {
            return null;
        }
        $candidates = $this->em->getRepository(Work::class)->createQueryBuilder('w')
            ->join('w.contributions', 'c')->join('c.contributor', 'p')
            ->andWhere('LOWER(w.title) = LOWER(:t)')->setParameter('t', $title)
            ->andWhere('p.name IN (:a)')->setParameter('a', $authors)
            ->setMaxResults(1)->getQuery()->getResult();

        return $candidates[0] ?? null;
    }

    private function contributor(string $name, ?string $olKey): Contributor
    {
        $c = ($olKey ? $this->contributors->findOneBy(['openLibraryKey' => $olKey]) : null)
            ?? $this->contributors->findOneBy(['name' => $name]);
        if ($c === null) {
            $c = (new Contributor())->setName($name);
            $this->em->persist($c);
        }
        if ($olKey && !$c->getOpenLibraryKey()) {
            $c->setOpenLibraryKey($olKey);
        }

        return $c;
    }

    private function replaceAuthors(Work $work, BookData $data): void
    {
        foreach ($work->getContributions()->toArray() as $c) {
            if ($c->getRole() === ContributionRole::Author) {
                $work->removeContribution($c);
                $this->em->remove($c);
            }
        }
        foreach ($data->authors as $i => $a) {
            $work->addContribution((new Contribution())->setRole(ContributionRole::Author)->setPosition($i)
                ->setContributor($this->contributor($a['name'], $a['key'])));
        }
    }

    /** @return list<string> */
    private function splitNames(?string $s): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;]+/', (string) $s))));
    }

    private function nextImportBarcodeNumber(): int
    {
        $max = $this->em->getConnection()->fetchOne("SELECT MAX(CAST(SUBSTRING(barcode, 3) AS UNSIGNED)) FROM copy_item WHERE barcode LIKE 'EX%'");

        return ((int) $max) + 1;
    }

    private function normalizeForCompare(mixed $v): string
    {
        $s = mb_strtolower(trim((string) $v));

        return preg_replace('/\s+/', ' ', $s);
    }
}
