<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Enum\CopyStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class CopyCrudController extends AdminCrudController
{
    private const array STATUSES = [
        'Disponible' => CopyStatus::AVAILABLE,
        'Emprunté' => CopyStatus::BORROWED,
        'Réservé' => CopyStatus::RESERVED,
        'En transfert' => CopyStatus::IN_TRANSFER,
        'Perdu' => CopyStatus::LOST,
        'Abîmé' => CopyStatus::DAMAGED,
    ];

    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Exemplaire')
            ->setEntityLabelInPlural('Exemplaires')
            ->setSearchFields(['barcode', 'edition.title', 'library.name']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('barcode', 'Code-barres')->setRequired(true)->setFormTypeOption('empty_data', '');
        yield AssociationField::new('edition', 'Édition')->setRequired(true)->autocomplete()
            ->setFormTypeOption('disabled', $pageName === Crud::PAGE_EDIT);
        yield AssociationField::new('library', 'Médiathèque')->setRequired(true)
            ->setFormTypeOption('disabled', $pageName === Crud::PAGE_EDIT);
        yield $this->enumField('status', 'État', self::STATUSES)->hideOnForm();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('library', 'Médiathèque'))
            ->add($this->enumFilter('status', 'État', self::STATUSES));
    }
}
