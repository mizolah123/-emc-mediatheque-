<?php

namespace App\Controller;

use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Service\LoanService;
use App\Service\PenaltyService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Espace adhérent : prêts en cours, réservations, historique, pénalités.
 * Un adhérent ne peut agir que sur ses propres prêts et réservations.
 */
#[Route('/mon-espace')]
#[IsGranted('ROLE_MEMBER')]
class MemberSpaceController extends AbstractController
{
    #[Route('', name: 'app_member_space')]
    public function index(LoanRepository $loans, ReservationRepository $reservationRepo, ReservationService $reservations, PenaltyService $penalties): Response
    {
        $member = $this->member();
        $active = $reservationRepo->findActiveForMember($member);
        $positions = [];
        foreach ($active as $r) {
            $positions[$r->getId()] = $reservations->queuePosition($r);
        }

        return $this->render('member/index.html.twig', [
            'member' => $member,
            'loans' => $loans->findOpenForMember($member),
            'reservations' => $active,
            'positions' => $positions,
            'history' => $loans->findHistoryForMember($member, 50),
            'penalties' => $member->getPenalties(),
            'debt' => $penalties->unpaidTotalCents($member) / 100,
            'blocked' => $penalties->isBlocked($member),
            'now' => new \DateTimeImmutable(),
        ]);
    }

    #[Route('/pret/{id}/prolonger', name: 'app_member_renew', methods: ['POST'])]
    public function renew(Loan $loan, Request $request, LoanService $service): Response
    {
        $this->assertOwner($loan->getMember(), 'renew'.$loan->getId(), $request);
        try {
            $service->renew($loan);
            $this->addFlash('success', sprintf('Prêt prolongé jusqu\'au %s.', $loan->getDueAt()->format('d/m/Y')));
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_member_space');
    }

    #[Route('/reservation/{id}/annuler', name: 'app_member_cancel', methods: ['POST'])]
    public function cancel(Reservation $reservation, Request $request, ReservationService $service): Response
    {
        $this->assertOwner($reservation->getMember(), 'cancel'.$reservation->getId(), $request);
        try {
            $service->cancel($reservation);
            $this->addFlash('success', 'Réservation annulée.');
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_member_space');
    }

    private function member(): Member
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user->getMember() ?? throw $this->createAccessDeniedException('Compte sans profil adhérent.');
    }

    private function assertOwner(Member $owner, string $tokenId, Request $request): void
    {
        if ($owner->getId() !== $this->member()->getId()) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
