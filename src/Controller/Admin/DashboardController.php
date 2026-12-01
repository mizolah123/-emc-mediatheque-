<?php

namespace App\Controller\Admin;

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
use App\Service\StatisticsService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(private readonly StatisticsService $stats)
    {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'kpi' => $this->stats->kpis(),
            'rotation' => $this->stats->rotationByType(),
            'top' => $this->stats->mostBorrowed(10),
            'never' => $this->stats->neverBorrowed(10),
            'neverCount' => $this->stats->countNeverBorrowed(),
            'bySite' => $this->stats->loansBySiteLast12Months(),
            'monthly' => $this->stats->loansPerMonth(12),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Médiathèques <small>back-office</small>')
            ->setLocales(['fr'])
            ->renderContentMaximized();
    }

    public function configureCrud(): Crud
    {
        return Crud::new()
            ->setDateFormat('dd/MM/yyyy')
            ->setDateTimeFormat('dd/MM/yyyy HH:mm')
            ->setTimezone('Africa/Casablanca')
            ->setPaginatorPageSize(30);
    }

    public function configureAssets(): Assets
    {
        return Assets::new()->addCssFile('css/admin.css');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-chart-line');
        yield MenuItem::linkToRoute('Banque de prêt', 'fa fa-barcode', 'admin_circulation');
        yield MenuItem::linkToRoute('Import Open Library', 'fa fa-cloud-arrow-down', 'admin_isbn_import');

        yield MenuItem::section('Circulation');
        yield MenuItem::linkToCrud('Prêts', 'fa fa-right-left', Loan::class);
        yield MenuItem::linkToCrud('Réservations', 'fa fa-clock', Reservation::class);
        yield MenuItem::linkToCrud('Transferts', 'fa fa-truck', Transfer::class);
        yield MenuItem::linkToCrud('Pénalités', 'fa fa-coins', Penalty::class);

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkToCrud('Œuvres', 'fa fa-book', Work::class);
        yield MenuItem::linkToCrud('Éditions', 'fa fa-book-open', Edition::class);
        yield MenuItem::linkToCrud('Exemplaires', 'fa fa-barcode', Copy::class);
        yield MenuItem::linkToCrud('Contributeurs', 'fa fa-user-pen', Contributor::class);
        yield MenuItem::linkToCrud('Contributions', 'fa fa-link', Contribution::class);

        yield MenuItem::section('Adhérents');
        yield MenuItem::linkToCrud('Adhérents', 'fa fa-id-card', Member::class);

        yield MenuItem::section('Administration')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkToCrud('Formules', 'fa fa-tags', SubscriptionPlan::class)->setPermission('ROLE_ADMIN');
        yield MenuItem::linkToCrud('Sites', 'fa fa-building', Site::class)->setPermission('ROLE_ADMIN');
        yield MenuItem::linkToCrud('Comptes', 'fa fa-users-gear', User::class)->setPermission('ROLE_ADMIN');

        yield MenuItem::section();
        yield MenuItem::linkToRoute('Catalogue public', 'fa fa-globe', 'app_home');
    }
}
