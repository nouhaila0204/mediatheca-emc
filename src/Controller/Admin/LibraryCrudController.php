<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Library;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;

final class LibraryCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Library::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Médiathèque')
            ->setEntityLabelInPlural('Médiathèques')
            ->setSearchFields(['name', 'code', 'address']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('code', 'Code')->setRequired(true)->setFormTypeOption('empty_data', '');
        yield TextField::new('name', 'Nom')->setRequired(true)->setFormTypeOption('empty_data', '');
        yield TextField::new('address', 'Adresse')->setRequired(true)->setFormTypeOption('empty_data', '');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(TextFilter::new('code', 'Code'));
    }
}
