<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\WorkContribution;
use App\Enum\ContributorRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class WorkContributionCrudController extends AdminCrudController
{
    private const array ROLES = [
        'Auteur' => ContributorRole::AUTHOR,
    ];

    public static function getEntityFqcn(): string
    {
        return WorkContribution::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Contribution à une œuvre')
            ->setEntityLabelInPlural('Contributions aux œuvres')
            ->setSearchFields(['work.title', 'contributor.name']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('work', 'Œuvre')->setRequired(true)->autocomplete();
        yield AssociationField::new('contributor', 'Contributeur')->setRequired(true)->autocomplete();
        yield $this->enumField('role', 'Rôle', self::ROLES)->hideOnForm();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('contributor', 'Contributeur'))
            ->add($this->enumFilter('role', 'Rôle', self::ROLES));
    }
}
