<?php

namespace App\DataFixtures;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\Transfer;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\ContributionRole;
use App\Enum\CopyStatus;
use App\Enum\DocumentType;
use App\Enum\PenaltyReason;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Service\LibraryPolicy;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Données de démonstration cohérentes avec les règles métier :
 * 2 sites, 3 formules, ~300 œuvres, ~700 exemplaires, 150 adhérents,
 * un an d'historique de prêts, des prêts en cours (dont en retard),
 * des réservations en file, mises de côté et en transit, des pénalités.
 */
class AppFixtures extends Fixture
{
    private Generator $faker;
    private \DateTimeImmutable $now;

    /** @var array<string, Contributor> */
    private array $contributors = [];
    /** @var list<Copy> */
    private array $copies = [];
    /** @var list<Member> */
    private array $members = [];
    /** @var array<int, int> nombre de prêts en cours par adhérent (spl_object_id) */
    private array $openLoans = [];
    private int $barcodeSeq = 0;
    private int $isbnSeq = 0;

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        private readonly LibraryPolicy $policy,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(2026);
        mt_srand(2026);
        $this->now = new \DateTimeImmutable();

        [$siteA, $siteB] = $sites = $this->createSites($manager);
        $plans = $this->createPlans($manager);
        $this->createStaff($manager);
        $this->createMembers($manager, $plans, $sites);
        $this->createCatalog($manager, $sites);
        $manager->flush();

