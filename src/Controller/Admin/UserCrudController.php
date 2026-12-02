<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class UserCrudController extends AdminCrudController
{
    public function __construct(private UserPasswordHasherInterface $hasher)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setSearchFields(['displayName', 'email']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return parent::configureActions($actions)
            ->disable(Action::DELETE)
            ->setPermission(Action::NEW, 'ROLE_ADMIN')
            ->setPermission(Action::EDIT, 'ROLE_ADMIN');
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $query = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        $role = match ($searchDto->getRequest()->query->getString('groupe')) {
            'adherents' => 'ROLE_ADHERENT',
            'bibliothecaires' => 'ROLE_BIBLIOTHECAIRE',
            default => null,
        };
        if ($role !== null) {
            $query->andWhere('entity.roles LIKE :groupRole')->setParameter('groupRole', '%"'.$role.'"%');
        }

        return $query;
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('displayName', 'Nom affiché')->setRequired(true)->setFormTypeOption('empty_data', '');
        yield EmailField::new('email', 'Adresse e-mail')->setRequired(true)->setFormTypeOption('empty_data', '');
        yield ChoiceField::new('roles', 'Rôles')->allowMultipleChoices()->setChoices([
            'Adhérent' => 'ROLE_ADHERENT',
            'Bibliothécaire' => 'ROLE_BIBLIOTHECAIRE',
            'Administrateur' => 'ROLE_ADMIN',
        ])->renderAsBadges();
        if (in_array($pageName, [Crud::PAGE_NEW, Crud::PAGE_EDIT], true)) {
            $constraints = [new Assert\Length(min: 12, max: 72, countUnit: Assert\Length::COUNT_BYTES)];
            if ($pageName === Crud::PAGE_NEW) {
                $constraints[] = new Assert\NotBlank();
            }
            yield TextField::new('plainPassword', 'Nouveau mot de passe')
                ->setFormType(PasswordType::class)
                ->setFormTypeOption('mapped', false)
                ->setFormTypeOption('attr.autocomplete', 'new-password')
                ->setFormTypeOption('constraints', $constraints)
                ->setRequired($pageName === Crud::PAGE_NEW)
                ->setHelp('Au moins 12 caractères. En modification, laisser vide pour conserver le mot de passe.');
        }
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(TextFilter::new('email', 'Adresse e-mail'));
    }

    public function createNewFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->hashPasswordOnSubmit(parent::createNewFormBuilder($entityDto, $formOptions, $context));
    }

    public function createEditFormBuilder(EntityDto $entityDto, KeyValueStore $formOptions, AdminContext $context): FormBuilderInterface
    {
        return $this->hashPasswordOnSubmit(parent::createEditFormBuilder($entityDto, $formOptions, $context));
    }

    private function hashPasswordOnSubmit(FormBuilderInterface $builder): FormBuilderInterface
    {
        // La validation de l’entité doit recevoir le hachage et le formulaire conserve le champ séparé.
        return $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            $password = $form->get('plainPassword')->getData();
            $user = $form->getData();
            if ($user instanceof User && is_string($password) && strlen($password) >= 12 && strlen($password) <= 72) {
                $user->setPassword($this->hasher->hashPassword($user, $password));
            }
        }, 10);
    }
}
