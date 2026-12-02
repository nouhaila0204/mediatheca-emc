<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:reservations:expire', description: 'Expire les mises de côté échues et sert la file d’attente.')]
final class ExpireReservationsCommand
{
    public function __construct(private ReservationService $reservations)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(sprintf('%d réservation(s) expirée(s).', $this->reservations->expireDue()));

        return 0;
    }
}
