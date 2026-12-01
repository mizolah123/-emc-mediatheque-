<?php

namespace App\Controller\Admin;

use App\Enum\DocumentType;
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
            'lookup' => null, 'form' => null, 'report' => null, 'error' => null, 'isbn' => $request->query->getString('isbn')];

        try {
            if ($request->isMethod('POST')) {
                if (!$this->isCsrfTokenValid('isbn_import', $request->request->getString('_token'))) {
                    throw new \InvalidArgumentException('Jeton de sécurité invalide.');
                }

                return match ($request->request->getString('op')) {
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
        $site = $this->sites->find($r->getInt('site')) ?? throw new \InvalidArgumentException('Site inconnu.');
        $keys = json_decode($r->getString('authorKeys', '{}'), true) ?: [];

        $edition = $this->import->create([
            'isbn' => $r->getString('isbn'),
            'title' => $r->getString('title'),
            'authors' => $r->getString('authors'),
            'publisher' => $r->getString('publisher') ?: null,
            'publishedYear' => $r->getInt('publishedYear') ?: null,
            'pageCount' => $r->getInt('pageCount') ?: null,
            'coverUrl' => $r->getString('coverUrl') ?: null,
            'type' => $r->getString('type'),
            'authorKeys' => is_array($keys) ? $keys : [],
        ], $site, max(0, min(20, $r->getInt('copies', 1))));

        $this->addFlash('success', sprintf('Fiche « %s » créée avec %d exemplaire(s).', $edition->getWork()->getTitle(), $edition->getCopies()->count()));

        return $this->redirect($this->urls->setController(EditionCrudController::class)->setAction('detail')->setEntityId($edition->getId())->generateUrl());
    }

    private function applyDiffs(Request $request): Response
    {
        $edition = $this->editions->find($request->request->getInt('edition')) ?? throw new \InvalidArgumentException('Édition inconnue.');
        $fields = array_keys($request->request->all('apply'));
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
        $isbns = preg_split('/[\s,;]+/', $r->getString('isbns'), -1, PREG_SPLIT_NO_EMPTY);
        if (count($isbns) > self::MAX_BATCH) {
            throw new \InvalidArgumentException(sprintf('Lot limité à %d ISBN.', self::MAX_BATCH));
        }
        $site = $this->sites->find($r->getInt('site')) ?? throw new \InvalidArgumentException('Site inconnu.');
        $type = DocumentType::tryFrom($r->getString('type')) ?? DocumentType::Book;

        return $this->import->importBatch($isbns, $site, max(0, min(20, $r->getInt('copies', 1))), $type);
    }
}
