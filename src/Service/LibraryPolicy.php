<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Paramètres réglementaires du réseau (configurables dans config/services.yaml).
 */
final class LibraryPolicy
{
    public function __construct(
        #[Autowire('%app.late_fee_per_day_cents%')] private readonly int $lateFeePerDayCents = 100,
        #[Autowire('%app.late_fee_cap_cents%')] private readonly int $lateFeeCapCents = 3000,
        #[Autowire('%app.hold_days%')] private readonly int $holdDays = 7,
        #[Autowire('%app.blocking_debt_cents%')] private readonly int $blockingDebtCents = 5000,
    ) {
    }

    /** Pénalité de retard pour un prêt : X par jour, plafonnée. */
    public function lateFeeFor(int $daysLate): int
    {
        if ($daysLate <= 0) {
            return 0;
        }

        return min($daysLate * $this->lateFeePerDayCents, $this->lateFeeCapCents);
    }

    public function getLateFeePerDayCents(): int { return $this->lateFeePerDayCents; }
    public function getLateFeeCapCents(): int { return $this->lateFeeCapCents; }

    /** Nombre de jours pendant lesquels un document réservé reste mis de côté. */
    public function getHoldDays(): int { return $this->holdDays; }

    /** Au-delà de ce montant de pénalités impayées, l'adhérent ne peut plus emprunter ni réserver. */
    public function getBlockingDebtCents(): int { return $this->blockingDebtCents; }
}
