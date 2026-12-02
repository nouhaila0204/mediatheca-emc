<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Loan;
use App\Enum\LoanStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;

final class LoanCrudController extends ReadOnlyCrudController
{
    private const array STATUSES = [
        'Actif' => LoanStatus::ACTIVE,
        'Rendu' => LoanStatus::RETURNED,
        'Perdu' => LoanStatus::LOST,
    ];

    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Prêt')
            ->setEntityLabelInPlural('Prêts')
            ->setSearchFields(['copy.barcode', 'subscription.member.displayName']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('copy', 'Exemplaire');
        yield AssociationField::new('subscription', 'Abonnement');
        yield $this->enumField('status', 'Statut', self::STATUSES);
        yield DateTimeField::new('borrowedAt', 'Départ');
        yield DateTimeField::new('dueAt', 'Échéance');
        yield DateTimeField::new('closedAt', 'Clôture');
        yield AssociationField::new('checkoutLibrary', 'Site de départ')->hideOnIndex();
        yield AssociationField::new('returnLibrary', 'Site de retour')->hideOnIndex();
        yield IntegerField::new('renewalCount', 'Prolongations')->hideOnIndex();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add($this->enumFilter('status', 'Statut', self::STATUSES))
            ->add(DateTimeFilter::new('dueAt', 'Échéance'));
    }
}
