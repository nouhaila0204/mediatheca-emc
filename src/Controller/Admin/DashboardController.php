<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('Mediatheca');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-house');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(WorkCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-layer-group');
        yield MenuItem::linkTo(CopyCrudController::class, 'Exemplaires', 'fa fa-barcode');
        yield MenuItem::linkTo(ContributorCrudController::class, 'Contributeurs', 'fa fa-pen-nib');
        yield MenuItem::subMenu('Contributions', 'fa fa-list')->setSubItems([
            MenuItem::linkTo(WorkContributionCrudController::class, 'Auteurs des œuvres', null),
            MenuItem::linkTo(EditionContributionCrudController::class, 'Contributions aux éditions', null),
        ]);
        yield MenuItem::linkTo(LibraryCrudController::class, 'Médiathèques', 'fa fa-building');

        yield MenuItem::section('Utilisateurs');
        yield MenuItem::linkTo(UserCrudController::class, 'Adhérents et utilisateurs', 'fa fa-users');
        yield MenuItem::linkTo(SubscriptionPlanCrudController::class, 'Formules d’abonnement', 'fa fa-id-card');
        yield MenuItem::linkTo(SubscriptionCrudController::class, 'Abonnements', 'fa fa-calendar');

        yield MenuItem::section('Circulation');
        yield MenuItem::linkTo(LoanCrudController::class, 'Prêts', 'fa fa-book-open');
        yield MenuItem::linkTo(ReservationCrudController::class, 'Réservations', 'fa fa-bookmark');
        yield MenuItem::linkTo(TransferCrudController::class, 'Transferts', 'fa fa-truck');
        yield MenuItem::linkTo(PenaltyCrudController::class, 'Pénalités', 'fa fa-receipt');
    }
}
