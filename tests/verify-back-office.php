<?php

declare(strict_types=1);

use Symfony\Component\BrowserKit\HttpBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

const BASE_URL = 'http://127.0.0.1:8000';
$password = $_ENV['MEDIATHECA_DEMO_PASSWORD'] ?? '';
if ($password === '') {
    throw new RuntimeException('Renseigner MEDIATHECA_DEMO_PASSWORD avant les tests HTTP.');
}

function requireResult(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function requireStatus(HttpBrowser $browser, Crawler $page, int $expected): void
{
    $status = $browser->getResponse()->getStatusCode();
    $issue = $page->filter('.exception-message, .invalid-feedback, [role="alert"]');
    requireResult(
        $status === $expected,
        sprintf('%s — HTTP %d au lieu de %d. %s', $page->getUri(), $status, $expected, $issue->count() ? $issue->first()->text() : ''),
    );
}

function visit(HttpBrowser $browser, string $path, int $status = 200): Crawler
{
    $page = $browser->request('GET', BASE_URL.$path);
    requireStatus($browser, $page, $status);

    return $page;
}

function signIn(string $login, string $password): HttpBrowser
{
    $browser = new HttpBrowser();
    $browser->followRedirects(false);
    $loginPage = visit($browser, '/connexion');
    requireResult($loginPage->filter('input[name="_csrf_token"]')->count() === 1, 'Jeton CSRF de connexion absent.');
    $result = $browser->submitForm('Se connecter', [
        '_username' => "$login@mediatheca.invalid",
        '_password' => $password,
    ]);
    requireStatus($browser, $result, 302);
    requireResult(str_ends_with((string) $browser->getResponse()->getHeader('location'), '/espace'), 'Accès refusé après la soumission de la connexion.');
    visit($browser, '/espace', 302);
    $target = str_starts_with($login, 'adherent') ? '/mon-espace' : '/admin';
    requireResult(str_ends_with((string) $browser->getResponse()->getHeader('location'), $target), 'Destination inadaptée au rôle.');

    return $browser;
}

function submitRecord(HttpBrowser $browser, string $path, array $values, int $status = 302): Crawler
{
    $page = visit($browser, $path);
    $form = $page->filter('button[name="ea[newForm][btn]"], button[name="ea[editForm][btn]"]')->first()->form();
    $result = $browser->submit($form->disableValidation(), $values, ['HTTP_ORIGIN' => BASE_URL]);
    requireStatus($browser, $result, $status);

    return $result;
}

function findRecord(HttpBrowser $browser, string $list, string $label): string
{
    $page = visit($browser, $list.'?'.http_build_query(['query' => $label]));
    $rows = $page->filter('tbody tr[data-id]')->reduce(static fn (Crawler $row): bool => str_contains($row->text(), $label));
    requireResult($rows->count() === 1, "Résultat de recherche inattendu pour $label.");
    $id = (string) $rows->first()->attr('data-id');
    requireResult(ctype_digit($id), "Identifiant absent pour $label.");

    return $id;
}

function deleteRecord(HttpBrowser $browser, string $path, string $label): void
{
    $detail = visit($browser, $path);
    requireResult(str_contains($detail->text(), $label), "Nettoyage annulé pour $path.");
    $token = $detail->filter('input[name="token"]')->first()->attr('value');
    $result = $browser->request('POST', BASE_URL.$path.'/delete', ['token' => $token]);
    requireStatus($browser, $result, 302);
    visit($browser, $path, 404);
}

$anonymous = new HttpBrowser();
$anonymous->followRedirects(false);
visit($anonymous, '/admin', 302);
$login = visit($anonymous, '/connexion');
requireResult($login->filter('input[type="password"]')->count() === 1, 'Champ de mot de passe absent.');
$rejected = $anonymous->request('POST', BASE_URL.'/connexion', [
    '_username' => 'admin@mediatheca.invalid',
    '_password' => $password,
    '_csrf_token' => 'invalid',
]);
requireStatus($anonymous, $rejected, 302);
requireResult(str_ends_with((string) $anonymous->getResponse()->getHeader('location'), '/connexion'), 'Le mauvais jeton CSRF aurait dû être rejeté.');
requireResult(visit($anonymous, '/connexion')->filter('[role="alert"]')->count() === 1, 'Message de connexion invalide absent.');
visit(signIn('adherent01', $password), '/admin', 403);
$librarian = signIn('bibliothecaire1', $password);
visit($librarian, '/admin');
visit($librarian, '/admin/user/new', 403);
echo "OK — page de connexion, CSRF, accès anonyme, adhérent et bibliothécaire.\n";

$admin = signIn('admin', $password);
requireResult(str_contains(visit($admin, '/admin')->text(), 'Tableau de bord'), 'Tableau de bord absent.');
foreach (['work', 'edition', 'copy', 'contributor', 'work-contribution', 'edition-contribution', 'library', 'user', 'subscription-plan', 'subscription', 'loan', 'reservation', 'transfer', 'penalty'] as $section) {
    visit($admin, '/admin/'.$section);
}
$users = visit($admin, '/admin/user');
requireResult(!preg_match('/\$2[aby]\$|\$argon2(?:id|i)\$/', $users->html()), 'Un hachage de mot de passe apparaît dans la liste.');
echo "OK — tableau de bord et les 14 listes accessibles au compte administrateur.\n";

$work = '/admin/work';
$edition = '/admin/edition';
$copy = '/admin/copy';
$tag = 'Vérification Mediatheca '.bin2hex(random_bytes(4));
$updated = $tag.' revue';
$editionTitle = $tag.' édition';
$editionUpdated = $tag.' édition révisée';
$barcode = 'TEST-'.bin2hex(random_bytes(4));
$barcodeUpdated = $barcode.'-R';
$records = [];

try {
    $invalid = submitRecord($admin, $work.'/new', ['Work[title]' => '', 'Work[documentType]' => 'BOOK'], 422);
    requireResult($invalid->filter('.invalid-feedback')->count() > 0, 'Validation du titre absent.');
    submitRecord($admin, $work.'/new', ['Work[title]' => $tag, 'Work[documentType]' => 'BOOK']);
    $workId = findRecord($admin, $work, $tag);
    $records[$work.'/'.$workId] = $tag;
    submitRecord($admin, $work.'/'.$workId.'/edit', ['Work[title]' => $updated, 'Work[documentType]' => 'COMIC']);
    $records[$work.'/'.$workId] = $updated;
    requireResult(findRecord($admin, $work, $updated) === $workId, 'Modification de l’œuvre absente.');
    $searchAndFilter = static fn (string $type): string => $work.'?'.http_build_query([
        'query' => $updated,
        'filters' => ['documentType' => ['comparison' => '=', 'value' => $type]],
    ]);
    requireResult(visit($admin, $searchAndFilter('COMIC'))->filter('tbody tr[data-id="'.$workId.'"]')->count() === 1, 'Le filtre BD devrait inclure l’œuvre.');
    requireResult(visit($admin, $searchAndFilter('DVD'))->filter('tbody tr[data-id="'.$workId.'"]')->count() === 0, 'Le filtre DVD devrait exclure l’œuvre.');
    requireResult(visit($admin, $work.'?page=2')->filter('tbody tr[data-id]')->count() === 25, 'Pagination de la liste des œuvres incorrecte.');
    echo "OK — validation, création, modification, recherche, filtre et pagination des œuvres.\n";

    submitRecord($admin, $edition.'/new', ['Edition[title]' => $editionTitle, 'Edition[work][autocomplete]' => $workId]);
    $editionId = findRecord($admin, $edition, $editionTitle);
    $records[$edition.'/'.$editionId] = $editionTitle;
    submitRecord($admin, $edition.'/'.$editionId.'/edit', ['Edition[title]' => $editionUpdated, 'Edition[publisher]' => 'Éditeur fictif']);
    $records[$edition.'/'.$editionId] = $editionUpdated;
    requireResult(findRecord($admin, $edition, $editionUpdated) === $editionId, 'Modification de l’édition absente.');

    $copyForm = visit($admin, $copy.'/new');
    $siteId = $copyForm->filter('select[name="Copy[library]"] option[value]:not([value=""])')->first()->attr('value');
    submitRecord($admin, $copy.'/new', [
        'Copy[edition][autocomplete]' => $editionId,
        'Copy[library]' => $siteId,
        'Copy[barcode]' => $barcode,
    ]);
    $copyId = findRecord($admin, $copy, $barcode);
    $records[$copy.'/'.$copyId] = $barcode;
    $copyEdit = visit($admin, $copy.'/'.$copyId.'/edit');
    requireResult($copyEdit->filter('select[name="Copy[library]"][disabled]')->count() === 1, 'Le site courant doit rester protégé en modification.');
    submitRecord($admin, $copy.'/'.$copyId.'/edit', ['Copy[barcode]' => $barcodeUpdated]);
    $records[$copy.'/'.$copyId] = $barcodeUpdated;
    requireResult(findRecord($admin, $copy, $barcodeUpdated) === $copyId, 'Modification de l’exemplaire absente.');
    echo "OK — création et modification d’une édition et d’un exemplaire associés.\n";

    foreach (['loan', 'reservation'] as $resource) {
        $list = visit($admin, '/admin/'.$resource);
        $id = $list->filter('tbody tr[data-id]')->first()->attr('data-id');
        $detail = visit($admin, '/admin/'.$resource.'/'.$id);
        requireResult($detail->filter('.action-edit, .action-delete')->count() === 0, 'Historique de circulation modifiable.');
        visit($admin, '/admin/'.$resource.'/'.$id.'/edit', 403);
        $delete = $admin->request('POST', BASE_URL.'/admin/'.$resource.'/'.$id.'/delete');
        requireStatus($admin, $delete, 403);
    }
    echo "OK — consultation et refus d’écriture des prêts et réservations.\n";
} finally {
    foreach (array_reverse($records, true) as $path => $label) {
        deleteRecord($admin, $path, $label);
    }
}

$dashboard = visit($admin, '/admin');
$logoutLink = $dashboard->filter('a[href^="/deconnexion?"]');
requireResult($logoutLink->count() >= 1, 'Lien de déconnexion absent.');
$logout = $admin->click($logoutLink->first()->link());
requireStatus($admin, $logout, 302);
visit($admin, '/admin', 302);
echo "OK — suppression des trois fiches de test et déconnexion.\n";
