<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\Subscription;
use App\Entity\User;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final class CirculationRepository
{
    public function __construct(private EntityManagerInterface $manager)
    {
    }

    public function activeSubscription(User $member, DateTimeImmutable $now): ?Subscription
    {
        return $this->manager->createQuery(
            'SELECT s FROM App\Entity\Subscription s WHERE s.member = :member AND s.startsAt <= :now AND s.endsAt > :now ORDER BY s.startsAt DESC, s.id DESC',
        )->setParameter('member', $member)->setParameter('now', $now)->setMaxResults(1)->getOneOrNullResult();
    }

    public function activeLoans(User $member): int
    {
        return (int) $this->manager->createQuery(
            'SELECT COUNT(l.id) FROM App\Entity\Loan l JOIN l.subscription s WHERE s.member = :member AND l.status = :active',
        )->setParameter('member', $member)->setParameter('active', LoanStatus::ACTIVE->value)->getSingleScalarResult();
    }

    public function isLoaned(Copy $copy): bool
    {
        return $this->manager->getRepository(Loan::class)->count(['copy' => $copy, 'status' => LoanStatus::ACTIVE]) > 0;
    }

    /** @return list<Reservation> */
    public function activeReservations(Edition $edition): array
    {
        return $this->manager->getRepository(Reservation::class)->findBy([
            'edition' => $edition,
            'status' => [ReservationStatus::WAITING, ReservationStatus::READY, ReservationStatus::IN_TRANSFER],
        ], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<Copy> */
    public function copies(Edition $edition): array
    {
        return $this->manager->getRepository(Copy::class)->findBy(['edition' => $edition], ['id' => 'ASC']);
    }

    /** @return list<int> */
    public function editionsWithExpiredReservations(DateTimeImmutable $now): array
    {
        return array_map('intval', $this->manager->getConnection()->fetchFirstColumn(
            "SELECT DISTINCT edition_id FROM reservation WHERE status = 'READY' AND expires_at <= ? ORDER BY edition_id",
            [$now->format('Y-m-d H:i:s')],
        ));
    }
}
