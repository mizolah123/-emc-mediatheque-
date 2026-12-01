<?php

namespace App\Tests\Support;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\PenaltyReason;
use App\Service\CirculationService;
use App\Service\LoanService;
use App\Service\PenaltyService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Base des tests d'intégration des règles métier : vraie base MySQL de test,
 * chaque test est annulé en fin d'exécution (DAMA), horloge figée (MockClock).
 */
abstract class DomainTestCase extends KernelTestCase
{
    use ClockSensitiveTrait;
    use ResetDatabase;

    protected const NOW = '2026-03-02 10:00:00';

    protected EntityManagerInterface $em;
    protected Site $siteA;
    protected Site $siteB;
    private int $seq = 0;

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime(self::NOW);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $this->siteA = (new Site())->setName('Site A');
        $this->siteB = (new Site())->setName('Site B');
        $this->em->persist($this->siteA);
        $this->em->persist($this->siteB);
        $this->em->flush();
    }

    protected function loans(): LoanService
    {
        return self::getContainer()->get(LoanService::class);
    }

    protected function reservations(): ReservationService
    {
        return self::getContainer()->get(ReservationService::class);
    }

    protected function circulation(): CirculationService
    {
        return self::getContainer()->get(CirculationService::class);
    }

    protected function penalties(): PenaltyService
    {
        return self::getContainer()->get(PenaltyService::class);
    }

    /** Fait avancer l'horloge de N jours. */
    protected function travel(int $days): void
    {
        self::mockTime(\Symfony\Component\Clock\Clock::get()->now()->modify(sprintf('+%d days', $days)));
    }

    protected function plan(int $maxLoans = 3, int $days = 21, int $renewals = 1): SubscriptionPlan
    {
        $p = (new SubscriptionPlan())->setName('Formule '.++$this->seq)
            ->setMaxLoans($maxLoans)->setLoanDurationDays($days)->setMaxRenewals($renewals);
        $this->em->persist($p);
        $this->em->flush();

        return $p;
    }

    protected function member(?SubscriptionPlan $plan = null, ?Site $home = null, string $endsAt = '+1 year'): Member
    {
        $n = ++$this->seq;
        $user = (new User())->setEmail("m$n@test.local")->setFirstName('Membre')->setLastName((string) $n)
            ->setRoles([User::ROLE_MEMBER])->setPassword('x');
        $m = (new Member())->setUser($user)->setCardNumber(sprintf('T%05d', $n))
            ->setPlan($plan ?? $this->plan())->setHomeSite($home ?? $this->siteA)
            ->setSubscriptionEndsAt((new \DateTimeImmutable(self::NOW))->modify($endsAt));
        $this->em->persist($m);
        $this->em->flush();

        return $m;
    }

    /**
     * Crée une édition et ses exemplaires.
     *
     * @param list<Site> $copySites un exemplaire par site listé
     */
    protected function edition(array $copySites = [], int $replacementPriceCents = 15000): Edition
    {
        $n = ++$this->seq;
        $work = (new Work())->setTitle("Œuvre $n");
        $edition = (new Edition())->setPublisher('Éditeur')->setReplacementPriceCents($replacementPriceCents);
        $work->addEdition($edition);
        $this->em->persist($work);
        foreach ($copySites as $i => $site) {
            $copy = (new Copy())->setBarcode(sprintf('B%04d%02d', $n, $i))->setHomeSite($site);
            $edition->addCopy($copy);
            $this->em->persist($copy);
        }
        $this->em->flush();

        return $edition;
    }

    protected function copyOf(Edition $edition, int $index = 0): Copy
    {
        return $edition->getCopies()->getValues()[$index];
    }

    protected function unpaidPenalty(Member $m, int $cents): Penalty
    {
        $p = (new Penalty())->setMember($m)->setReason(PenaltyReason::Late)->setAmountCents($cents);
        $this->em->persist($p);
        $this->em->flush();

        return $p;
    }

    protected function borrow(Member $m, Edition $e, int $copyIndex = 0, ?Site $site = null): Loan
    {
        $copy = $this->copyOf($e, $copyIndex);

        return $this->loans()->checkout($m, $copy, $site ?? $copy->getCurrentSite());
    }

    /** @return list<Penalty> */
    protected function penaltiesOf(Member $m): array
    {
        return $this->em->getRepository(Penalty::class)->findBy(['member' => $m], ['id' => 'ASC']);
    }
}
