<?php

namespace App\Enum;

enum TransferStatus: string
{
    case InProgress = 'en_cours';
    case Received = 'recu';
    case Cancelled = 'annule';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'En cours',
            self::Received => 'Reçu',
            self::Cancelled => 'Annulé',
        };
    }
}
