<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\PenaltyService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PenaltyCalculationTest extends TestCase
{
    #[DataProvider('lateCases')]
    public function testRoundLateDays(int $seconds, int $expected): void
    {
        $due = new DateTimeImmutable('2026-12-02T10:00:00+00:00');
        self::assertSame($expected, PenaltyService::lateDays($due, $due->setTimestamp($due->getTimestamp() + $seconds)));
    }

    public static function lateCases(): iterable
    {
        yield [-1, 0];
        yield [0, 0];
        yield [1, 1];
        yield [86_400, 1];
        yield [86_401, 2];
    }
}
