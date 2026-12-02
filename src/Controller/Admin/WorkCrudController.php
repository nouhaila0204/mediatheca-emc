<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Work;
use App\Enum\DocumentType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

final class WorkCrudController extends AdminCrudController
{
    private const array TYPES = [
        'Livre' => DocumentType::BOOK,
        'Bande dessinée' => DocumentType::COMIC,
        'DVD' => DocumentType::DVD,
    ];

    public static function getEntityFqcn(): string
    {
        return Work::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Œuvre')
            ->setEntityLabelInPlural('Œuvres')
            ->setSearchFields(['title']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('title', 'Titre')->setRequired(true)->setFormTypeOption('empty_data', '');
        yield $this->enumField('documentType', 'Type de document', self::TYPES)->setRequired(true);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add($this->enumFilter('documentType', 'Type de document', self::TYPES));
    }
}
