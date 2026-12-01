<?php

namespace App\Enum;

enum PenaltyReason: string
{
    case Late = 'retard';
    case Lost = 'perte';
    case Damaged = 'degradation';

    public function label(): string
    {
        return match ($this) {
            self::Late => 'Retard',
            self::Lost => 'Perte',
            self::Damaged => 'Dégradation',
        };
    }
}
