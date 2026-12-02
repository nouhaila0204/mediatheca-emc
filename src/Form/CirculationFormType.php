<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\User;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

final class CirculationFormType extends AbstractType
{
    public function __construct(private Connection $db, private ClockInterface $clock)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $subscriptions = in_array('member', $options['fields'], true) ? $this->subscriptionLabels() : [];
        foreach ($options['fields'] as $field) {
            $configuration = match ($field) {
                'copy' => [
                    'class' => Copy::class,
                    'label' => 'Exemplaire',
                    'choice_label' => static fn (Copy $copy): string => sprintf('%s · %s · %s · %s', $copy->getBarcode(), $copy->getEdition()->getTitle(), $copy->getLibrary()->getName(), $copy->getStatus()->label()),
                    'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('c')
                        ->addSelect('e', 's')->join('c.edition', 'e')->join('c.library', 's')->orderBy('c.barcode', 'ASC'),
                ],
                'edition' => ['class' => Edition::class, 'label' => 'Édition'],
                'member' => [
                    'class' => User::class,
                    'label' => 'Adhérent',
                    'choice_label' => static fn (User $user): string => $user->getDisplayName().' — '.$user->getEmail().' · '
                        .($subscriptions[$user->getId()] ?? 'Sans abonnement valide'),
                    'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('u')
                        ->where('u.roles LIKE :role')->setParameter('role', '%"ROLE_ADHERENT"%')->orderBy('u.displayName', 'ASC'),
                ],
                'site' => ['class' => Library::class, 'label' => 'Médiathèque', 'choice_label' => 'name'],
                'loan' => [
                    'class' => Loan::class,
                    'label' => 'Prêt actif',
                    'choice_label' => static fn (Loan $loan): string => sprintf('%s · %s · %s', $loan->getCopy()->getBarcode(), $loan->getCopy()->getEdition()->getTitle(), $loan->getSubscription()->getMember()->getDisplayName()),
                    'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('l')
                        ->addSelect('c', 'e', 's', 'u')->join('l.copy', 'c')->join('c.edition', 'e')
                        ->join('l.subscription', 's')->join('s.member', 'u')->where("l.status = 'ACTIVE'")->orderBy('l.borrowedAt', 'ASC'),
                ],
            };
            $builder->add($field, EntityType::class, $configuration + [
                'constraints' => [new NotNull(message: 'Choisis une valeur.')],
                'placeholder' => 'Choisir…',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('fields')->setAllowedTypes('fields', 'array');
    }

    /** @return array<int, string> */
    private function subscriptionLabels(): array
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT p.name, s.member_id, s.max_concurrent_loans, s.loan_duration_days,
                (SELECT COUNT(*) FROM loan l JOIN subscription history ON history.id = l.subscription_id
                 WHERE history.member_id = s.member_id AND l.status = 'ACTIVE') AS used
            FROM subscription s JOIN subscription_plan p ON p.id = s.plan_id
            WHERE s.starts_at <= :now AND s.ends_at > :now ORDER BY s.starts_at, s.id
            SQL, ['now' => $now]);
        $labels = [];
        foreach ($rows as $row) {
            $labels[$row['member_id']] = sprintf('%s · %d/%d prêts · %d jours',
                $row['name'], $row['used'], $row['max_concurrent_loans'], $row['loan_duration_days'],
            );
        }

        return $labels;
    }
}
