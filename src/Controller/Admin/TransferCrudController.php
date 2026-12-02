<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Transfer;
use App\Enum\TransferStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class TransferCrudController extends ReadOnlyCrudController
{
    private const array STATUSES = [
        'Demandé' => TransferStatus::REQUESTED,
        'En transit' => TransferStatus::IN_TRANSIT,
        'Reçu' => TransferStatus::RECEIVED,
        'Annulé' => TransferStatus::CANCELLED,
    ];

    public static function getEntityFqcn(): string
    {
        return Transfer::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Transfert')
            ->setEntityLabelInPlural('Transferts')
            ->setSearchFields(['copy.barcode', 'originLibrary.name', 'destinationLibrary.name']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('originLibrary', 'Départ');
        yield AssociationField::new('destinationLibrary', 'Destination');
        yield $this->enumField('status', 'Statut', self::STATUSES);
        yield DateTimeField::new('requestedAt', 'Demande');
        yield DateTimeField::new('sentAt', 'Expédition')->hideOnIndex();
        yield DateTimeField::new('receivedAt', 'Réception')->hideOnIndex();
        yield AssociationField::new('requestedBy', 'Demandé par')->hideOnIndex();
        yield AssociationField::new('reservation', 'Réservation')->hideOnIndex();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add($this->enumFilter('status', 'Statut', self::STATUSES))
            ->add(EntityFilter::new('destinationLibrary', 'Destination'));
    }
}
