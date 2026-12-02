<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Service\LoanService;
use App\Tests\Support\CirculationScenario;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PortalTest extends WebTestCase
{
    private KernelBrowser $browser;
    private Connection $db;
    private CirculationScenario $scenario;

    protected function setUp(): void
    {
        $this->browser = self::createClient();
        $manager = self::getContainer()->get('doctrine')->getManager();
        $this->db = $manager->getConnection();
        $this->scenario = new CirculationScenario($manager, self::getContainer()->get(UserPasswordHasherInterface::class), new DateTimeImmutable('now UTC'));
    }

    protected function tearDown(): void
    {
        if (isset($this->scenario)) {
            $this->scenario->clean($this->db);
        }
        parent::tearDown();
    }

    public function testPublicCatalogAndSearch(): void
    {
        $work = $this->scenario->editions[0]->getWork();
        $this->browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Votre prochaine lecture');
        $this->browser->request('GET', '/catalogue', ['q' => $work->getTitle(), 'type' => 'BOOK', 'site' => $this->scenario->sites[0]->getId(), 'disponible' => 1]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.result-count', '1 document');
        self::assertSelectorTextContains('.book-card h3', $work->getTitle());
        $this->browser->request('GET', '/catalogue/'.$work->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $work->getTitle());
        self::assertSelectorTextContains('.availability-list', '1 disponible');
        self::assertSelectorExists('a[href="/connexion"]');
    }

    public function testDashboardsAndRoleRestrictions(): void
    {
        $this->browser->request('GET', '/mon-espace');
        self::assertResponseRedirects('http://localhost/connexion');
        $this->browser->loginUser($this->scenario->members[0])->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
        $this->browser->loginUser($this->scenario->staff)->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.dash-intro', 'Activité du jour');
        $this->browser->request('GET', '/admin/user/new');
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/admin/library/new');
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/admin/operations/remise/1');
        self::assertResponseStatusCodeSame(403);

        $this->browser->loginUser($this->scenario->admin)->request('GET', '/admin?periode=12m');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.dash-intro', 'Le réseau en chiffres');
        self::assertSelectorTextContains('[aria-current="page"][href*="periode"]', '12 derniers mois');
        $copyCount = $this->db->fetchOne('SELECT COUNT(*) FROM catalog_copy');
        self::assertSelectorTextContains('.donut-total', (string) $copyCount);
        self::assertSelectorTextContains('.rotation-number', 'prêt(s) par exemplaire');
    }

    public function testMemberLoansArePrivateAndRenewalNeedsCsrf(): void
    {
        $s = $this->scenario;
        $service = self::getContainer()->get(LoanService::class);
        $mine = $service->checkout($s->copies[0]->getId(), $s->members[0]->getId(), $s->staff);
        $other = $service->checkout($s->copies[1]->getId(), $s->members[1]->getId(), $s->staff);
        $this->browser->loginUser($s->members[0]);
        $page = $this->browser->request('GET', '/mon-espace/emprunts');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.loan-card h2', $s->editions[0]->getTitle());
        self::assertStringNotContainsString($s->editions[1]->getTitle(), $page->text());

        $this->browser->request('POST', '/mon-espace/emprunts/'.$mine->getId().'/prolonger');
        self::assertResponseStatusCodeSame(403);
        $page = $this->browser->request('GET', '/mon-espace/emprunts');
        $token = $page->filter('input[name="_token"]')->first()->attr('value');
        $this->browser->request('POST', '/mon-espace/emprunts/'.$other->getId().'/prolonger', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('POST', '/mon-espace/emprunts/'.$mine->getId().'/prolonger', ['_token' => $token]);
        self::assertResponseRedirects('/mon-espace/emprunts', 303);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT renewal_count FROM loan WHERE id = ?', [$mine->getId()]));

        $this->browser->request('GET', '/mon-espace/profil');
        $this->browser->submitForm('Enregistrer', ['form[displayName]' => 'Nom fictif modifié']);
        self::assertResponseRedirects('/mon-espace/profil', 303);
        self::assertSame('Nom fictif modifié', $this->db->fetchOne('SELECT display_name FROM app_user WHERE id = ?', [$s->members[0]->getId()]));
    }

    public function testCheckoutAndReturnFromBackOffice(): void
    {
        $s = $this->scenario;
        $this->browser->loginUser($s->staff);
        $this->browser->request('GET', '/admin/operations/emprunt/'.$s->copies[0]->getId());
        self::assertResponseIsSuccessful();
        $this->browser->submitForm('Confirmer', ['circulation_form[member]' => (string) $s->members[0]->getId()]);
        self::assertResponseRedirects('/admin/loan', 303);
        $loanId = $this->db->fetchOne('SELECT id FROM loan WHERE copy_id = ?', [$s->copies[0]->getId()]);
        self::assertNotFalse($loanId);
        $this->browser->request('GET', '/admin/operations/retour/'.$loanId);
        self::assertResponseIsSuccessful();
        $this->browser->submitForm('Confirmer', ['circulation_form[site]' => (string) $s->sites[1]->getId()]);
        self::assertResponseRedirects('/admin/loan?fiche='.$loanId, 303);
        self::assertSame('RETURNED', $this->db->fetchOne('SELECT status FROM loan WHERE id = ?', [$loanId]));
        self::assertSame($s->sites[1]->getId(), (int) $this->db->fetchOne('SELECT library_id FROM catalog_copy WHERE id = ?', [$s->copies[0]->getId()]));
    }

    public function testPublicReservationAndMemberCancellation(): void
    {
        $s = $this->scenario;
        $this->browser->loginUser($s->members[0])->request('GET', '/catalogue/'.$s->editions[0]->getWork()->getId());
        self::assertResponseIsSuccessful();
        $this->browser->submitForm('Réserver', ['site' => (string) $s->sites[0]->getId()]);
        self::assertResponseRedirects('/mon-espace/reservations', 303);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('.member-record .badge', 'Prête');
        self::assertSelectorExists('[data-countdown-at-value]');
        $this->browser->submitForm('Annuler la réservation');
        self::assertResponseRedirects('/mon-espace/reservations', 303);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('.member-record .badge', 'Annulée');
    }
}
