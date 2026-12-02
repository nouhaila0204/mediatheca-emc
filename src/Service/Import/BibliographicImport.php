<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Work;
use App\Entity\WorkContribution;
use App\Enum\DocumentType;
use App\Service\OpenLibraryService;
use Doctrine\DBAL\Exception as DatabaseException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;

final class BibliographicImport
{
    public function __construct(
        private OpenLibraryService $source,
        private ManagerRegistry $doctrine,
        private LoggerInterface $logger,
    ) {
    }

    public function preview(string $input): array
    {
        $isbn = Isbn::normalize($input);
        if ($isbn === null) {
            return $this->result('invalid', mb_substr($input, 0, 120), 'Le numéro ISBN ou sa clé de contrôle est invalide.');
        }
        if ($existing = $this->existing($isbn)) {
            return $existing;
        }

        try {
            $record = $this->source->lookupMany([$isbn])[$isbn] ?? null;
        } catch (OpenLibraryException $error) {
            return $this->result('error', $isbn, $error->getMessage());
        }
        if ($record === null) {
            return $this->result('missing', $isbn, 'Aucune édition trouvée dans Open Library.');
        }

        return $this->existing($isbn, $record['editionId']) ?? ['status' => 'preview', 'record' => $record];
    }

    /** @param list<string> $inputs @return list<array> */
    public function batch(array $inputs): array
    {
        if (count($inputs) > OpenLibraryService::MAX_BATCH) {
            throw new \InvalidArgumentException('Un lot accepte cinq entrées au maximum.');
        }
        $queue = $results = [];
        foreach ($inputs as $index => $input) {
            $isbn = Isbn::normalize($input);
            if ($isbn === null) {
                $results[$index] = $this->result('invalid', mb_substr($input, 0, 120), 'ISBN invalide.');
            } elseif ($existing = $this->existing($isbn)) {
                $results[$index] = $existing;
            } else {
                $queue[$index] = $isbn;
            }
        }
        $error = null;
        try {
            $records = $this->source->lookupMany(array_values($queue));
        } catch (OpenLibraryException $exception) {
            $records = [];
            $error = $exception->getMessage();
        }
        foreach ($queue as $index => $isbn) {
            $record = $records[$isbn] ?? null;
            $results[$index] = match (true) {
                $error !== null => $this->result('error', $isbn, $error),
                $record === null => $this->result('missing', $isbn, 'Aucune édition trouvée dans Open Library.'),
                default => $this->save($record),
            };
        }
        ksort($results);

        return array_values($results);
    }

    public function candidates(array $record): array
    {
        $manager = $this->manager();
        $works = $manager->getRepository(Work::class)->findBy([
            'documentType' => DocumentType::BOOK, 'title' => array_values(array_unique(array_filter([$record['title'], $record['workTitle']]))),
        ], ['id' => 'ASC']);
        $matched = $record['workId'] === null ? null : $manager->getRepository(Work::class)->findOneBy(['openLibraryId' => $record['workId']]);
        $authors = $manager->getRepository(Contributor::class)->findBy(['name' => array_column($record['authors'], 'name')], ['id' => 'ASC']);

        return ['works' => $works, 'matchedWork' => $matched, 'authors' => $authors];
    }

    /**
     * Le record et ses identifiants de provenance viennent de l’aperçu serveur.
     * Les choix locaux ne sont renseignés qu’après confirmation manuelle.
     */
    public function save(array $record, ?int $workChoice = null, array $authorChoices = [], bool $separateAuthors = false): array
    {
        $isbn = $record['isbn'];
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            try {
                return $this->manager()->wrapInTransaction(function (EntityManagerInterface $manager) use ($record, $workChoice, $authorChoices, $separateAuthors): array {
                    if ($existing = $this->existing($record['isbn'], $record['editionId'])) {
                        return $existing;
                    }
                    if ($problem = $this->validate($record)) {
                        return $this->result('review', $record['isbn'], $problem, $record['title']);
                    }
                    $work = $this->selectWork($manager, $record, $workChoice);
                    if (is_string($work)) {
                        return $this->result('review', $record['isbn'], $work, $record['title']);
                    }
                    if ($work === null) {
                        $authors = $this->selectAuthors($manager, $record['authors'], $authorChoices, $separateAuthors);
                        if (is_string($authors)) {
                            return $this->result('review', $record['isbn'], $authors, $record['title']);
                        }
                        $work = new Work($record['workTitle'] ?? $record['title'], DocumentType::BOOK, $record['workId']);
                        $manager->persist($work);
                        foreach ($authors as $author) {
                            $manager->persist($author);
                            $manager->persist(new WorkContribution($work, $author));
                        }
                    }

                    $edition = new Edition($work, $record['title'], $record['isbn'], $record['publisher'],
                        $this->year($record['date']), $record['cover'], $record['editionId'],
                        $record['date'], $record['language'], $record['description'],
                    );
                    $manager->persist($edition);
                    $manager->flush();

                    $missing = array_keys(array_filter([
                        'éditeur' => $record['publisher'], 'date' => $record['date'], 'couverture' => $record['cover'],
                        'description' => $record['description'], 'langue' => $record['language'],
                    ], static fn (?string $value): bool => $value === null));
                    $details = $missing === [] ? 'Édition créée.' : 'Édition créée. Champs absents · '.implode(', ', $missing).'.';

                    return $this->result('imported', $record['isbn'], trim($details.' '.($record['note'] ?? '')), $edition->getTitle(), $edition->getId());
                });
            } catch (UniqueConstraintViolationException|RetryableException) {
                $this->doctrine->resetManager();
            } catch (DatabaseException $error) {
                $this->doctrine->resetManager();
                $this->logger->error('Échec de la transaction d’import bibliographique.', ['exception' => $error]);
                break;
            }
        }

