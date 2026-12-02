<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Edition> */
final class EditionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Edition::class);
    }

    /** À appeler après avoir verrouillé l’édition pour une affectation. */
    public function findNextWaitingReservation(Edition $edition): ?Reservation
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('reservation')
            ->from(Reservation::class, 'reservation')
            ->where('reservation.edition = :edition AND reservation.status = :status')
            ->setParameter('edition', $edition)
            ->setParameter('status', ReservationStatus::WAITING->value)
            ->orderBy('reservation.createdAt', 'ASC')
            ->addOrderBy('reservation.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
