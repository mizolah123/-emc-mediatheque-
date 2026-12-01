<?php

namespace App\OpenLibrary;

/**
 * Données bibliographiques normalisées renvoyées par Open Library.
 * Tous les champs peuvent manquer : Open Library est une base collaborative.
 */
final class BookData
{
    /**
     * @param list<array{name: string, key: ?string}> $authors
     * @param list<string>                            $publishers
     */
    public function __construct(
        public readonly string $isbn,
        public readonly ?string $title = null,
        public readonly array $authors = [],
        public readonly array $publishers = [],
        public readonly ?int $publishedYear = null,
        public readonly ?int $pageCount = null,
        public readonly ?string $coverUrl = null,
        public readonly ?string $openLibraryUrl = null,
    ) {
    }

    /** @return list<string> libellés des champs absents */
    public function missingFields(): array
    {
        $missing = [];
        if (!$this->title) { $missing[] = 'titre'; }
        if (!$this->authors) { $missing[] = 'auteurs'; }
        if (!$this->publishers) { $missing[] = 'éditeur'; }
        if (!$this->publishedYear) { $missing[] = 'année'; }
        if (!$this->coverUrl) { $missing[] = 'couverture'; }

        return $missing;
    }

    /** Suffisant pour créer une fiche sans intervention : un titre et au moins un auteur. */
    public function isComplete(): bool
    {
        return $this->title !== null && $this->authors !== [];
    }

    public function publisher(): ?string
    {
        return $this->publishers[0] ?? null;
    }

    /** @return list<string> */
    public function authorNames(): array
    {
        return array_column($this->authors, 'name');
    }
}
