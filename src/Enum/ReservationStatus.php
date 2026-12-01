<?php

namespace App\Enum;

enum ReservationStatus: string
{
    case Waiting = 'en_attente';     // dans la file
    case InTransit = 'en_transit';   // exemplaire attribué, en route vers le site de retrait
    case Ready = 'a_retirer';        // exemplaire mis de côté au site de retrait
    case Fulfilled = 'honoree';      // l'adhérent a emprunté le document
    case Cancelled = 'annulee';
    case Expired = 'expiree';        // pas retiré dans le délai

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'En attente',
            self::InTransit => 'En transit',
            self::Ready => 'À retirer',
            self::Fulfilled => 'Honorée',
            self::Cancelled => 'Annulée',
            self::Expired => 'Expirée',
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [self::Waiting, self::InTransit, self::Ready], true);
    }
}
