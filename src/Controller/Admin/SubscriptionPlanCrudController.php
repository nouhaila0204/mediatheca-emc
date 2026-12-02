<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\SubscriptionPlan;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;

final class SubscriptionPlanCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return SubscriptionPlan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Formule')
            ->setEntityLabelInPlural('Formules')
            ->setSearchFields(['name']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'Nom')->setRequired(true)->setFormTypeOption('empty_data', '');
        yield IntegerField::new('maxConcurrentLoans', 'Plafond de prêts')->setRequired(true);
        yield IntegerField::new('loanDurationDays', 'Durée de prêt (jours)')->setRequired(true);
        yield IntegerField::new('validityDays', 'Validité (jours)')->setRequired(true);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(NumericFilter::new('maxConcurrentLoans', 'Plafond de prêts'));
    }
}
