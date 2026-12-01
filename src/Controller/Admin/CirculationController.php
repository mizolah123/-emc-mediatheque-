<?php

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Entity\Site;
use App\Exception\BusinessRuleException;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\LoanRepository;
use App\Repository\MemberRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Service\CirculationService;
use App\Service\LoanService;
use App\Service\PenaltyService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Banque de prêt : écran guichet du bibliothécaire (prêt, retour, réservation, transfert).
 * Toutes les opérations passent par les services métier.
 */
class CirculationController extends AbstractController
{
    public function __construct(
        private readonly \App\Service\Transaction $tx,
        private readonly SiteRepository $sites,
        private readonly MemberRepository $members,
        private readonly CopyRepository $copies,
        private readonly EditionRepository $editions,
        private readonly LoanRepository $loanRepo,
        private readonly ReservationRepository $reservationRepo,
        private readonly LoanService $loans,
        private readonly ReservationService $reservations,
        private readonly CirculationService $circulation,
        private readonly PenaltyService $penalties,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[AdminRoute(path: '/circulation', name: 'circulation', options: ['methods' => ['GET', 'POST']])]
    public function desk(Request $request): Response
    {
        $session = $request->getSession();
        $site = $this->resolveSite($request);
        $session->set('desk_site', $site->getId());

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('circulation', (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');
            } else {
                $this->handle($request, $site);
            }

            return $this->redirectToRoute('admin_circulation', array_filter(['card' => $request->request->get('card')]));
        }

        $member = null;
        $card = trim((string) $request->query->get('card', ''));
        if ($card !== '') {
            $member = $this->members->findOneBy(['cardNumber' => strtoupper($card)]);
            if ($member === null) {
                $this->addFlash('warning', sprintf('Aucun adhérent avec la carte %s.', $card));
            }
        }

        return $this->render('admin/circulation.html.twig', [
            'sites' => $this->sites->findBy([], ['name' => 'ASC']),
            'site' => $site,
            'member' => $member,
            'memberLoans' => $member ? $this->loanRepo->findOpenForMember($member) : [],
            'memberReservations' => $member ? $this->reservationRepo->findActiveForMember($member) : [],
            'memberDebt' => $member ? $this->penalties->unpaidTotalCents($member) / 100 : 0,
            'memberBlocked' => $member && $this->penalties->isBlocked($member),
        ]);
    }

    private function handle(Request $request, Site $site): void
    {
        $r = $request->request;
        try {
            match ($r->get('op')) {
                'checkout' => $this->checkout(strtoupper(trim((string) $r->get('card'))), (string) $r->get('barcodes'), $site),
                'return' => $this->doReturn((string) $r->get('barcode'), $site, (float) $r->get('damage', 0), $r->get('damage_note')),
                'reserve' => $this->reserve(strtoupper(trim((string) $r->get('card'))), (string) $r->get('isbn'), $site),
                'transfer' => $this->transfer((string) $r->get('barcode'), (int) $r->get('to_site')),
                default => throw new BusinessRuleException('Opération inconnue.'),
            };
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }
    }

    private function checkout(string $card, string $barcodes, Site $site): void
    {
        $member = $this->members->findOneBy(['cardNumber' => $card])
            ?? throw new BusinessRuleException(sprintf('Carte %s inconnue.', $card));

        foreach (preg_split('/[\s,;]+/', $barcodes, -1, PREG_SPLIT_NO_EMPTY) as $barcode) {
            $barcode = strtoupper($barcode);
            try {
                $copy = $this->copies->findOneBy(['barcode' => $barcode])
                    ?? throw new BusinessRuleException(sprintf('Code-barres %s inconnu.', $barcode));
                $loan = $this->loans->checkout($member, $copy, $site);
                $this->addFlash('success', sprintf('%s prêté à %s jusqu\'au %s.', $copy, $member->getFullName(), $loan->getDueAt()->format('d/m/Y')));
            } catch (BusinessRuleException $e) {
                $this->addFlash('danger', sprintf('%s : %s', $barcode, $e->getMessage()));
            }
        }
    }

    private function doReturn(string $barcode, Site $site, float $damage, ?string $note): void
    {
        $barcode = strtoupper(trim($barcode));
        $loan = $this->loanRepo->findOpenForCopyBarcode($barcode)
            ?? throw new BusinessRuleException(sprintf('Aucun prêt en cours pour l\'exemplaire %s.', $barcode));
        $late = $loan->getDaysLate(new \DateTimeImmutable());
        $this->loans->return($loan, $site, (int) round($damage * 100), $note ?: null);

        $copy = $loan->getCopy();
        $msg = sprintf('Retour de %s enregistré', $copy);
        if ($late > 0) {
            $msg .= sprintf(' — %d jour(s) de retard, pénalité appliquée', $late);
        }
        $msg .= sprintf('. Nouvel état : %s', $copy->getStatus()->label());
        if ($copy->getStatus()->value === 'mis_de_cote') {
            $msg .= ' (à ranger sur l\'étagère des réservations)';
        } elseif ($copy->getStatus()->value === 'en_transit') {
            $msg .= sprintf(' → à envoyer vers %s', $copy->getCurrentSite());
        }
        $this->addFlash('success', $msg.'.');
    }

    private function reserve(string $card, string $isbnOrId, Site $site): void
    {
        $member = $this->members->findOneBy(['cardNumber' => $card])
            ?? throw new BusinessRuleException(sprintf('Carte %s inconnue.', $card));
        $edition = $this->editions->findOneBy(['isbn' => Edition::normalizeIsbn($isbnOrId)])
            ?? (ctype_digit(trim($isbnOrId)) ? $this->editions->find((int) $isbnOrId) : null)
            ?? throw new BusinessRuleException('Édition introuvable (ISBN ou identifiant).');

        $reservation = $this->reservations->reserve($member, $edition, $site);
        $this->addFlash('success', sprintf('Réservation enregistrée pour %s (%s).', $edition->getWork(), $reservation->getStatus()->label()));
    }

    private function transfer(string $barcode, int $toSiteId): void
    {
        $copy = $this->copies->findOneBy(['barcode' => strtoupper(trim($barcode))])
            ?? throw new BusinessRuleException('Code-barres inconnu.');
        $to = $this->sites->find($toSiteId) ?? throw new BusinessRuleException('Site inconnu.');
        $this->tx->run(function () use ($copy, $to): void {
            $this->circulation->manualTransfer($copy, $to);
            $this->em->flush();
        });
        $this->addFlash('success', sprintf('Transfert de %s vers %s créé.', $copy->getBarcode(), $to));
    }

    private function resolveSite(Request $request): Site
    {
        $id = $request->query->getInt('site') ?: $request->request->getInt('site') ?: $request->getSession()->get('desk_site');
        $site = $id ? $this->sites->find($id) : null;

        return $site ?? $this->sites->findOneBy([], ['id' => 'ASC']);
    }
}
