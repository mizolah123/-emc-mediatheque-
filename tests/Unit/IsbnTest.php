<?php

namespace App\Tests\Unit;

use App\OpenLibrary\Isbn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IsbnTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function samples(): iterable
    {
        yield 'ISBN-13 valide' => ['9780140328721', true];
        yield 'ISBN-13 avec tirets' => ['978-0-14-032872-1', true];
        yield 'ISBN-10 valide' => ['0140328726', true];
        yield 'ISBN-10 avec X' => ['080442957X', true];
        yield 'clé ISBN-13 fausse' => ['9780140328722', false];
        yield 'clé ISBN-10 fausse' => ['0140328727', false];
        yield 'trop court' => ['12345', false];
        yield 'texte' => ['abc', false];
    }

    #[DataProvider('samples')]
    public function testValidation(string $isbn, bool $expected): void
    {
        self::assertSame($expected, Isbn::isValid($isbn));
    }

    public function testIsbn10IsConvertedTo13(): void
    {
        self::assertSame('9780140328721', Isbn::toIsbn13('0-14-032872-6'));
        self::assertSame('9780804429573', Isbn::toIsbn13('080442957X'));
    }

    public function testInvalidIsbnThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Isbn::toIsbn13('9780140328722');
    }
}
