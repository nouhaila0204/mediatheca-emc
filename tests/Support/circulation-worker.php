<?php

declare(strict_types=1);

use App\Entity\User;
use App\Kernel;
use App\Repository\CirculationRepository;
use App\Service\CirculationException;
use App\Service\CirculationTransaction;
use App\Service\LoanService;
use App\Service\PenaltyService;
use App\Service\ReservationService;
use App\Tests\Support\CirculationScenario;
use Symfony\Component\Clock\MockClock;

$_SERVER['APP_ENV'] = 'test';
require dirname(__DIR__).'/bootstrap.php';
$kernel = new Kernel('test', false);
$kernel->boot();
$manager = $kernel->getContainer()->get('doctrine')->getManager();
CirculationScenario::assertTestDatabase($manager->getConnection());
$transaction = new CirculationTransaction($manager);
$queries = new CirculationRepository($manager);
$clock = new MockClock($argv[4]);
$reservations = new ReservationService($transaction, $manager, $queries, $clock);
$penalties = new PenaltyService($transaction, $reservations, $manager, $clock);
$service = new LoanService($transaction, $reservations, $penalties, $queries, $manager, $clock);
$actor = $manager->find(User::class, (int) $argv[3]);
echo "ready\n";
flush();
try {
    match ($argv[5]) {
        'checkout' => $service->checkout((int) $argv[1], (int) $argv[2], $actor),
        'reserve' => $reservations->reserve((int) $argv[1], (int) $argv[2], (int) $argv[6], $actor),
    };
    echo "accepted\n";
} catch (CirculationException $error) {
    echo $error->getMessage()."\n";
}
