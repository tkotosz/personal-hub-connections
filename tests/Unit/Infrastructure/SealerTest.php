<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Infrastructure\Crypto\Sealer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** The sealer's edges: a value opens with its key only, and a key must be one. */
final class SealerTest extends TestCase
{
    public function testAValueOpensWithItsKeyOnly(): void
    {
        $sealer = new Sealer(base64_encode(str_repeat('a', 32)));
        $sealed = $sealer->seal('s3cret');

        self::assertStringNotContainsString('s3cret', $sealed);
        self::assertNotSame($sealed, $sealer->seal('s3cret'));
        self::assertSame('s3cret', $sealer->open($sealed));

        $this->expectException(RuntimeException::class);
        new Sealer(base64_encode(str_repeat('b', 32)))->open($sealed);
    }

    public function testAKeyIs32Bytes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Sealer(base64_encode('short'));
    }
}
