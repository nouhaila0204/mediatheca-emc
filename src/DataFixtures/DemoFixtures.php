<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\EditionContribution;
use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use App\Entity\Transfer;
use App\Entity\User;
use App\Entity\Work;
use App\Entity\WorkContribution;
use App\Enum\ContributorRole;
use App\Enum\CopyStatus;
use App\Enum\DocumentType;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class DemoFixtures extends Fixture
{
    public function __construct(
        private UserPasswordHasherInterface $hasher,
        private ValidatorInterface $validator,
        #[Autowire(env: 'default::MEDIATHECA_DEMO_PASSWORD')]
        private ?string $demoPassword,
        #[Autowire(env: 'default::MEDIATHECA_DEMO_DATE')]
        private ?string $demoDate,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        if ($this->demoPassword === null || strlen($this->demoPassword) < 12) {
            throw new InvalidArgumentException('Renseigner MEDIATHECA_DEMO_PASSWORD avec au moins 12 caractères dans .env.local.');
        }
        $utc = new DateTimeZone('UTC');
        $today = new DateTimeImmutable('today', $utc);
        if ($this->demoDate !== null && $this->demoDate !== '') {
            $today = DateTimeImmutable::createFromFormat('!Y-m-d', $this->demoDate, $utc);
            if ($today === false || $today->format('Y-m-d') !== $this->demoDate) {
                throw new InvalidArgumentException('MEDIATHECA_DEMO_DATE doit utiliser le format AAAA-MM-JJ.');
            }
        }

        $sites = [
            new Library('OUEST', 'Médiathèque des Dunes', '10, allée fictive de l’Atlas'),
            new Library('EST', 'Médiathèque des Jardins', '8, place fictive des Amandiers'),
        ];
        $this->store($manager, ...$sites);
        $copies = $this->catalogue($manager, $sites);
        [$subscriptions, $staff] = $this->accounts($manager, $today, $this->demoPassword);
        $loans = $this->loans($manager, $today, $subscriptions, $copies);
        $this->reservationsAndTransfers($manager, $today, $sites, $copies, $subscriptions, $loans, $staff);
        $manager->flush();
    }

    /** @param list<Library> $sites @return list<Copy> */
    private function catalogue(ObjectManager $manager, array $sites): array
    {
        $places = ['du littoral', 'des arganiers', 'du vieux port', 'des dunes', 'de l’oasis', 'des remparts', 'des jardins', 'du plateau', 'de la médina', 'de la vallée'];
        $themes = ['Chroniques', 'Promenades', 'Mémoires', 'Carnets', 'Secrets', 'Cartes', 'Contes', 'Archives', 'Échos', 'Horizons',
            'Voyages', 'Portraits', 'Saisons', 'Légendes', 'Couleurs', 'Nuits', 'Lumières', 'Chemins', 'Voix', 'Photographies'];
        $firstNames = ['Nora', 'Idriss', 'Leïla', 'Yanis', 'Salma', 'Nadir', 'Amel', 'Jalil', 'Maya', 'Nassim'];
        $lastNames = ['Belle-Rive', 'des Dunes', 'Montclair', 'Valvert', 'Mialon', 'Clairbois', 'Rochebrune', 'de l’Oasis', 'Vermeil', 'Puyclair'];
        $publishers = ['Éditions fictives du Phare', 'Atelier fictif des Rives', 'Collection fictive du Jardin', 'Studio fictif du Plateau'];

        $contributors = [];
        for ($i = 0; $i < 100; ++$i) {
            $contributors[] = new Contributor($firstNames[$i % 10].' '.$lastNames[intdiv($i, 10)]);
        }
        $this->store($manager, ...$contributors);

        $works = [];
        for ($i = 0; $i < 200; ++$i) {
            $type = match ($i % 5) {
                3 => DocumentType::COMIC,
                4 => DocumentType::DVD,
                default => DocumentType::BOOK,
            };
            $work = new Work($themes[intdiv($i, 10)].' '.$places[$i % 10], $type);
            $works[] = $work;
            $this->store($manager, $work, new WorkContribution($work, $contributors[$i % 100], ContributorRole::AUTHOR));
        }

        $editions = [];
        for ($i = 0; $i < 250; ++$i) {
            $work = $works[$i % 200];
            $edition = new Edition(
                $work,
                $work->getTitle().($i >= 200 ? ' — édition revue' : ''),
                $work->getDocumentType() === DocumentType::DVD ? null : $this->isbn($i),
                $publishers[$i % count($publishers)],
                ($i >= 200 ? 2020 : 1995) + $i % 6,
            );
            $editions[] = $edition;
            $this->store($manager, $edition);
            if ($i % 7 === 0 && $work->getDocumentType() !== DocumentType::DVD) {
                $this->store($manager, new EditionContribution($edition, $contributors[($i + 13) % 100], ContributorRole::TRANSLATOR));
            }
            if ($work->getDocumentType() === DocumentType::COMIC) {
                $this->store($manager, new EditionContribution($edition, $contributors[($i + 31) % 100], ContributorRole::ILLUSTRATOR));
            }
        }

        $copies = [];
        for ($i = 0; $i < 400; ++$i) {
            $siteIndex = $i < 250 ? $i % 2 : ($i + 1) % 2;
            $copies[] = new Copy($editions[$i % 250], $sites[$siteIndex], sprintf('EMC-%04d', $i + 1));
        }
        $this->store($manager, ...$copies);

        return $copies;
    }

    private function isbn(int $index): string
    {
        $prefix = sprintf('9780000%05d', $index);
        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (int) $prefix[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return $prefix.((10 - $sum % 10) % 10);
    }

    /** @return array{list<Subscription>, User} */
    private function accounts(ObjectManager $manager, DateTimeImmutable $today, string $password): array
    {
        $plans = [
            new SubscriptionPlan('Découverte', 2, 14, 180),
            new SubscriptionPlan('Lecteur', 4, 21, 365),
            new SubscriptionPlan('Passion', 6, 28, 365),
        ];
        $this->store($manager, ...$plans);
        $subscriptions = [];
        for ($i = 0; $i < 50; ++$i) {
            $member = $this->account(sprintf('adherent%02d', $i + 1), sprintf('Adhérent fictif %02d', $i + 1), 'ROLE_ADHERENT', $password);
            $subscription = new Subscription($member, $plans[$i % 3], $today->modify($i < 40 ? '-90 days' : '-420 days'));
            $subscriptions[] = $subscription;
            $this->store($manager, $member, $subscription);
        }
        $staff = $this->account('bibliothecaire1', 'Bibliothécaire fictif 1', 'ROLE_BIBLIOTHECAIRE', $password);
        $this->store(
            $manager,
            $staff,
            $this->account('bibliothecaire2', 'Bibliothécaire fictif 2', 'ROLE_BIBLIOTHECAIRE', $password),
            $this->account('admin', 'Administrateur fictif', 'ROLE_ADMIN', $password),
        );

        return [$subscriptions, $staff];
    }

    private function account(string $login, string $name, string $role, string $password): User
    {
        $user = new User($login.'@mediatheca.invalid', $name, '', [$role]);
        $user->setPassword($this->hasher->hashPassword($user, $password));

        return $user;
    }

    /** @param list<Subscription> $subscriptions @param list<Copy> $copies @return array<int, Loan> */
    private function loans(ObjectManager $manager, DateTimeImmutable $today, array $subscriptions, array $copies): array
    {
        $loans = [];
        for ($i = 0; $i < 110; ++$i) {
            $copy = $copies[$i === 29 ? 250 : $i];
            $subscription = $subscriptions[$i < 30 ? $i : ($i - 30) % 50];
            $duration = $subscription->getLoanDurationDays();
            if ($i < 30) {
                $borrowed = $today->modify(sprintf('-%d days', $i < 10 ? $duration + 2 + $i % 4 : 3 + $i % 7));
            } elseif ($subscription->getEndsAt() <= $today) {
                $borrowed = $subscription->getStartsAt()->modify('+30 days');
            } else {
                $borrowed = $today->modify(sprintf('-%d days', 45 + $i % 10));
            }
            $loan = new Loan($copy, $subscription, $copy->getLibrary(), $borrowed);
            $loans[$i] = $loan;
            $this->store($manager, $loan);
            if ($i < 30) {
                $copy->changeStatus(CopyStatus::BORROWED);
                continue;
            }
            if ($i >= 107) {
                $loan->recordLoss($loan->getDueAt());
                $copy->changeStatus(CopyStatus::LOST);
                $this->store($manager, new Penalty($loan, PenaltyType::LOSS, '100.00', $loan->getDueAt()));
                continue;
            }

            $daysLate = $i >= 30 && $i <= 33 ? $i - 29 : 0;
            $returnedAt = $daysLate > 0 ? $loan->getDueAt()->modify("+$daysLate days") : $borrowed->modify('+8 days');
            $loan->recordReturn($returnedAt, $copy->getLibrary());
            if ($i >= 104) {
                $copy->changeStatus(CopyStatus::DAMAGED);
                $this->store($manager, new Penalty($loan, PenaltyType::DAMAGE, '30.00', $returnedAt));
            }
            if ($daysLate > 0) {
                $penalty = new Penalty($loan, PenaltyType::LATE, sprintf('%d.00', 2 * $daysLate), $returnedAt);
                if ($daysLate === 1) {
                    $penalty->settle(PenaltyStatus::PAID);
                } elseif ($daysLate === 2) {
                    $penalty->settle(PenaltyStatus::WAIVED);
                }
                $this->store($manager, $penalty);
            }
        }

        return $loans;
    }

    /**
     * @param list<Library> $sites
     * @param list<Copy> $copies
     * @param list<Subscription> $subscriptions
     * @param array<int, Loan> $loans
     */
    private function reservationsAndTransfers(
        ObjectManager $manager,
        DateTimeImmutable $today,
        array $sites,
        array $copies,
        array $subscriptions,
        array $loans,
        User $staff,
    ): void {
        for ($i = 0; $i < 5; ++$i) {
            $this->store($manager, new Reservation(
                $copies[0]->getEdition(),
                $subscriptions[$i + 5]->getMember(),
                $sites[$i % 2],
                $today->modify(sprintf('-%d days', 4 - intdiv($i, 2))),
            ));
        }

        for ($i = 110; $i < 118; ++$i) {
            $copy = $copies[$i];
            $origin = $copy->getLibrary();
            $needsTransfer = $i >= 112 && $i <= 115;
            $destination = $needsTransfer ? $sites[($i + 1) % 2] : $origin;
            $createdAt = $today->modify($i >= 116 ? '-10 days' : '-3 days');
            $reservation = new Reservation($copy->getEdition(), $subscriptions[$i - 90]->getMember(), $destination, $createdAt);
            if ($needsTransfer) {
                $reservation->assignForTransfer($copy);
                $transfer = new Transfer($copy, $origin, $destination, $staff, $createdAt->modify('+1 day'), $reservation);
                $transfer->send($createdAt->modify('+1 day'));
                $this->store($manager, $transfer);
                if ($i >= 114) {
                    $copy->changeStatus(CopyStatus::IN_TRANSFER);
                    $this->store($manager, $reservation);
                    continue;
                }
                $transfer->receive($today->modify('-1 day'));
                $copy->relocate($destination);
            }

            $reservation->markReady($copy, $today->modify($i >= 116 ? '-8 days' : '-1 day'));
            if ($i >= 116) {
                $reservation->expire($reservation->getExpiresAt());
            } else {
                $copy->changeStatus(CopyStatus::RESERVED);
            }
            $this->store($manager, $reservation);
        }

        foreach ([100, 101] as $i) {
            $loan = $loans[$i];
            $copy = $loan->getCopy();
            $borrowed = $loan->getBorrowedAt();
            $reservation = new Reservation($copy->getEdition(), $loan->getSubscription()->getMember(), $copy->getLibrary(), $borrowed->modify('-4 days'));
            $reservation->markReady($copy, $borrowed->modify('-1 day'));
            $reservation->collect($borrowed);
            $this->store($manager, $reservation);
        }

        foreach ([118, 119] as $i) {
            $copy = $copies[$i];
            $destination = $sites[($i + 1) % 2];
            $transfer = new Transfer($copy, $copy->getLibrary(), $destination, $staff, $today->modify('-2 days'));
            if ($i === 118) {
                $transfer->send($today->modify('-1 day'));
                $transfer->receive($today);
                $copy->relocate($destination);
            } else {
                $copy->changeStatus(CopyStatus::IN_TRANSFER);
            }
            $this->store($manager, $transfer);
        }
    }

    private function store(ObjectManager $manager, object ...$entities): void
    {
        foreach ($entities as $entity) {
            $violations = $this->validator->validate($entity);
            if (count($violations) > 0) {
                throw new InvalidArgumentException($entity::class.' — '.(string) $violations);
            }
            $manager->persist($entity);
        }
    }
}
