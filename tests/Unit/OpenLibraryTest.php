<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\Import\Isbn;
use App\Service\Import\OpenLibraryException;
use App\Service\OpenLibraryService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenLibraryTest extends TestCase
{
    #[DataProvider('isbnCases')]
    public function testIsbn(string $input, ?string $result): void
    {
        self::assertSame($result, Isbn::normalize($input));
    }

    public static function isbnCases(): iterable
    {
        yield ['0-14-032872-6', '9780140328721'];
        yield ['0-8044-2957-X', '9780804429573'];
        yield ["978–0 14 032872–1", '9780140328721'];
        yield ['9780140328722', null];
        yield ['0140328725', null];
        yield ['978/0140328721', null];
    }

    public function testFixedEndpointsMetadataAndCache(): void
    {
        $isbn = '9780140328721';
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = $url;
            self::assertSame('GET', $method);
            self::assertSame(0, $options['max_redirects']);
            self::assertSame('openlibrary.org', parse_url($url, PHP_URL_HOST));

            return match (parse_url($url, PHP_URL_PATH)) {
                '/api/books' => new MockResponse('{"ISBN:9780140328721":{"title":"Titre","url":"http://openlibrary.org/books/OL12M/example","authors":[{"name":"Auteur","url":"https://openlibrary.org/authors/OL3A/example"}],"publishers":[{"name":"Éditeur"}],"publish_date":"May 2010","cover":{"large":"https://evil.invalid/image.jpg"}}}'),
                '/books/OL12M.json' => new MockResponse('{"works":[{"key":"/works/OL42W"}],"languages":[{"key":"/languages/fre"}],"covers":[12]}'),
                '/works/OL42W.json' => new MockResponse('{"title":"Œuvre","description":{"value":"Description source"}}'),
                default => throw new \LogicException('Destination inattendue.'),
            };
        });
        $service = new OpenLibraryService($client, new ArrayAdapter(), null);
        $result = $service->lookupMany([$isbn])[$isbn];
        self::assertSame('Titre', $result['title']);
        self::assertSame('Œuvre', $result['workTitle']);
        self::assertSame('OL12M', $result['editionId']);
        self::assertSame('OL42W', $result['workId']);
        self::assertSame('OL3A', $result['authors'][0]['id']);
        self::assertSame('fre', $result['language']);
        self::assertSame('Description source', $result['description']);
        self::assertSame('https://covers.openlibrary.org/b/id/12-L.jpg', $result['cover']);
        self::assertSame($result, $service->lookupMany([$isbn])[$isbn]);
        self::assertCount(3, $requests);
    }

    #[DataProvider('failureCases')]
    public function testFailures(int $status, string $body, string $message): void
    {
        $client = new MockHttpClient(new MockResponse($body, ['http_code' => $status]));
        $this->expectException(OpenLibraryException::class);
        $this->expectExceptionMessage($message);
        (new OpenLibraryService($client, new ArrayAdapter(), null))->lookupMany(['9780140328721']);
    }

    public static function failureCases(): iterable
    {
        yield [429, '{}', 'limite'];
        yield [503, '{}', 'HTTP 503'];
        yield [302, '{}', 'HTTP 302'];
        yield [200, '[]', 'inattendue'];
        yield [200, '{', 'illisible'];
    }

    public function testTransportFailure(): void
    {
        $client = new MockHttpClient(static fn () => throw new TransportException('Délai dépassé'));
        $this->expectException(OpenLibraryException::class);
        $this->expectExceptionMessage('délai dépassé');
        (new OpenLibraryService($client, new ArrayAdapter(), null))->lookupMany(['9780140328721']);
    }

    public function testNotFound(): void
    {
        $client = new MockHttpClient(new MockResponse('{}'));
        self::assertSame(['9780140328721' => null], (new OpenLibraryService($client, new ArrayAdapter(), null))->lookupMany(['9780140328721']));
    }
}
