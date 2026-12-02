<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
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
                    throw new CirculationException('Édition inconnue.');
                }

                $member = null;
                if ($memberId !== null) {
                    $member = $manager->find(User::class, $memberId, LockMode::PESSIMISTIC_WRITE);
                    if ($member === null) {
                        throw new CirculationException('Adhérent inconnu.');
                    }
                }

                return $operation($edition, $member);
            },
        );
    }

    /**
     * Lit uniquement les identifiants avant les verrous. L’état de l’objet est relu sous verrou.
     *
     * @template T
     * @template E of object
     * @param class-string<E> $class
     * @param callable(E, Edition, ?User): T $operation
     * @return T
     */
    public function forRecord(string $class, int $id, callable $operation, ?int $memberId = null): mixed
    {
        $sql = match ($class) {
            Copy::class => 'SELECT edition_id FROM catalog_copy WHERE id = ?',
            Loan::class => 'SELECT c.edition_id, s.member_id FROM loan l JOIN catalog_copy c ON c.id = l.copy_id JOIN subscription s ON s.id = l.subscription_id WHERE l.id = ?',
            Reservation::class => 'SELECT edition_id, member_id FROM reservation WHERE id = ?',
            Transfer::class => 'SELECT c.edition_id FROM copy_transfer t JOIN catalog_copy c ON c.id = t.copy_id WHERE t.id = ?',
            Penalty::class => 'SELECT c.edition_id FROM penalty p JOIN loan l ON l.id = p.loan_id JOIN catalog_copy c ON c.id = l.copy_id WHERE p.id = ?',
            default => throw new LogicException('Objet de circulation inconnu.'),
        };
        $reference = $this->entityManager->getConnection()->fetchAssociative($sql, [$id]);
        if ($reference === false) {
            throw new CirculationException('La fiche de circulation est introuvable.');
        }

        return $this->run((int) $reference['edition_id'], isset($reference['member_id']) ? (int) $reference['member_id'] : $memberId,
            function (Edition $edition, ?User $member) use ($class, $id, $operation): mixed {
                $record = $this->entityManager->find($class, $id, LockMode::PESSIMISTIC_WRITE);
                if ($record === null) {
                    throw new CirculationException('La fiche de circulation est introuvable.');
                }

                return $operation($record, $edition, $member);
            },
        );
    }
}
