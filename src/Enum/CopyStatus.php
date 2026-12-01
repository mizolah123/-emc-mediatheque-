<?php

namespace App\Enum;

/**
 * Cycle de vie d'un exemplaire physique.
 *
 * available -> on_loan -> available | on_hold | in_transit
 * in_transit -> on_hold | available
 * on_hold -> on_loan | available
 * any -> lost | damaged | withdrawn
 */
enum CopyStatus: string
{
    case Available = 'disponible';
    case OnLoan = 'prete';
    case OnHold = 'mis_de_cote';
    case InTransit = 'en_transit';
    case Lost = 'perdu';
    case Damaged = 'abime';
    case Withdrawn = 'retire';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponible',
            self::OnLoan => 'Prêté',
            self::OnHold => 'Mis de côté',
            self::InTransit => 'En transit',
            self::Lost => 'Perdu',
            self::Damaged => 'Abîmé',
            self::Withdrawn => 'Retiré',
        };
    }

    public function isCirculating(): bool
    {
        return !in_array($this, [self::Lost, self::Damaged, self::Withdrawn], true);
    }
}
