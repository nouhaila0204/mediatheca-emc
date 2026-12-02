<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Subscription;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class SubscriptionCrudController extends AdminCrudController
{
    public static function getEntityFqcn(): string
    {
        return Subscription::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInSingular('Abonnement')
            ->setEntityLabelInPlural('Abonnements')
            ->setSearchFields(['member.displayName', 'plan.name'])
            ->setFormOptions(['error_mapping' => ['memberEligible' => 'member']]);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('member', 'Adhérent')->setRequired(true)->autocomplete();
        yield AssociationField::new('plan', 'Formule')->setRequired(true);
        yield DateTimeField::new('startsAt', 'Début')->setRequired(true)
            ->setFormTypeOption('model_timezone', 'UTC')->setFormTypeOption('view_timezone', 'Africa/Casablanca');
        yield DateTimeField::new('endsAt', 'Fin')->hideOnForm();
        yield IntegerField::new('maxConcurrentLoans', 'Plafond')->hideOnForm();
        yield IntegerField::new('loanDurationDays', 'Durée de prêt (jours)')->hideOnForm();
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('plan', 'Formule'))->add(DateTimeFilter::new('endsAt', 'Fin'));
    }

    public function configureActions(Actions $actions): Actions
    {
        return parent::configureActions($actions)->disable(Action::EDIT, Action::DELETE);
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $memberId = $entityInstance->getMember()->getId();
        $saved = $entityManager->wrapInTransaction(static function (EntityManagerInterface $manager) use ($entityInstance, $memberId): bool {
            $manager->find(User::class, $memberId, LockMode::PESSIMISTIC_WRITE);
            $overlap = $manager->getConnection()->fetchOne(
                'SELECT 1 FROM subscription WHERE member_id = ? AND starts_at < ? AND ends_at > ? LIMIT 1',
                [$memberId, $entityInstance->getEndsAt(), $entityInstance->getStartsAt()],
                [Types::INTEGER, Types::DATETIME_IMMUTABLE, Types::DATETIME_IMMUTABLE],
            );
            if ($overlap !== false) {
                return false;
            }

            $manager->persist($entityInstance);

            return true;
        });
        if (!$saved) {
            $this->addFlash('danger', 'L’adhérent possède déjà un abonnement couvrant une partie de cette période.');
        }
    }
}
