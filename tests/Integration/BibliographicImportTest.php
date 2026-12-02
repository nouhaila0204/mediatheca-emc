<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Work;
use App\Service\Import\BibliographicImport;
use App\Service\OpenLibraryService;
use App\Tests\Support\CirculationScenario;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class BibliographicImportTest extends WebTestCase
{
    private const array ISBN = ['9780140328721', '9780141187761', '9780451524935', '9780980200447'];
    private CirculationScenario $scenario;
    private EntityManagerInterface $manager;
    private ManagerRegistry $doctrine;

    private function seed(): void
    {
        $container = self::getContainer();
        $this->doctrine = $container->get('doctrine');
        $this->manager = $this->doctrine->getManager();
        $this->scenario = new CirculationScenario($this->manager, $container->get(UserPasswordHasherInterface::class), new \DateTimeImmutable('now UTC'));
    }

    protected function tearDown(): void
    {
        if (isset($this->scenario)) {
            $db = $this->manager->getConnection();
            $tag = $this->scenario->tag.' BIB%';
            $db->transactional(static function ($db) use ($tag): void {
                $db->executeStatement('DELETE e FROM edition e JOIN catalog_work w ON w.id = e.work_id WHERE e.title LIKE ?', [$tag]);
                $db->executeStatement('DELETE wc FROM work_contribution wc JOIN catalog_work w ON w.id = wc.work_id WHERE w.title LIKE ?', [$tag]);
                $db->executeStatement('DELETE FROM catalog_work WHERE title LIKE ?', [$tag]);
                $db->executeStatement('DELETE FROM contributor WHERE name LIKE ?', [$tag]);
            });
            $this->scenario->clean($db);
        }
        parent::tearDown();
    }

    private function importer(MockHttpClient $client): BibliographicImport
    {
        return new BibliographicImport(new OpenLibraryService($client, new ArrayAdapter(), null), $this->doctrine, new NullLogger());
    }

    public function testPreviewThenImportAndNeverOverwrite(): void
    {
        self::bootKernel();
        $this->seed();
        $isbn = self::ISBN[0];
        $title = $this->scenario->tag.' BIB Édition';
        $client = new MockHttpClient(new MockResponse(json_encode([
            'ISBN:'.$isbn => ['title' => $title, 'authors' => [['name' => $this->scenario->tag.' BIB Auteur']], 'publish_date' => 'January 2024'],
        ], JSON_THROW_ON_ERROR)));
        $import = $this->importer($client);
        self::assertSame('invalid', $import->preview('123')['status']);
        self::assertSame(0, $client->getRequestsCount());
        $preview = $import->preview('0140328726')['record'];
        self::assertSame($title, $preview['title']);
        self::assertNull($this->manager->getRepository(Edition::class)->findOneBy(['isbn' => $isbn]));
        $result = $import->save($preview);
        self::assertSame('imported', $result['status']);
        $edition = $this->manager->find(Edition::class, $result['edition']);
        self::assertSame('January 2024', $edition->getPublicationDateLabel());
        self::assertSame(2024, $edition->getPublicationYear());
        self::assertNull($edition->getPublisher());
        $db = $this->manager->getConnection();
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM catalog_copy WHERE edition_id = ?', [$edition->getId()]));
        self::assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM work_contribution WHERE work_id = ?', [$edition->getWork()->getId()]));
        self::assertSame('existing', $import->preview($isbn)['status']);
        self::assertSame(1, $client->getRequestsCount());
        $preview['title'] = 'Autre titre';
        $preview['publisher'] = 'Autre éditeur';
        self::assertSame('existing', $import->save($preview)['status']);
        self::assertSame($title, $db->fetchOne('SELECT title FROM edition WHERE id = ?', [$edition->getId()]));
        self::assertNull($db->fetchOne('SELECT publisher FROM edition WHERE id = ?', [$edition->getId()]));
    }

    public function testMixedBatchKeepsEveryResult(): void
    {
        self::bootKernel();
        $this->seed();
        [$existing, $missing, $review, $success] = self::ISBN;
        $tag = $this->scenario->tag.' BIB ';
        $this->manager->persist(new Edition($this->scenario->editions[0]->getWork(), $tag.'Catalogue', $existing));
        $this->manager->flush();
        $client = new MockHttpClient(new MockResponse(json_encode([
            'ISBN:'.$review => ['title' => $tag.'Incomplet'],
            'ISBN:'.$success => ['title' => $tag.'Complet', 'authors' => [['name' => $tag.'Auteur']]],
        ], JSON_THROW_ON_ERROR)));
        $rows = $this->importer($client)->batch([$existing, 'incorrect', $missing, $review, $success]);
        self::assertSame(['existing', 'invalid', 'missing', 'review', 'imported'], array_column($rows, 'status'));
        self::assertSame(1, $client->getRequestsCount());
        self::assertNull($this->manager->getRepository(Edition::class)->findOneBy(['isbn' => $review]));
        self::assertNotNull($this->manager->getRepository(Edition::class)->findOneBy(['isbn' => $success]));
    }

    public function testManualReviewForTitleAndAuthorAmbiguity(): void
    {
        self::bootKernel();
        $this->seed();
        $isbn = self::ISBN[0];
        $tag = $this->scenario->tag.' BIB ';
        $author = new Contributor($tag.'Auteur');
        $localWork = new Work($tag.'Titre');
        $this->manager->persist($localWork);
        $this->manager->persist($author);
        $this->manager->flush();
        $client = new MockHttpClient(new MockResponse(json_encode([
            'ISBN:'.$isbn => ['title' => $tag.'Titre', 'authors' => [['name' => $author->getName()]]],
        ], JSON_THROW_ON_ERROR)));
        $import = $this->importer($client);
        $record = $import->preview($isbn)['record'];
        self::assertSame('review', $import->save($record)['status']);
        self::assertSame('review', $import->save($record, 0)['status']);
        self::assertSame('imported', $import->save($record, 0, [$author->getId()])['status']);
        self::assertSame(1, $this->manager->getRepository(Contributor::class)->count(['name' => $author->getName()]));
        self::assertSame(2, $this->manager->getRepository(Work::class)->count(['title' => $localWork->getTitle()]));
    }

    public function testStaffAccessAndCsrf(): void
    {
        $browser = self::createClient();
        $this->seed();
        $browser->loginUser($this->scenario->members[0])->request('GET', '/admin/import/open-library');
        self::assertResponseStatusCodeSame(403);
        $browser->loginUser($this->scenario->staff)->request('GET', '/admin/import/open-library');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2', 'Créer des fiches bibliographiques');
        $browser->request('POST', '/admin/import/open-library', ['operation' => 'confirm', '_token' => 'invalide']);
        self::assertResponseStatusCodeSame(403);
        $browser->loginUser($this->scenario->admin)->request('GET', '/admin/import/open-library');
        self::assertResponseIsSuccessful();
    }
}
