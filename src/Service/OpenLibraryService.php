<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Import\Isbn;
use App\Service\Import\OpenLibraryException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OpenLibraryService
{
    private const string BASE = 'https://openlibrary.org';
    public const int MAX_BATCH = 5;

    public function __construct(
        private HttpClientInterface $client,
        private CacheInterface $cache,
        #[Autowire('%kernel.cache_dir%/open-library.lock')]
        private ?string $throttleFile,
        #[Autowire(env: 'default::OPEN_LIBRARY_CONTACT')]
        private ?string $contact = null,
    ) {
    }

    /**
     * Fetch exact edition metadata in one lookup. An absent ISBN maps to null.
     * @param list<string> $isbns
     * @return array<string, ?array>
     */
    public function lookupMany(array $isbns): array
    {
        if (count($isbns) > self::MAX_BATCH) {
            throw new \InvalidArgumentException('Cinq ISBN au maximum par lot.');
        }
        foreach ($isbns as $isbn) {
            if (Isbn::normalize($isbn) !== $isbn) {
                throw new \InvalidArgumentException('ISBN-13 canonique invalide.');
            }
        }
        if ($isbns === []) {
            return [];
        }

        $isbns = array_values(array_unique($isbns));
        sort($isbns);
        $query = ['bibkeys' => 'ISBN:'.implode(',ISBN:', $isbns), 'jscmd' => 'data', 'format' => 'json'];
        $books = $this->read('/api/books', $query) ?? [];
        $results = [];
        $enrichmentAvailable = true;
        foreach ($isbns as $isbn) {
            $book = $books['ISBN:'.$isbn] ?? null;
            if (!is_array($book)) {
                $results[$isbn] = null;
                continue;
            }
            $editionId = self::identifier($book['url'] ?? null, 'books', 'M');
            $workId = null;
            $edition = $work = [];
            $note = null;
            if ($editionId !== null && $enrichmentAvailable) {
                try {
                    $edition = $this->read('/books/'.$editionId.'.json') ?? [];
                    $workId = self::identifier($edition['works'][0]['key'] ?? null, 'works', 'W');
                    if ($workId !== null) {
                        $work = $this->read('/works/'.$workId.'.json') ?? [];
                    }
                } catch (OpenLibraryException $error) {
                    $enrichmentAvailable = false;
                    $note = 'Compléments indisponibles. '.$error->getMessage();
                }
            } elseif ($editionId !== null && !$enrichmentAvailable) {
                $note = 'Compléments ignorés après une erreur Open Library dans ce lot.';
            }

            $results[$isbn] = $this->record($isbn, $book, $edition, $work, $editionId, $workId, $note);
        }

        return $results;
    }

    private function record(string $isbn, array $book, array $edition, array $work, ?string $editionId, ?string $workId, ?string $note): array
    {
        $authors = [];
        foreach (array_slice(is_array($book['authors'] ?? null) ? $book['authors'] : [], 0, 20) as $author) {
            $name = self::plain($author['name'] ?? null, 255);
            if ($name === null) {
                continue;
            }
            $authorId = self::identifier($author['url'] ?? null, 'authors', 'A');
            $authors[$authorId ?? mb_strtolower($name)] = ['name' => $name, 'id' => $authorId];
        }
        $date = self::plain($book['publish_date'] ?? $edition['publish_date'] ?? null, 100);
        $language = $edition['languages'][0]['key'] ?? null;
        $description = $edition['description'] ?? $work['description'] ?? null;
        $cover = $book['cover']['large'] ?? $book['cover']['medium'] ?? $book['cover']['small'] ?? null;
        $coverId = $edition['covers'][0] ?? null;
        if (!self::isCover($cover)) {
            $cover = is_int($coverId) && $coverId > 0 ? "https://covers.openlibrary.org/b/id/$coverId-L.jpg" : null;
        }

        return [
            'isbn' => $isbn,
            'title' => self::plain($book['title'] ?? $edition['title'] ?? null, 255),
            'workTitle' => self::plain($work['title'] ?? null, 255),
            'authors' => array_values($authors),
            'publisher' => self::plain($book['publishers'][0]['name'] ?? $edition['publishers'][0] ?? null, 150),
            'date' => $date,
            'cover' => $cover,
            'description' => self::plain(is_array($description) ? ($description['value'] ?? null) : $description, 5000),
            'language' => is_string($language) && preg_match('~^/languages/([a-z]{3})$~D', $language, $code) ? $code[1] : null,
            'editionId' => $editionId,
            'workId' => $workId,
            'note' => $note,
        ];
    }

    public static function isCover(mixed $url): bool
    {
        return is_string($url) && preg_match('~^https://covers\.openlibrary\.org/b/(?:id|isbn|olid)/[A-Za-z0-9]+-[SML]\.jpg$~D', $url) === 1;
    }

    private static function identifier(mixed $value, string $kind, string $suffix): ?string
    {
        $host = is_string($value) ? parse_url($value, PHP_URL_HOST) : null;
        if ($host !== null && $host !== 'openlibrary.org') {
            return null;
        }
        $path = is_string($value) ? parse_url($value, PHP_URL_PATH) : null;

        return is_string($path) && preg_match("~^/$kind/(OL[0-9]{1,12}$suffix)(?:/|$)~", $path, $matches) ? $matches[1] : null;
    }

    private static function plain(mixed $value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value !== '' ? mb_substr($value, 0, $max) : null;
    }

    private function read(string $path, array $query = []): ?array
    {
        $key = 'ol-v1-'.hash('sha256', $path.http_build_query($query));

        return $this->cache->get($key, function (ItemInterface $item) use ($path, $query): ?array {
            $payload = $this->limitedRequest($path, $query);
            $item->expiresAfter($payload === null || $payload === [] ? 600 : 86_400);

            return $payload;
        });
    }

    private function limitedRequest(string $path, array $query): ?array
    {
        if ($this->throttleFile === null) {
            return $this->request($path, $query);
        }
        $lock = @fopen($this->throttleFile, 'c+');
        if ($lock === false) {
            throw new OpenLibraryException('Impossible de préparer la limitation des requêtes.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new OpenLibraryException('Une recherche Open Library est déjà en cours. Réessaie dans un instant.');
            }
            $wait = 1.05 - (microtime(true) - (float) stream_get_contents($lock));
            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
            ftruncate($lock, 0);
            rewind($lock);
            fwrite($lock, (string) microtime(true));

            return $this->request($path, $query);
        } finally {
            fclose($lock);
        }
    }

    private function request(string $path, array $query): ?array
    {
        $userAgent = 'Mediatheca/1.0 (EMC educational catalogue)';
        if (filter_var($this->contact, FILTER_VALIDATE_EMAIL) !== false) {
            $userAgent = 'Mediatheca/1.0 ('.$this->contact.')';
        }
        try {
            $response = $this->client->request('GET', self::BASE.$path, [
                'query' => $query, 'headers' => ['Accept' => 'application/json', 'User-Agent' => $userAgent],
                'max_redirects' => 0, 'timeout' => 3, 'max_duration' => 4,
            ]);
            $status = $response->getStatusCode();
            if ($status === 404) {
                return null;
            }
            if ($status !== 200) {
                $message = $status === 429 ? 'Open Library limite les demandes. Réessaie plus tard.'
                    : sprintf('Open Library a répondu avec une erreur HTTP %d.', $status);
                throw new OpenLibraryException($message);
            }

            $body = $response->getContent(false);
            if (!str_starts_with(ltrim($body), '{')) {
                throw new OpenLibraryException('Open Library a renvoyé une réponse inattendue.');
            }

            return json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (TransportExceptionInterface $error) {
            throw new OpenLibraryException('Connexion à Open Library impossible ou délai dépassé.', previous: $error);
        } catch (\JsonException $error) {
            throw new OpenLibraryException('La réponse Open Library est illisible.', previous: $error);
        }
    }
}
