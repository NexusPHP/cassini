<?php

declare(strict_types=1);

/**
 * This file is part of Cassini.
 *
 * (c) 2026 John Paul E. Balandan, CPA <paulbalandan@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Nexus\Cassini\Tests\Credential;

use Nexus\Cassini\Credential\DerReader;
use Nexus\Cassini\Exception\CredentialException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(DerReader::class)]
final class DerReaderTest extends TestCase
{
    public function testReadsBytesAndTracksTheRemainder(): void
    {
        $reader = new DerReader("\x30\x81");

        self::assertSame(2, $reader->remaining());
        self::assertSame(0x30, $reader->readByte());
        self::assertSame(0x81, $reader->readByte());
        self::assertSame(0, $reader->remaining());

        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage('ECDSA signature is truncated.');

        $reader->readByte();
    }

    #[DataProvider('provideReadLengthCases')]
    public function testReadLength(string $hex, int $expected): void
    {
        self::assertSame($expected, (new DerReader((string) hex2bin($hex)))->readLength());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideReadLengthCases(): iterable
    {
        yield 'zero' => ['00', 0];

        yield 'largest short form' => ['7f', 127];

        yield 'smallest long form' => ['8180', 128];

        yield 'largest supported' => ['81ff', 255];
    }

    #[DataProvider('provideReadLengthRejectsCases')]
    public function testReadLengthRejects(string $hex, string $message): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage($message);

        (new DerReader((string) hex2bin($hex)))->readLength();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideReadLengthRejectsCases(): iterable
    {
        yield 'indefinite' => ['80', 'ECDSA signature uses an unsupported DER length encoding.'];

        yield 'two byte length' => ['820100', 'ECDSA signature uses an unsupported DER length encoding.'];

        yield 'non-minimal long form' => ['8106', 'ECDSA signature length is not minimally encoded.'];

        yield 'truncated long form' => ['81', 'ECDSA signature is truncated.'];
    }

    #[DataProvider('provideReadIntegerCases')]
    public function testReadInteger(string $hex, string $expectedHex): void
    {
        $reader = new DerReader((string) hex2bin($hex));

        self::assertSame($expectedHex, bin2hex($reader->readInteger(4)));
        self::assertSame(0, $reader->remaining());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideReadIntegerCases(): iterable
    {
        yield 'zero' => ['020100', '00000000'];

        yield 'small' => ['020101', '00000001'];

        yield 'leading zero for high bit' => ['02050080000000', '80000000'];

        yield 'full width' => ['02047fffffff', '7fffffff'];
    }

    #[DataProvider('provideReadIntegerRejectsCases')]
    public function testReadIntegerRejects(string $hex, string $message): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage($message);

        (new DerReader((string) hex2bin($hex)))->readInteger(4);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideReadIntegerRejectsCases(): iterable
    {
        yield 'not an integer' => ['040101', 'ECDSA signature component is not a DER INTEGER.'];

        yield 'zero length' => ['0200', 'ECDSA signature component has a malformed length.'];

        yield 'overrun' => ['02050102', 'ECDSA signature component has a malformed length.'];

        yield 'negative' => ['020180', 'ECDSA signature component is negative.'];

        yield 'non-minimal' => ['02020001', 'ECDSA signature component is not minimally encoded.'];

        yield 'exceeds curve size' => ['02050100000000', 'ECDSA signature component exceeds the curve size.'];
    }
}
