<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\DashboardRepository;
use DateTimeZone;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(private DashboardRepository $statistics, private ClockInterface $clock, private RequestStack $requests)
    {
    }

    public function index(): Response
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        if (!$this->isGranted('ROLE_ADMIN')) {
            return $this->render('admin/librarian_dashboard.html.twig', ['indicators' => $this->statistics->dailyOperations($now), 'now' => $now]);
        }

        $period = $this->requests->getCurrentRequest()->query->getString('periode', '30j');
        if (!in_array($period, ['7j', '30j', '12m'], true)) {
            $period = '30j';
        }

        return $this->render('admin/dashboard.html.twig', $this->statistics->overview($now, $period) + ['period' => $period]);
    }

    public function configureAssets(): Assets
    {
        return Assets::new()
            ->addCssFile('styles/design-tokens.css')
            ->addCssFile('styles/admin.css')
            ->addAssetMapperEntry('app');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Mediatheca')->setFaviconPath('images/mediatheca-mark.svg')->disableDarkMode();
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-house');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(WorkCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-layer-group');
        yield MenuItem::linkToRoute('Importer depuis Open Library', 'fa fa-file-import', 'admin_open_library');
        yield MenuItem::linkTo(CopyCrudController::class, 'Exemplaires', 'fa fa-barcode');
        yield MenuItem::linkTo(ContributorCrudController::class, 'Contributeurs', 'fa fa-pen-nib');
        yield MenuItem::subMenu('Contributions', 'fa fa-list')->setSubItems([
            MenuItem::linkTo(WorkContributionCrudController::class, 'Auteurs des œuvres', null),
            MenuItem::linkTo(EditionContributionCrudController::class, 'Contributions aux éditions', null),
        ]);

        yield MenuItem::section('Utilisateurs');
        yield MenuItem::linkToRoute('Adhérents', 'fa fa-users', 'admin_user_index', ['groupe' => 'adherents']);
        yield MenuItem::linkToRoute('Bibliothécaires', 'fa fa-id-badge', 'admin_user_index', ['groupe' => 'bibliothecaires']);
        if ($this->isGranted('ROLE_ADMIN')) {
            yield MenuItem::linkTo(UserCrudController::class, 'Tous les comptes', 'fa fa-user-gear');
        }
        yield MenuItem::linkTo(SubscriptionPlanCrudController::class, 'Formules d’abonnement', 'fa fa-id-card');
        yield MenuItem::linkTo(SubscriptionCrudController::class, 'Abonnements', 'fa fa-calendar');

        yield MenuItem::section('Circulation');
        yield MenuItem::linkTo(LoanCrudController::class, 'Prêts', 'fa fa-book-open');
        yield MenuItem::linkTo(ReservationCrudController::class, 'Réservations', 'fa fa-bookmark');
        yield MenuItem::linkTo(TransferCrudController::class, 'Transferts', 'fa fa-truck');
        yield MenuItem::linkTo(PenaltyCrudController::class, 'Pénalités', 'fa fa-receipt');

        if ($this->isGranted('ROLE_ADMIN')) {
            yield MenuItem::section('Configuration');
            yield MenuItem::linkTo(LibraryCrudController::class, 'Médiathèques', 'fa fa-building');
        }
        yield MenuItem::linkToRoute('Catalogue public', 'fa fa-arrow-up-right-from-square', 'app_catalog');
    }
}
