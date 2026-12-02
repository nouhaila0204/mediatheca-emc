<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\EditionContribution;
use App\Enum\ContributorRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class EditionContributionCrudController extends AdminCrudController
{
    private const array ROLES = [
        'Traducteur' => ContributorRole::TRANSLATOR,
        'Illustrateur' => ContributorRole::ILLUSTRATOR,
    ];

    public static function getEntityFqcn(): string
    {
        return EditionContribution::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Contribution à une édition')
            ->setEntityLabelInPlural('Contributions aux éditions')
            ->setSearchFields(['edition.title', 'contributor.name']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('edition', 'Édition')->setRequired(true)->autocomplete();
        yield AssociationField::new('contributor', 'Contributeur')->setRequired(true)->autocomplete();
        yield $this->enumField('role', 'Rôle', self::ROLES)->setRequired(true);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('contributor', 'Contributeur'))
            ->add($this->enumFilter('role', 'Rôle', self::ROLES));
    }
}