        return $this->result('error', $isbn, 'L’enregistrement a échoué. Réessaie après avoir vérifié le catalogue.');
    }

    private function selectWork(EntityManagerInterface $manager, array $record, ?int $choice): Work|string|null
    {
        $candidates = $this->candidates($record);
        $matched = $candidates['matchedWork'];
        if ($matched !== null) {
            if ($matched->getDocumentType() !== DocumentType::BOOK || ($choice !== null && $choice !== $matched->getId())) {
                return 'L’identifiant Open Library correspond déjà à une autre œuvre du catalogue.';
            }

            return $matched;
        }
        if ($choice !== null && $choice > 0) {
            $work = $manager->find(Work::class, $choice);
            if (!$work || $work->getDocumentType() !== DocumentType::BOOK || ($record['workId'] !== null && $work->getOpenLibraryId() !== null)) {
                return 'L’œuvre sélectionnée est introuvable ou possède un identifiant Open Library différent.';
            }

            return $work;
        }

        return $choice === null && $candidates['works'] !== [] ? 'Un titre similaire existe. Confirme l’association ou la création d’une œuvre distincte.' : null;
    }

    private function selectAuthors(EntityManagerInterface $manager, array $authors, array $authorChoices, bool $separate): array|string
    {
        $repository = $manager->getRepository(Contributor::class);
        $resolved = [];
        foreach ($authors as $author) {
            $id = $author['id'];
            $name = $author['name'];
            $known = $id === null ? null : $repository->findOneBy(['openLibraryId' => $id]);
            if ($known !== null) {
                $resolved['local-'.$known->getId()] = $known;
                continue;
            }
            $homonyms = $repository->findBy(['name' => $name]);
            $chosen = array_values(array_filter($homonyms, static fn (Contributor $candidate): bool =>
                in_array($candidate->getId(), $authorChoices, true) && ($id === null || $candidate->getOpenLibraryId() === null)));
            if (count($chosen) > 1 || ($chosen === [] && $homonyms !== [] && !$separate)) {
                return sprintf('Vérifie l’identité de « %s » ou confirme la création d’une fiche distincte.', $name);
            }
            $authorKey = $id ?? mb_strtolower($name);
            if ($chosen !== []) {
                $resolved['local-'.$chosen[0]->getId()] = $chosen[0];
            } elseif (!isset($resolved[$authorKey])) {
                $resolved[$authorKey] = new Contributor($name, $id);
            }
        }

        return array_values($resolved);
    }

    private function validate(array $record): ?string
    {
        if (Isbn::normalize($record['isbn']) !== $record['isbn']) {
            return 'L’ISBN de cet aperçu est invalide.';
        }
        if ($record['title'] === null || $record['authors'] === []) {
            return 'Le titre et au moins un auteur sont nécessaires. Complète la fiche avant de l’enregistrer.';
        }
        $lengths = ['title' => 255, 'workTitle' => 255, 'publisher' => 150, 'date' => 100, 'description' => 5000];
        foreach ($lengths as $field => $limit) {
            if ($record[$field] !== null && mb_strlen($record[$field]) > $limit) {
                return sprintf('Un champ dépasse la longueur autorisée (%d caractères).', $limit);
            }
        }
        if ($record['cover'] !== null && !OpenLibraryService::isCover($record['cover'])) {
            return 'La couverture doit utiliser une URL d’image HTTPS de covers.openlibrary.org.';
        }
        if ($record['language'] !== null && !preg_match('/^[a-z]{3}$/D', $record['language'])) {
            return 'Indique un code de langue de trois lettres, par exemple fra ou eng.';
        }
        if (count($record['authors']) > 20) {
            return 'Une fiche accepte au maximum vingt auteurs.';
        }
        foreach ($record['authors'] as $author) {
            if (mb_strlen($author['name']) > 255) {
                return 'Le nom d’un auteur dépasse 255 caractères.';
            }
        }

        return null;
    }

    private function existing(string $isbn, ?string $editionId = null): ?array
    {
        $repository = $this->manager()->getRepository(Edition::class);
        $edition = $repository->findOneBy(['isbn' => $isbn]);
        if ($edition === null && $editionId !== null) {
            $edition = $repository->findOneBy(['openLibraryId' => $editionId]);
        }

        return $edition === null ? null : $this->result(
            'existing', $isbn, 'Une fiche correspondante existe dans le catalogue. Ouvre-la pour la consulter.',
            $edition->getTitle(), $edition->getId(),
        );
    }

    private function year(?string $date): ?int
    {
        preg_match_all('/(?<!\d)[12]\d{3}(?!\d)/', $date ?? '', $years);

        return count(array_unique($years[0])) === 1 ? (int) $years[0][0] : null;
    }

    private function manager(): EntityManagerInterface
    {
        return $this->doctrine->getManager();
    }

    private function result(string $status, string $isbn, string $detail, ?string $title = null, ?int $edition = null): array
    {
        return compact('status', 'isbn', 'detail', 'title', 'edition');
    }
}
