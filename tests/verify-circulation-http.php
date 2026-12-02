<?php

declare(strict_types=1);

use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Kernel;
use App\Tests\Support\CirculationScenario;
use Symfony\Component\BrowserKit\HttpBrowser;
use Symfony\Component\DomCrawler\Crawler;

$_SERVER['APP_ENV'] = 'test';
require __DIR__.'/bootstrap.php';

const TEST_SERVER = 'http://127.0.0.1:8001';

function checkOutcome(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function serverStatus(HttpBrowser $browser, Crawler $page, int $status): void
{
    $actual = $browser->getResponse()->getStatusCode();
    $message = $page->filter('.exception-message, .invalid-feedback, [role="alert"]');
    checkOutcome($actual === $status, sprintf('%s — HTTP %d au lieu de %d. %s',
        $page->getUri(), $actual, $status, $message->count() ? $message->first()->text() : '',
    ));
}

function staffBrowser(User $user): HttpBrowser
{
    $browser = new HttpBrowser();
    $browser->followRedirects(false);
    $page = $browser->request('GET', TEST_SERVER.'/connexion');
    serverStatus($browser, $page, 200);
    $page = $browser->submitForm('Se connecter', ['_username' => $user->getEmail(), '_password' => 'DemoTest-fictif-42']);
    serverStatus($browser, $page, 302);
    $location = (string) $browser->getResponse()->getHeader('location');
    if (!str_ends_with($location, '/espace')) {
        $feedback = $browser->followRedirect()->filter('[role="alert"]');
        throw new RuntimeException('Connexion du compte de test refusée · '.($feedback->count() ? $feedback->first()->text() : $location));
    }

    return $browser;
}

function operation(HttpBrowser $browser, string $action, array $fields = [], ?string $target = null, int $status = 303): void
{
    $page = $browser->request('GET', TEST_SERVER.'/admin/operations/'.$action);
    serverStatus($browser, $page, 200);
    $page = $browser->submitForm('Confirmer', $fields);
    serverStatus($browser, $page, $status);
    if ($target !== null) {
        $location = (string) $browser->getResponse()->getHeader('location');
        checkOutcome(parse_url($location, PHP_URL_PATH) === $target, 'Destination inattendue après '.$action.'.');
    }
}

$kernel = new Kernel('test', false);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$manager = $container->get('doctrine')->getManager();
$db = $manager->getConnection();
$now = new DateTimeImmutable('now UTC');
$scenario = new CirculationScenario($manager, $container->get(Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface::class), $now);

try {
    $probe = new HttpBrowser();
    $catalogue = $probe->request('GET', TEST_SERVER.'/catalogue?q='.rawurlencode($scenario->editions[0]->getTitle()));
    serverStatus($probe, $catalogue, 200);
    checkOutcome(str_contains($catalogue->filter('.result-count')->text(), '1 document'),
        'Le serveur HTTP doit lire la base de test et trouver le document temporaire.');
    checkOutcome(password_verify('DemoTest-fictif-42', $scenario->staff->getPassword()), 'Hachage du compte de test invalide.');
    $staff = staffBrowser($scenario->staff);
    $admin = staffBrowser($scenario->admin);
    [$copy, $secondCopy] = array_map(static fn ($item): int => $item->getId(), $scenario->copies);
    [$firstSite, $secondSite] = array_map(static fn ($item): int => $item->getId(), $scenario->sites);
    [$borrower, $reader, $thirdReader] = array_map(static fn ($item): int => $item->getId(), $scenario->members);
    $edition = $scenario->editions[0]->getId();
    operation($staff, 'emprunt/'.$copy, ['circulation_form[member]' => $borrower, 'circulation_form[_token]' => 'jeton-invalide'], status: 422);
    checkOutcome((int) $db->fetchOne('SELECT COUNT(*) FROM loan WHERE copy_id = ?', [$copy]) === 0, 'Le jeton invalide a permis une écriture.');
    operation($staff, 'emprunt/'.$copy, ['circulation_form[member]' => $borrower], '/admin/loan');
    $loan = $db->fetchOne("SELECT id FROM loan WHERE copy_id = ? AND status = 'ACTIVE'", [$copy]);
    checkOutcome($loan !== false, 'Prêt actif introuvable.');
    operation($staff, 'prolongation/'.$loan, target: '/admin/loan');
    checkOutcome((int) $db->fetchOne('SELECT renewal_count FROM loan WHERE id = ?', [$loan]) === 1, 'Prolongation non enregistrée.');
    operation($staff, 'reservation/'.$edition, ['circulation_form[member]' => $reader, 'circulation_form[site]' => $firstSite], '/admin/reservation');
    $reservation = $db->fetchOne("SELECT id FROM reservation WHERE edition_id = ? AND status = 'WAITING'", [$edition]);
    checkOutcome($reservation !== false, 'Réservation en attente introuvable.');
    operation($staff, 'retour/'.$loan, ['circulation_form[site]' => $firstSite], '/admin/loan');
    checkOutcome($db->fetchOne('SELECT status FROM reservation WHERE id = ?', [$reservation]) === 'READY', 'Le retour doit servir la file.');
    operation($staff, 'annulation/'.$reservation, target: '/admin/reservation');
    checkOutcome($db->fetchOne('SELECT status FROM catalog_copy WHERE id = ?', [$copy]) === 'AVAILABLE', 'L’annulation doit libérer l’exemplaire.');
    echo "OK — HTTP prêt, prolongation, réservation, retour, annulation et rejet CSRF.\n";

    operation($staff, 'reservation/'.$edition, ['circulation_form[member]' => $reader, 'circulation_form[site]' => $secondSite], '/admin/reservation');
    operation($staff, 'transfert/'.$copy, ['circulation_form[site]' => $secondSite], '/admin/transfer');
    $transfer = $db->fetchOne("SELECT id FROM copy_transfer WHERE copy_id = ? AND status = 'REQUESTED'", [$copy]);
    checkOutcome($transfer !== false, 'Demande de transfert introuvable.');
    operation($staff, 'expedition/'.$transfer, target: '/admin/transfer');
    checkOutcome($db->fetchOne('SELECT status FROM copy_transfer WHERE id = ?', [$transfer]) === 'IN_TRANSIT', 'Expédition non enregistrée.');
    operation($staff, 'reception/'.$transfer, target: '/admin/transfer');
    $received = $db->fetchAssociative('SELECT status, library_id FROM catalog_copy WHERE id = ?', [$copy]);
    checkOutcome($received['status'] === 'RESERVED' && (int) $received['library_id'] === $secondSite,
        'La réception doit déplacer et réserver l’exemplaire.',
    );

    operation($staff, 'emprunt/'.$copy, ['circulation_form[member]' => $reader], '/admin/loan');
    $loan = $db->fetchOne("SELECT id FROM loan WHERE copy_id = ? AND status = 'ACTIVE'", [$copy]);
    operation($staff, 'deterioration/'.$loan, ['circulation_form[site]' => $secondSite], '/admin/loan');
    $damage = $db->fetchAssociative("SELECT id, amount FROM penalty WHERE loan_id = ? AND type = 'DAMAGE'", [$loan]);
    checkOutcome($damage !== false && $damage['amount'] === '30.00', 'Pénalité de détérioration inattendue.');
    operation($staff, 'reglement/'.$damage['id'], target: '/admin/penalty');
    checkOutcome($db->fetchOne('SELECT status FROM penalty WHERE id = ?', [$damage['id']]) === 'PAID', 'Règlement non enregistré.');
    echo "OK — HTTP transfert, expédition, réception, détérioration et règlement.\n";

    $expired = new Reservation($scenario->editions[1], $scenario->members[2], $scenario->sites[1], $now->modify('-5 days'));
    $expired->markReady($scenario->copies[1], $now->modify('-4 days'));
    $scenario->copies[1]->changeStatus(CopyStatus::RESERVED);
    $manager->persist($expired);
    $manager->flush();
    operation($staff, 'expirations', target: '/admin/reservation');
    checkOutcome($db->fetchOne('SELECT status FROM reservation WHERE id = ?', [$expired->getId()]) === 'EXPIRED', 'Expiration non enregistrée.');
    operation($staff, 'emprunt/'.$secondCopy, ['circulation_form[member]' => $thirdReader], '/admin/loan');
    $loan = $db->fetchOne("SELECT id FROM loan WHERE copy_id = ? AND status = 'ACTIVE'", [$secondCopy]);
    operation($staff, 'perte/'.$loan, target: '/admin/loan');
    $loss = $db->fetchAssociative("SELECT id, amount FROM penalty WHERE loan_id = ? AND type = 'LOSS'", [$loan]);
    checkOutcome($loss !== false && $loss['amount'] === '100.00', 'Pénalité de perte inattendue.');
    $refused = $staff->request('GET', TEST_SERVER.'/admin/operations/remise/'.$loss['id']);
    serverStatus($staff, $refused, 403);
    operation($admin, 'remise/'.$loss['id'], target: '/admin/penalty');
    checkOutcome($db->fetchOne('SELECT status FROM penalty WHERE id = ?', [$loss['id']]) === 'WAIVED', 'Remise non enregistrée.');
    echo "OK — HTTP expirations, perte, refus de remise et remise par l’administrateur.\n";
} finally {
    $scenario->clean($db);
}
