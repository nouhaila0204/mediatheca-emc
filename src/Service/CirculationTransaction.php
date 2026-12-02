<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Edition;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use LogicException;

final class CirculationTransaction
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * L’opération lit la file et les exemplaires après les verrous.
     * Fournir l’adhérent si l’opération concerne ses droits ou ses prêts actifs.
     *
     * @template T
     * @param callable(Edition, ?User): T $operation
     * @return T
     */
    public function run(int $editionId, ?int $memberId, callable $operation): mixed
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            throw new LogicException('Ouvrir la transaction de circulation avant les lectures métier.');
        }

        return $this->entityManager->wrapInTransaction(
            static function (EntityManagerInterface $manager) use ($editionId, $memberId, $operation): mixed {
                $edition = $manager->find(Edition::class, $editionId, LockMode::PESSIMISTIC_WRITE);
                if ($edition === null) {
                    throw new InvalidArgumentException('Édition inconnue.');
                }

                $member = null;
                if ($memberId !== null) {
                    $member = $manager->find(User::class, $memberId, LockMode::PESSIMISTIC_WRITE);
                    if ($member === null) {
                        throw new InvalidArgumentException('Adhérent inconnu.');
                    }
                }

                return $operation($edition, $member);
            },
        );
    }
}
