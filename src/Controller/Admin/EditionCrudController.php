<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Edition;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;

final class EditionCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Édition')
            ->setEntityLabelInPlural('Éditions')
            ->setSearchFields(['title', 'isbn', 'publisher', 'work.title']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('work', 'Œuvre')->setRequired(true)->autocomplete()
            ->setFormTypeOption('disabled', $pageName === Crud::PAGE_EDIT);
        yield TextField::new('title', 'Titre')->setRequired(true)->setFormTypeOption('empty_data', '');
        yield TextField::new('isbn', 'ISBN-13')->setRequired(false)->setHelp('Facultatif. Saisir 13 chiffres sans séparateurs.');
        yield TextField::new('publisher', 'Éditeur')->setRequired(false);
        yield IntegerField::new('publicationYear', 'Année')->setRequired(false)->setNumberFormat('%d');
        yield UrlField::new('coverUrl', 'URL de la couverture')->setRequired(false)->hideOnIndex();
        yield TextField::new('openLibraryId', 'Identifiant Open Library')->onlyOnDetail();
        yield TextField::new('publicationDateLabel', 'Date de publication')->onlyOnDetail();
        yield TextField::new('language', 'Langue')->onlyOnDetail();
        yield TextareaField::new('description', 'Description')->onlyOnDetail();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('work', 'Œuvre'))->add(TextFilter::new('publisher', 'Éditeur'));
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions = parent::configureActions($actions);
        $actions->add(Crud::PAGE_DETAIL, Action::new('reserveEdition', 'Créer une réservation')
            ->linkToRoute('admin_operation', static fn (Edition $entity): array => ['operation' => 'reservation', 'id' => $entity->getId()]));

        return $actions;
    }
}
