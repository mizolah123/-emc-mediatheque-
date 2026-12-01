<?php

namespace App\Enum;

enum DocumentType: string
{
    case Book = 'livre';
    case Comic = 'bd';
    case Dvd = 'dvd';

    public function label(): string
    {
        return match ($this) {
            self::Book => 'Livre',
            self::Comic => 'Bande dessinée',
            self::Dvd => 'DVD',
        };
    }
}
