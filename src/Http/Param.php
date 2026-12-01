<?php

namespace App\Http;

use Symfony\Component\HttpFoundation\InputBag;

/**
 * Lecture tolérante des paramètres de requête et de formulaire.
 *
 * InputBag::getInt() et ::getString() de Symfony 7 lèvent une BadRequestException (HTTP 400)
 * pour une chaîne vide (« ?site= », champ de formulaire laissé vide) ou un tableau (« ?q[]=x »).
 * Pour des filtres et des champs facultatifs, la bonne réponse est d'ignorer la valeur.
 */
final class Param
{
    /** Texte nettoyé ; '' si absent ou si ce n'est pas un scalaire. */
    public static function string(InputBag $bag, string $key, int $maxLength = 255): string
    {
        $value = $bag->all()[$key] ?? '';
        if (!is_scalar($value)) {
            return '';
        }

        return mb_substr(trim((string) $value), 0, $maxLength);
    }

    /** Entier positif ou nul, ou null si absent, vide, non numérique ou hors bornes. */
    public static function int(InputBag $bag, string $key, int $min = 0, int $max = PHP_INT_MAX): ?int
    {
        $value = self::string($bag, $key, 20);
        if (!preg_match('/^\d+$/', $value)) {
            return null;
        }
        $int = (int) $value;

        return $int >= $min && $int <= $max ? $int : null;
    }
}
