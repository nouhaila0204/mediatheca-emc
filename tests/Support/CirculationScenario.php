<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\DocumentType;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CirculationScenario
{
    public readonly User $staff;
    public readonly User $admin;
    /** @var list<User> */
    public readonly array $members;
    /** @var list<Library> */
    public readonly array $sites;
    /** @var list<Copy> */
    public readonly array $copies;
    /** @var list<Edition> */
    public readonly array $editions;
    public readonly SubscriptionPlan $plan;
    public readonly string $tag;

    public function __construct(EntityManagerInterface $manager, UserPasswordHasherInterface $hasher, DateTimeImmutable $now, int $quota = 2)
    {
        self::assertTestDatabase($manager->getConnection());
        $this->tag = 'T'.bin2hex(random_bytes(6));
        $this->sites = [
            new Library($this->tag.'-A', 'Site A '.$this->tag, 'Adresse fictive'),
            new Library($this->tag.'-B', 'Site B '.$this->tag, 'Adresse fictive'),
        ];
        $this->plan = new SubscriptionPlan($this->tag, $quota, 14, 180);
        $accounts = [];
        foreach (['ROLE_ADHERENT', 'ROLE_ADHERENT', 'ROLE_ADHERENT', 'ROLE_ADHERENT', 'ROLE_BIBLIOTHECAIRE', 'ROLE_ADMIN'] as $i => $role) {
            $user = new User($this->tag.'-'.$i.'@mediatheca.invalid', 'Compte test '.$i, '', [$role]);
            $user->setPassword($hasher->hashPassword($user, 'DemoTest-fictif-42'));
            $manager->persist($user);
            if ($i < 4) {
                $manager->persist(new Subscription($user, $this->plan, $now->modify($i === 3 ? '-300 days' : '-10 days')));
            }
            $accounts[] = $user;
        }
        $this->members = array_slice($accounts, 0, 4);
        $this->staff = $accounts[4];
        $this->admin = $accounts[5];

        $editions = $copies = [];
        foreach ($this->sites as $i => $site) {
            $work = new Work('Document test '.$this->tag.' '.$i, DocumentType::BOOK);
            $edition = new Edition($work, $work->getTitle());
            $copy = new Copy($edition, $site, $this->tag.'-'.$i);
            foreach ([$site, $work, $edition, $copy] as $entity) {
                $manager->persist($entity);
            }
            $editions[] = $edition;
            $copies[] = $copy;
        }
        $this->editions = $editions;
        $this->copies = $copies;
        $manager->persist($this->plan);
        $manager->flush();
    }

    public static function assertTestDatabase(Connection $connection): void
    {
        if ($connection->getParams()['host'] !== '127.0.0.1'
            || (int) $connection->getParams()['port'] !== 3307
            || $connection->fetchOne('SELECT DATABASE()') !== 'mediatheca_test') {
            throw new \RuntimeException('Les tests exigent la base locale mediatheca_test sur le port 3307.');
        }
    }

    public function clean(Connection $connection): void
    {
        self::assertTestDatabase($connection);
        $prefix = $this->tag.'-%';
        $connection->transactional(function (Connection $db) use ($prefix): void {
            foreach ([
                'DELETE p FROM penalty p JOIN loan l ON l.id = p.loan_id JOIN catalog_copy c ON c.id = l.copy_id WHERE c.barcode LIKE ?',
                'DELETE t FROM copy_transfer t JOIN catalog_copy c ON c.id = t.copy_id WHERE c.barcode LIKE ?',
                'DELETE r FROM reservation r JOIN app_user u ON u.id = r.member_id WHERE u.email LIKE ?',
                'DELETE l FROM loan l JOIN catalog_copy c ON c.id = l.copy_id WHERE c.barcode LIKE ?',
                'DELETE s FROM subscription s JOIN app_user u ON u.id = s.member_id WHERE u.email LIKE ?',
                'DELETE FROM catalog_copy WHERE barcode LIKE ?',
            ] as $sql) {
                $db->executeStatement($sql, [$prefix]);
            }
            $db->executeStatement('DELETE e FROM edition e JOIN catalog_work w ON w.id = e.work_id WHERE w.title LIKE ?', ['Document test '.$this->tag.' %']);
            $db->executeStatement('DELETE FROM catalog_work WHERE title LIKE ?', ['Document test '.$this->tag.' %']);
            $db->executeStatement('DELETE FROM subscription_plan WHERE name = ?', [$this->tag]);
            $db->executeStatement('DELETE FROM app_user WHERE email LIKE ?', [$prefix]);
            $db->executeStatement('DELETE FROM library WHERE code LIKE ?', [$prefix]);
        });
    }
}
