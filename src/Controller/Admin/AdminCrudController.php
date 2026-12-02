<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use BackedEnum;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Exception\EntityRemoveException;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;

abstract class AdminCrudController extends AbstractCrudController
{
    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setPaginatorPageSize(25)
            ->overrideTemplate('crud/index', 'admin/crud_index.html.twig')
            ->setDateTimeFormat('dd/MM/yyyy HH:mm')
            ->setTimezone('Africa/Casablanca')
            ->setDefaultSort(['id' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->disable(Action::BATCH_DELETE)
            ->setPermission(Action::DELETE, 'ROLE_ADMIN');
    }

    public function delete(AdminContext $context)
    {
        try {
            return parent::delete($context);
        } catch (EntityRemoveException) {
            $this->addFlash('danger', 'Cette fiche est liée à d’autres données et ne peut pas être supprimée.');

            return $this->redirect($this->container->get(AdminUrlGenerator::class)
                ->setAction(Action::INDEX)->unset('entityId')->generateUrl());
        }
    }

    /** @param array<string, BackedEnum> $choices */
    protected function enumField(string $property, string $label, array $choices): ChoiceField
    {
        return ChoiceField::new($property, $label)
            ->setChoices($choices)
            ->setFormTypeOption('choice_value', static fn (?BackedEnum $choice): string => (string) ($choice?->value ?? ''))
            ->renderAsBadges();
    }

    /** @param array<string, BackedEnum> $choices */
    protected function enumFilter(string $property, string $label, array $choices): ChoiceFilter
    {
        return ChoiceFilter::new($property, $label)->setChoices(array_map(
            static fn (BackedEnum $case): int|string => $case->value,
            $choices,
        ));
    }
}