        $this->createLoanHistory($manager);
        $this->createCurrentLoans($manager);
        $this->createReservations($manager, $sites);
        $this->createDemoMemberActivity($manager, $siteA);
        $manager->flush();
    }

    /** @return array{Site, Site} */
    private function createSites(ObjectManager $m): array
    {
        $a = (new Site())->setName('Médiathèque Talborjt')->setAddress('Avenue du Prince Moulay Abdallah, Agadir');
        $b = (new Site())->setName('Médiathèque Hay Mohammadi')->setAddress('Boulevard Abderrahim Bouabid, Agadir');
        $m->persist($a);
        $m->persist($b);

        return [$a, $b];
    }

    /** @return list<SubscriptionPlan> */
    private function createPlans(ObjectManager $m): array
    {
        $plans = [
            (new SubscriptionPlan())->setName('Découverte')->setMaxLoans(3)->setLoanDurationDays(14)->setMaxRenewals(0)->setYearlyPriceCents(5000),
            (new SubscriptionPlan())->setName('Standard')->setMaxLoans(5)->setLoanDurationDays(21)->setMaxRenewals(1)->setYearlyPriceCents(10000),
            (new SubscriptionPlan())->setName('Famille')->setMaxLoans(10)->setLoanDurationDays(28)->setMaxRenewals(2)->setYearlyPriceCents(18000),
        ];
        foreach ($plans as $p) {
            $m->persist($p);
        }

        return $plans;
    }

    private function createStaff(ObjectManager $m): void
    {
        $admin = (new User())->setEmail('admin@mediatheque.test')->setFirstName('Amal')->setLastName('Admin')
            ->setRoles([User::ROLE_ADMIN]);
        $admin->setPassword($this->hasher->hashPassword($admin, 'admin123'));
        $m->persist($admin);

        $lib = (new User())->setEmail('biblio@mediatheque.test')->setFirstName('Brahim')->setLastName('Bibliothécaire')
            ->setRoles([User::ROLE_LIBRARIAN]);
        $lib->setPassword($this->hasher->hashPassword($lib, 'biblio123'));
        $m->persist($lib);
    }

    /**
     * @param list<SubscriptionPlan> $plans
     * @param array{Site, Site}      $sites
     */
    private function createMembers(ObjectManager $m, array $plans, array $sites): void
    {
        // Compte de démo connu
        $demoUser = (new User())->setEmail('adherent@mediatheque.test')->setFirstName('Salma')->setLastName('Adherente')
            ->setRoles([User::ROLE_MEMBER]);
        $demoUser->setPassword($this->hasher->hashPassword($demoUser, 'adherent123'));
        $demo = (new Member())->setUser($demoUser)->setCardNumber('C000001')->setPlan($plans[1])
            ->setHomeSite($sites[0])->setPhone('0612345678')
            ->setCreatedAt($this->now->modify('-400 days'))
            ->setSubscriptionEndsAt($this->now->modify('+200 days')->setTime(0, 0));
        $m->persist($demo);
        $this->members[] = $demo;

        // Un seul hachage réutilisé : les fixtures restent rapides
        $sharedHash = $this->hasher->hashPassword($demoUser, 'password');

        for ($i = 2; $i <= 150; ++$i) {
            $first = $this->faker->firstName();
            $last = $this->faker->lastName();
            $user = (new User())
                ->setEmail(sprintf('%s.%s%d@exemple.test', $this->slug($first), $this->slug($last), $i))
                ->setFirstName($first)->setLastName($last)->setRoles([User::ROLE_MEMBER]);
            $user->setPassword($sharedHash);

            $created = $this->now->modify(sprintf('-%d days', mt_rand(30, 900)));
            // 8 % d'abonnements expirés
            $ends = mt_rand(1, 100) <= 8
                ? $this->now->modify(sprintf('-%d days', mt_rand(5, 60)))
                : $this->now->modify(sprintf('+%d days', mt_rand(10, 365)));

            $member = (new Member())->setUser($user)->setCardNumber(sprintf('C%06d', $i))
                ->setPlan($plans[$this->weighted([25, 55, 20])])
                ->setHomeSite($sites[mt_rand(0, 1)])
                ->setPhone('06'.$this->faker->numerify('########'))
                ->setCreatedAt($created)
                ->setSubscriptionEndsAt($ends->setTime(0, 0));
            $m->persist($member);
            $this->members[] = $member;
        }
    }

    /** @param array{Site, Site} $sites */
    private function createCatalog(ObjectManager $m, array $sites): void
    {
        $works = CatalogData::WORKS;

        // Compléter avec des œuvres fictives pour atteindre ~300 œuvres
        $used = [];
        while (count($works) < 300) {
            $title = $this->faker->randomElement(CatalogData::TITLE_WORDS_A).' '.$this->faker->randomElement(CatalogData::TITLE_WORDS_B);
            if (isset($used[$title])) {
                $title .= ' — tome '.mt_rand(2, 4);
                if (isset($used[$title])) {
                    continue;
                }
            }
            $used[$title] = true;
            $type = ['livre', 'livre', 'livre', 'bd', 'dvd'][mt_rand(0, 4)];
            $role = match ($type) { 'dvd' => 'realisateur', default => 'auteur' };
            $people = [[$this->faker->randomElement(CatalogData::FICTIONAL_AUTHORS), $role]];
            if ($type === 'bd') {
                $people = [[$this->faker->randomElement(CatalogData::FICTIONAL_AUTHORS), 'scenariste'], [$this->faker->randomElement(CatalogData::FICTIONAL_AUTHORS), 'illustrateur']];
            }
            $works[] = [$title, $type, $people, mt_rand(1985, 2025), $this->faker->realText(160)];
        }

        foreach ($works as [$title, $type, $people, $year, $summary]) {
            $work = (new Work())->setTitle($title)->setType(DocumentType::from($type))
                ->setSummary($summary)->setFirstPublishedYear($year);
            $m->persist($work);

            // 1 à 2 éditions par œuvre ; 30 % des œuvres réelles ont 2 éditions (cf. décision « même œuvre »)
            $editionCount = mt_rand(1, 100) <= 30 ? 2 : 1;
            for ($e = 0; $e < $editionCount; ++$e) {
                $edition = (new Edition())
                    ->setIsbn($type === 'dvd' ? null : $this->nextIsbn())
                    ->setPublisher($this->faker->randomElement(CatalogData::PUBLISHERS[$type]))
                    ->setPublishedYear(max(1950, $year) + mt_rand(0, 2025 - max(1950, $year)))
                    ->setLanguage('français')
                    ->setPageCount($type === 'dvd' ? null : mt_rand($type === 'bd' ? 46 : 120, $type === 'bd' ? 64 : 650))
                    ->setReplacementPriceCents(match ($type) { 'bd' => 12000, 'dvd' => 15000, default => mt_rand(6, 25) * 1000 });
                $work->addEdition($edition);

                $position = 0;
                foreach ($people as [$name, $role]) {
                    $roleEnum = ContributionRole::from($role);
                    $c = (new Contribution())->setContributor($this->contributor($m, $name))
                        ->setRole($roleEnum)->setPosition($position++);
                    // Traducteur = propre à l'édition ; les autres rôles = œuvre (uniquement 1re édition)
                    if ($roleEnum === ContributionRole::Translator) {
                        $edition->addContribution($c);
                    } elseif ($e === 0) {
                        $work->addContribution($c);
                    }
                }

                // 1 à 4 exemplaires répartis sur les deux sites
                $copyCount = $this->weighted([35, 35, 20, 10]) + 1;
                for ($k = 0; $k < $copyCount; ++$k) {
                    $site = $sites[($k + mt_rand(0, 1)) % 2];
                    $copy = (new Copy())->setBarcode($this->nextBarcode($site))->setHomeSite($site)
                        ->setAcquiredAt($this->now->modify(sprintf('-%d days', mt_rand(400, 3000))));
                    $edition->addCopy($copy);
                    $m->persist($copy);
                    $this->copies[] = $copy;
                }
            }
        }
    }

    /** Un an de prêts rendus, sans chevauchement par exemplaire. */
    private function createLoanHistory(ObjectManager $m): void
    {
        foreach ($this->copies as $idx => $copy) {
            // ~15 % des exemplaires n'ont jamais circulé (statistique « jamais empruntés »)
            if ($idx % 7 === 3) {
                continue;
            }
            // Popularité : quelques titres très empruntés
            $popular = $idx % 11 === 0;
            $cursor = $this->now->modify(sprintf('-%d days', mt_rand(330, 365)));
            $limit = $this->now->modify('-45 days');

            while (true) {
                $cursor = $cursor->modify(sprintf('+%d days', $popular ? mt_rand(1, 6) : mt_rand(10, 90)));
                if ($cursor >= $limit) {
                    break;
                }
                $member = $this->members[mt_rand(0, count($this->members) - 1)];
                $duration = $member->getPlan()->getLoanDurationDays();
                $loanedAt = $cursor->setTime(mt_rand(9, 18), mt_rand(0, 59));
                $dueAt = $loanedAt->modify(sprintf('+%d days', $duration))->setTime(23, 59, 59);
                // 12 % de retours en retard
                $late = mt_rand(1, 100) <= 12 ? mt_rand(1, 20) : 0;
                $returnedAt = $late > 0
                    ? $dueAt->modify(sprintf('+%d days', $late))->setTime(mt_rand(9, 18), 0)
                    : $loanedAt->modify(sprintf('+%d days', mt_rand(3, $duration)));

                $loan = (new Loan())->setCopy($copy)->setMember($member)->setSite($copy->getHomeSite())
                    ->setLoanedAt($loanedAt)->setDueAt($dueAt)->setReturnedAt($returnedAt);
                $m->persist($loan);

                if ($late > 0) {
                    $p = (new Penalty())->setMember($member)->setLoan($loan)->setReason(PenaltyReason::Late)
                        ->setAmountCents($this->policy->lateFeeFor($late))
                        ->setCreatedAt($returnedAt)
                        ->setPaidAt(mt_rand(1, 100) <= 85 ? $returnedAt->modify('+'.mt_rand(0, 15).' days') : null);
                    $m->persist($p);
                }
                $cursor = $returnedAt;
            }
        }

        // Quelques exemplaires perdus ou abîmés
        foreach ([5, 77, 151, 230, 402] as $i) {
            $copy = $this->copies[$i] ?? null;
            if ($copy === null) {
                continue;
            }
            $copy->setStatus($i % 2 ? CopyStatus::Lost : CopyStatus::Damaged)->setNote('Signalé lors de l\'inventaire');
        }
    }

    private function createCurrentLoans(ObjectManager $m): void
    {
        foreach ($this->copies as $idx => $copy) {
            if ($copy->getStatus() !== CopyStatus::Available || $idx % 7 === 3 || mt_rand(1, 100) > 28) {
                continue;
            }
            $member = $this->pickMemberWithCapacity();
            if ($member === null) {
                break;
            }
            $duration = $member->getPlan()->getLoanDurationDays();
            // ~20 % des prêts en cours sont en retard
            $daysAgo = mt_rand(1, 100) <= 20 ? $duration + mt_rand(1, 25) : mt_rand(0, $duration - 1);
            $loanedAt = $this->now->modify(sprintf('-%d days', $daysAgo))->setTime(mt_rand(9, 18), mt_rand(0, 59));
            $loan = (new Loan())->setCopy($copy)->setMember($member)->setSite($copy->getCurrentSite())
                ->setLoanedAt($loanedAt)
                ->setDueAt($loanedAt->modify(sprintf('+%d days', $duration))->setTime(23, 59, 59));
            $copy->setStatus(CopyStatus::OnLoan);
            $m->persist($loan);
        }
    }

    /** @param array{Site, Site} $sites */
    private function createReservations(ObjectManager $m, array $sites): void
    {
        // File d'attente : éditions dont tous les exemplaires circulants sont prêtés
        $byEdition = [];
        foreach ($this->copies as $copy) {
            $byEdition[spl_object_id($copy->getEdition())][] = $copy;
        }
        $queues = 0;
        foreach ($byEdition as $copies) {
            if ($queues >= 25) {
                break;
            }
            $allOut = array_reduce($copies, fn (bool $c, Copy $x) => $c && $x->getStatus() === CopyStatus::OnLoan, true);
            if (!$allOut) {
                continue;
            }
            ++$queues;
            $n = mt_rand(1, 3);
            for ($i = 0; $i < $n; ++$i) {
                $member = $this->members[mt_rand(1, count($this->members) - 1)];
                $r = (new Reservation())->setMember($member)->setEdition($copies[0]->getEdition())
                    ->setPickupSite($member->getHomeSite())
                    ->setCreatedAt($this->now->modify(sprintf('-%d days', 10 - $i * 3))->setTime(10 + $i, 0));
                $m->persist($r);
            }
        }

        // Réservations prêtes à retirer (exemplaire mis de côté) et en transit
        $ready = 0;
        $transit = 0;
        foreach ($this->copies as $copy) {
            if ($copy->getStatus() !== CopyStatus::Available || mt_rand(1, 100) > 4) {
                continue;
            }
            $member = $this->members[mt_rand(1, count($this->members) - 1)];
            $pickup = $member->getHomeSite();
            $r = (new Reservation())->setMember($member)->setEdition($copy->getEdition())
                ->setPickupSite($pickup)->setAssignedCopy($copy)
                ->setCreatedAt($this->now->modify(sprintf('-%d days', mt_rand(5, 15))));

            if ($copy->getCurrentSite() === $pickup && $ready < 10) {
                $readyAt = $this->now->modify(sprintf('-%d days', mt_rand(0, 5)));
                $r->setStatus(ReservationStatus::Ready)->setReadyAt($readyAt)
                    ->setExpiresAt($readyAt->modify(sprintf('+%d days', $this->policy->getHoldDays()))->setTime(23, 59, 59));
                $copy->setStatus(CopyStatus::OnHold);
                ++$ready;
            } elseif ($copy->getCurrentSite() !== $pickup && $transit < 5) {
                $r->setStatus(ReservationStatus::InTransit);
                $t = (new Transfer())->setCopy($copy)->setFromSite($copy->getCurrentSite())->setToSite($pickup)
                    ->setReservation($r)->setReason('Réservation')
                    ->setSentAt($this->now->modify('-1 day'));
                $copy->setStatus(CopyStatus::InTransit)->setCurrentSite($pickup);
                $m->persist($t);
                ++$transit;
            } else {
                continue;
            }
            $m->persist($r);
        }

        // Historique de transferts reçus
        for ($i = 0; $i < 15; ++$i) {
            $copy = $this->copies[mt_rand(0, count($this->copies) - 1)];
            $from = $copy->getHomeSite() === $sites[0] ? $sites[1] : $sites[0];
            $sent = $this->now->modify(sprintf('-%d days', mt_rand(20, 200)));
            $m->persist((new Transfer())->setCopy($copy)->setFromSite($from)->setToSite($copy->getHomeSite())
                ->setReason('Retour au site propriétaire')->setStatus(TransferStatus::Received)
                ->setSentAt($sent)->setReceivedAt($sent->modify('+2 days')));
        }
    }

    /** Le compte de démo a un prêt en cours, un prêt en retard, une réservation et une pénalité impayée. */
    private function createDemoMemberActivity(ObjectManager $m, Site $site): void
    {
        $demo = $this->members[0];
        $taken = 0;
        foreach ($this->copies as $copy) {
            if ($taken >= 2 || $copy->getStatus() !== CopyStatus::Available || $copy->getCurrentSite() !== $site) {
                continue;
            }
            $daysAgo = $taken === 0 ? 5 : 30;
            $loanedAt = $this->now->modify("-$daysAgo days")->setTime(15, 0);
            $m->persist((new Loan())->setCopy($copy)->setMember($demo)->setSite($site)->setLoanedAt($loanedAt)
                ->setDueAt($loanedAt->modify('+21 days')->setTime(23, 59, 59)));
            $copy->setStatus(CopyStatus::OnLoan);
            ++$taken;
        }

        $m->persist((new Penalty())->setMember($demo)->setReason(PenaltyReason::Late)->setAmountCents(800)
            ->setCreatedAt($this->now->modify('-60 days'))->setNote('Retard de 8 jours'));
    }

    private function pickMemberWithCapacity(): ?Member
    {
        for ($try = 0; $try < 50; ++$try) {
            $member = $this->members[mt_rand(1, count($this->members) - 1)];
            if (!$member->isSubscriptionActive($this->now)) {
                continue;
            }
            $key = spl_object_id($member);
            if (($this->openLoans[$key] ?? 0) < $member->getPlan()->getMaxLoans() - 1) {
                $this->openLoans[$key] = ($this->openLoans[$key] ?? 0) + 1;

                return $member;
            }
        }

        return null;
    }

    private function contributor(ObjectManager $m, string $name): Contributor
    {
        if (!isset($this->contributors[$name])) {
            $this->contributors[$name] = (new Contributor())->setName($name);
            $m->persist($this->contributors[$name]);
        }

        return $this->contributors[$name];
    }

    private function nextBarcode(Site $site): string
    {
        $prefix = str_contains($site->getName(), 'Talborjt') ? 'TB' : 'HM';

        return sprintf('%s%06d', $prefix, ++$this->barcodeSeq);
    }

    /** ISBN-13 syntaxiquement valide (préfixe 979-10 fictif). */
    private function nextIsbn(): string
    {
        $base = sprintf('97910%07d', 1000000 + ++$this->isbnSeq);
        $sum = 0;
        foreach (str_split($base) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }

        return $base.((10 - $sum % 10) % 10);
    }

    /** @param list<int> $weights */
    private function weighted(array $weights): int
    {
        $r = mt_rand(1, array_sum($weights));
        foreach ($weights as $i => $w) {
            if (($r -= $w) <= 0) {
                return $i;
            }
        }

        return 0;
    }

    private function slug(string $s): string
    {
        $s = iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s;

        return strtolower(preg_replace('/[^a-z]/i', '', $s));
    }
}
