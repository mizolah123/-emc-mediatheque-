<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\Work;
use App\Enum\DocumentType;
use App\Exception\BusinessRuleException;
use App\Http\Param;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\SiteRepository;
use App\Repository\WorkRepository;
use App\Service\StatisticsService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Catalogue public : recherche, fiche d'une œuvre, réservation par un adhérent connecté.
 */
class CatalogController extends AbstractController
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly WorkRepository $works,
        private readonly CopyRepository $copies,
        private readonly SiteRepository $sites,
        private readonly StatisticsService $statistics,
    ) {
    }

    #[Route('/', name: 'app_home')]
    public function index(Request $request): Response
    {
        // Paramètres tolérants : « ?site= », « ?page=abc » ou « ?q[]=x » sont ignorés au lieu de provoquer une erreur 400.
        $q = Param::string($request->query, 'q', 100);
        $type = DocumentType::tryFrom(Param::string($request->query, 'type'));
        $siteId = Param::int($request->query, 'site', 1);
        if ($siteId !== null && $this->sites->find($siteId) === null) {
            $siteId = null;
        }
        $page = Param::int($request->query, 'page', 1) ?? 1;

        $results = $this->works->search($q, $type, $siteId, $page, self::PER_PAGE);
        $total = count($results);
        $pages = (int) max(1, ceil($total / self::PER_PAGE));
        if ($page > $pages) {
            // Page au-delà de la dernière (lien obsolète, saisie manuelle) : on affiche la dernière.
            $page = $pages;
            $results = $this->works->search($q, $type, $siteId, $page, self::PER_PAGE);
        }
        $works = iterator_to_array($results);

        // Accueil sans filtre : mise en avant des documents les plus empruntés (12 derniers mois).
        $featured = [];
        if ($q === '' && $type === null && $siteId === null && $page === 1) {
            $top = $this->statistics->mostBorrowed(10);
            $byId = [];
            foreach ($this->works->findBy(['id' => array_column($top, 'id')]) as $w) {
                $byId[$w->getId()] = $w;
            }
            foreach ($top as $row) {
                if (isset($byId[$row['id']])) {
                    $featured[] = ['work' => $byId[$row['id']], 'loans' => $row['loans']];
                }
            }
        }

        $editionIds = [];
        foreach ($works as $w) {
            foreach ($w->getEditions() as $e) {
                $editionIds[] = $e->getId();
            }
        }

        return $this->render('catalog/index.html.twig', [
            'works' => $works,
            'featured' => $featured,
            'availability' => $this->copies->availabilityByEdition($editionIds),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'q' => $q,
            'type' => $type,
            'types' => DocumentType::cases(),
            'siteId' => $siteId,
            'sites' => $this->sites->findBy([], ['name' => 'ASC']),
            'stats' => [
                'works' => $this->works->count([]),
                'copies' => $this->copies->count([]),
            ],
        ]);
    }

    #[Route('/oeuvre/{id}', name: 'app_work', requirements: ['id' => '\d+'])]
    public function show(Work $work): Response
    {
        $ids = $work->getEditions()->map(fn ($e) => $e->getId())->toArray();

        return $this->render('catalog/show.html.twig', [
            'work' => $work,
            'availability' => $this->copies->availabilityByEdition(array_values($ids)),
            'sites' => $this->sites->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/edition/{id}/reserver', name: 'app_reserve', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_MEMBER')]
    public function reserve(int $id, Request $request, EditionRepository $editions, ReservationService $reservations): Response
    {
        $edition = $editions->find($id) ?? throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('reserve'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        /** @var User $user */
        $user = $this->getUser();
        $member = $user->getMember() ?? throw $this->createAccessDeniedException('Compte sans profil adhérent.');
        $pickupId = Param::int($request->request, 'pickup_site', 1);
        $site = ($pickupId ? $this->sites->find($pickupId) : null) ?? $member->getHomeSite();

        try {
            $r = $reservations->reserve($member, $edition, $site);
            $msg = match ($r->getStatus()->value) {
                'a_retirer' => sprintf('Bonne nouvelle : un exemplaire vous attend à %s jusqu\'au %s.', $site->getName(), $r->getExpiresAt()->format('d/m/Y')),
                'en_transit' => sprintf('Un exemplaire est en route vers %s. Vous serez servi dès son arrivée.', $site->getName()),
                default => sprintf('Réservation enregistrée : vous êtes n° %d dans la file d\'attente.', $reservations->queuePosition($r)),
            };
            $this->addFlash('success', $msg);
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_work', ['id' => $edition->getWork()->getId()]);
    }
}
