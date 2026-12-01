<?php

namespace App\Controller\Admin;

use App\Enum\DocumentType;
use App\Http\Param;
use App\OpenLibrary\OpenLibraryUnavailableException;
use App\Repository\EditionRepository;
use App\Repository\SiteRepository;
use App\Service\IsbnImportService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Création de fiches à partir d'un ISBN (Open Library), à l'unité et par lot.
 */
class IsbnImportController extends AbstractController
{
    private const MAX_BATCH = 100;

    public function __construct(
        private readonly IsbnImportService $import,
        private readonly SiteRepository $sites,
        private readonly EditionRepository $editions,
        private readonly AdminUrlGenerator $urls,
    ) {
    }

    #[AdminRoute(path: '/isbn', name: 'isbn_import', options: ['methods' => ['GET', 'POST']])]
    public function index(Request $request): Response
    {
        $view = ['sites' => $this->sites->findBy([], ['name' => 'ASC']), 'types' => DocumentType::cases(),
            'lookup' => null, 'form' => null, 'report' => null, 'error' => null, 'isbn' => Param::string($request->query, 'isbn', 40)];

        try {
            if ($request->isMethod('POST')) {
                if (!$this->isCsrfTokenValid('isbn_import', Param::string($request->request, '_token'))) {
                    throw new \InvalidArgumentException('Jeton de sécurité invalide.');
                }

                return match (Param::string($request->request, 'op')) {
                    'create' => $this->createOne($request),
                    'apply' => $this->applyDiffs($request),
                    'batch' => $this->render('admin/isbn_import.html.twig', ['report' => $this->batch($request)] + $view),
                    default => throw new \InvalidArgumentException('Opération inconnue.'),
                };
            }

            if ($view['isbn'] !== '') {
                $lookup = $this->import->lookup($view['isbn']);
                $view['lookup'] = $lookup;
                if ($lookup['data'] && !$lookup['existing']) {
                    $view['form'] = $this->import->formDataFrom($lookup['data']);
                } elseif (!$lookup['data'] && !$lookup['existing']) {
                    // Introuvable : formulaire vierge prérempli avec l'ISBN, saisie manuelle
                    $view['form'] = ['isbn' => $lookup['isbn'], 'title' => '', 'authors' => '', 'publisher' => null,
                        'publishedYear' => null, 'pageCount' => null, 'coverUrl' => null, 'type' => 'livre', 'authorKeys' => []];
                }
            }
        } catch (\InvalidArgumentException|OpenLibraryUnavailableException $e) {
            $view['error'] = $e->getMessage();
        }

        return $this->render('admin/isbn_import.html.twig', $view);
    }

    private function createOne(Request $request): Response
    {
        $r = $request->request;
        $site = $this->sites->find(Param::int($r, 'site', 1) ?? 0) ?? throw new \InvalidArgumentException('Site inconnu.');
        $keys = json_decode(Param::string($r, 'authorKeys', 5000) ?: '{}', true) ?: [];

        $edition = $this->import->create([
            'isbn' => Param::string($r, 'isbn', 40),
            'title' => Param::string($r, 'title', 255),
            'authors' => Param::string($r, 'authors', 2000),
            'publisher' => Param::string($r, 'publisher', 255) ?: null,
            'publishedYear' => Param::int($r, 'publishedYear', 1400, 2100),
            'pageCount' => Param::int($r, 'pageCount', 1, 100000),
            'coverUrl' => preg_match('#^https?://#i', Param::string($r, 'coverUrl', 500)) ? Param::string($r, 'coverUrl', 500) : null,
            'type' => Param::string($r, 'type'),
            'authorKeys' => is_array($keys) ? $keys : [],
        ], $site, Param::int($r, 'copies', 0, 20) ?? 1);

        $this->addFlash('success', sprintf('Fiche « %s » créée avec %d exemplaire(s).', $edition->getWork()->getTitle(), $edition->getCopies()->count()));

        return $this->redirect($this->urls->setController(EditionCrudController::class)->setAction('detail')->setEntityId($edition->getId())->generateUrl());
    }

    private function applyDiffs(Request $request): Response
    {
        $edition = $this->editions->find(Param::int($request->request, 'edition', 1) ?? 0) ?? throw new \InvalidArgumentException('Édition inconnue.');
        $apply = $request->request->all()['apply'] ?? [];
        $fields = is_array($apply) ? array_map('strval', array_keys($apply)) : [];
        if ($fields === []) {
            $this->addFlash('info', 'Aucun champ sélectionné : le catalogue est inchangé.');
        } else {
            $lookup = $this->import->lookup((string) $edition->getIsbn());
            if ($lookup['data'] === null) {
                throw new \InvalidArgumentException('Open Library ne renvoie plus de données pour cet ISBN.');
            }
            $this->import->applyDiffs($edition, $lookup['data'], array_values(array_intersect($fields, array_keys(IsbnImportService::FIELDS))));
            $this->addFlash('success', sprintf('%d champ(s) mis à jour depuis Open Library.', count($fields)));
        }

        return $this->redirect($this->urls->setController(EditionCrudController::class)->setAction('detail')->setEntityId($edition->getId())->generateUrl());
    }

    /** @return list<array<string, mixed>> */
    private function batch(Request $request): array
    {
        $r = $request->request;
        $isbns = preg_split('/[\s,;]+/', Param::string($r, 'isbns', 5000), -1, PREG_SPLIT_NO_EMPTY);
        if (count($isbns) > self::MAX_BATCH) {
            throw new \InvalidArgumentException(sprintf('Lot limité à %d ISBN.', self::MAX_BATCH));
        }
        $site = $this->sites->find(Param::int($r, 'site', 1) ?? 0) ?? throw new \InvalidArgumentException('Site inconnu.');
        $type = DocumentType::tryFrom(Param::string($r, 'type')) ?? DocumentType::Book;

        return $this->import->importBatch($isbns, $site, Param::int($r, 'copies', 0, 20) ?? 1, $type);
    }
}
