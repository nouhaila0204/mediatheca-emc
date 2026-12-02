<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Penalty;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;

final class PenaltyCrudController extends ReadOnlyCrudController
{
    private const array TYPES = [
        'Retard' => PenaltyType::LATE,
        'Perte' => PenaltyType::LOSS,
        'Détérioration' => PenaltyType::DAMAGE,
    ];

    private const array STATUSES = [
        'Impayée' => PenaltyStatus::UNPAID,
        'Réglée' => PenaltyStatus::PAID,
        'Remise' => PenaltyStatus::WAIVED,
    ];

    public static function getEntityFqcn(): string
    {
        return Penalty::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Pénalité')
            ->setEntityLabelInPlural('Pénalités')
            ->setSearchFields(['loan.copy.barcode']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('loan', 'Prêt');
        yield $this->enumField('type', 'Motif', self::TYPES);
        yield MoneyField::new('amount', 'Montant')->setCurrency('MAD')->setStoredAsCents(false);
        yield $this->enumField('status', 'Statut', self::STATUSES);
        yield DateTimeField::new('createdAt', 'Créée le');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add($this->enumFilter('type', 'Motif', self::TYPES))
            ->add($this->enumFilter('status', 'Statut', self::STATUSES));
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions = parent::configureActions($actions);
        $actions->add(Crud::PAGE_DETAIL, Action::new('settlePenalty', 'Enregistrer le règlement')
            ->linkToRoute('admin_operation', static fn (Penalty $entity): array => ['operation' => 'reglement', 'id' => $entity->getId()])
            ->displayIf(static fn (Penalty $entity): bool => $entity->getStatus() === PenaltyStatus::UNPAID));
        $actions->add(Crud::PAGE_DETAIL, Action::new('waivePenalty', 'Remettre la pénalité')
            ->linkToRoute('admin_operation', static fn (Penalty $entity): array => ['operation' => 'remise', 'id' => $entity->getId()])
            ->displayIf(static fn (Penalty $entity): bool => $entity->getStatus() === PenaltyStatus::UNPAID));
        $actions->setPermission('waivePenalty', 'ROLE_ADMIN');

        return $actions;
    }
}
