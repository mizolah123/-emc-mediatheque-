<?php

namespace App\Enum;

enum ContributionRole: string
{
    case Author = 'auteur';
    case Illustrator = 'illustrateur';
    case Writer = 'scenariste';
    case Director = 'realisateur';
    case Translator = 'traducteur';

    public function label(): string
    {
        return match ($this) {
            self::Author => 'Auteur',
            self::Illustrator => 'Illustrateur',
            self::Writer => 'Scénariste',
            self::Director => 'Réalisateur',
            self::Translator => 'Traducteur',
        };
    }
}
