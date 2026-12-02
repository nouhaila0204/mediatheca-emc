<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class ReservationCrudController extends ReadOnlyCrudController
{
    private const array STATUSES = [
        'En attente' => ReservationStatus::WAITING,
        'En transfert' => ReservationStatus::IN_TRANSFER,
        'Prête' => ReservationStatus::READY,
        'Retirée' => ReservationStatus::COLLECTED,
        'Expirée' => ReservationStatus::EXPIRED,
        'Annulée' => ReservationStatus::CANCELLED,
    ];

    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Réservation')
            ->setEntityLabelInPlural('Réservations')
            ->setSearchFields(['edition.title', 'member.displayName', 'assignedCopy.barcode']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('edition', 'Édition');
        yield AssociationField::new('member', 'Adhérent');
        yield AssociationField::new('pickupLibrary', 'Site de retrait');
        yield $this->enumField('status', 'Statut', self::STATUSES);
        yield DateTimeField::new('createdAt', 'Demande');
        yield AssociationField::new('assignedCopy', 'Exemplaire')->hideOnIndex();
        yield DateTimeField::new('readyAt', 'Disponible depuis')->hideOnIndex();
        yield DateTimeField::new('expiresAt', 'Expire le');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add($this->enumFilter('status', 'Statut', self::STATUSES))
            ->add(EntityFilter::new('pickupLibrary', 'Site de retrait'));
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions = parent::configureActions($actions);
        $actions->add(Crud::PAGE_DETAIL, Action::new('cancelReservation', 'Annuler la réservation')
            ->linkToRoute('admin_operation', static fn (Reservation $entity): array => ['operation' => 'annulation', 'id' => $entity->getId()])
            ->displayIf(static fn (Reservation $entity): bool => in_array($entity->getStatus(), [ReservationStatus::WAITING, ReservationStatus::READY, ReservationStatus::IN_TRANSFER], true)));
        $actions->add(Crud::PAGE_INDEX, Action::new('newReservation', 'Créer une réservation')->createAsGlobalAction()
            ->linkToRoute('admin_operation', ['operation' => 'reservation']));
        $actions->add(Crud::PAGE_INDEX, Action::new('expireReservations', 'Traiter les expirations')->createAsGlobalAction()
            ->linkToRoute('admin_operation', ['operation' => 'expirations']));

        return $actions;
    }
}
