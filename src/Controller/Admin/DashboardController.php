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
        yield MenuItem::linkTo(LoanCrudController::class, 'Prêts', 'fa fa-right-left');
        yield MenuItem::linkTo(ReservationCrudController::class, 'Réservations', 'fa fa-clock');
        yield MenuItem::linkTo(TransferCrudController::class, 'Transferts', 'fa fa-truck');
        yield MenuItem::linkTo(PenaltyCrudController::class, 'Pénalités', 'fa fa-coins');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(WorkCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-book-open');
        yield MenuItem::linkTo(CopyCrudController::class, 'Exemplaires', 'fa fa-barcode');
        yield MenuItem::linkTo(ContributorCrudController::class, 'Contributeurs', 'fa fa-user-pen');
        yield MenuItem::linkTo(ContributionCrudController::class, 'Contributions', 'fa fa-link');

        yield MenuItem::section('Adhérents');
        yield MenuItem::linkTo(MemberCrudController::class, 'Adhérents', 'fa fa-id-card');

        yield MenuItem::section('Administration')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(SubscriptionPlanCrudController::class, 'Formules', 'fa fa-tags')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(SiteCrudController::class, 'Sites', 'fa fa-building')->setPermission('ROLE_ADMIN');
        yield MenuItem::linkTo(UserCrudController::class, 'Comptes', 'fa fa-users-gear')->setPermission('ROLE_ADMIN');

        yield MenuItem::section();
        yield MenuItem::linkToRoute('Catalogue public', 'fa fa-globe', 'app_home');
    }
}
