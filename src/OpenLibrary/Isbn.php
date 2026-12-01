<?php

namespace App\OpenLibrary;

/**
 * Validation et normalisation des ISBN (10 et 13), avec contrôle de la clé.
 */
final class Isbn
{
    public static function normalize(string $raw): string
    {
        return strtoupper(preg_replace('/[^0-9Xx]/', '', $raw));
    }

    public static function isValid(string $raw): bool
    {
        $isbn = self::normalize($raw);

        return match (strlen($isbn)) {
            10 => self::isValid10($isbn),
            13 => self::isValid13($isbn),
            default => false,
        };
    }

    /** Convertit en ISBN-13 (forme de stockage). Lève une exception si invalide. */
    public static function toIsbn13(string $raw): string
    {
        $isbn = self::normalize($raw);
        if (!self::isValid($isbn)) {
            throw new \InvalidArgumentException(sprintf('ISBN invalide : « %s ».', $raw));
        }
        if (strlen($isbn) === 13) {
            return $isbn;
        }
        $base = '978'.substr($isbn, 0, 9);

        return $base.self::checkDigit13($base);
    }

    private static function isValid10(string $isbn): bool
    {
        if (!preg_match('/^\d{9}[\dX]$/', $isbn)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 10; ++$i) {
            $v = $isbn[$i] === 'X' ? 10 : (int) $isbn[$i];
            $sum += $v * (10 - $i);
        }

        return $sum % 11 === 0;
    }

    private static function isValid13(string $isbn): bool
    {
        return (bool) preg_match('/^\d{13}$/', $isbn)
            && self::checkDigit13(substr($isbn, 0, 12)) === $isbn[12];
    }

    private static function checkDigit13(string $first12): string
    {
        $sum = 0;
        foreach (str_split($first12) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }

        return (string) ((10 - $sum % 10) % 10);
    }
}
