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

use Nexus\Cassini\Credential\EcdsaSignature;
use Nexus\Cassini\Exception\CredentialException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(EcdsaSignature::class)]
final class EcdsaSignatureTest extends TestCase
{
    /**
     * @param positive-int $componentLength
     */
    #[DataProvider('provideRoundTripCases')]
    public function testRoundTrip(string $rawHex, int $componentLength, string $derHex): void
    {
        $raw = (string) hex2bin($rawHex);
        $der = (string) hex2bin($derHex);

        self::assertSame($derHex, bin2hex(EcdsaSignature::fromRaw($raw, $componentLength)->toDer()));
        self::assertSame($rawHex, bin2hex(EcdsaSignature::fromDer($der, $componentLength)->toRaw()));
        self::assertSame($rawHex, bin2hex(EcdsaSignature::fromRaw($raw, $componentLength)->toRaw()));
        self::assertSame($derHex, bin2hex(EcdsaSignature::fromDer($der, $componentLength)->toDer()));
    }

    /**
     * @return iterable<string, array{string, positive-int, string}>
     */
    public static function provideRoundTripCases(): iterable
    {
        yield 'short components' => ['0000000100000002', 4, '3006020101020102'];

        yield 'high bit needs leading zero' => ['800000007fffffff', 4, '300d0205008000000002047fffffff'];

        yield 'zero component' => ['0000000000000001', 4, '3006020100020101'];

        yield 'short form sequence length' => [
            str_repeat('7f', 61).str_repeat('7f', 61),
            61,
            '307e023d'.str_repeat('7f', 61).'023d'.str_repeat('7f', 61),
        ];

        yield 'smallest long form sequence length' => [
            str_repeat('7f', 62).str_repeat('7f', 62),
            62,
            '308180023e'.str_repeat('7f', 62).'023e'.str_repeat('7f', 62),
        ];

        yield 'P-521 with leading zeros' => [
            str_repeat('ff', 66).str_repeat('ff', 66),
            66,
            '30818a024300'.str_repeat('ff', 66).'024300'.str_repeat('ff', 66),
        ];
    }

    public function testFromRawRejectsWrongLength(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage('Raw ECDSA signature must be 4 bytes, got 3.');

        EcdsaSignature::fromRaw('abc', 2);
    }

    #[DataProvider('provideFromDerRejectsMalformedInputCases')]
    public function testFromDerRejectsMalformedInput(string $derHex, string $message): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage($message);

        EcdsaSignature::fromDer((string) hex2bin($derHex), 4);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFromDerRejectsMalformedInputCases(): iterable
    {
        yield 'empty' => ['', 'ECDSA signature is truncated.'];

        yield 'not a sequence' => ['0406020101020102', 'ECDSA signature is not a DER SEQUENCE.'];

        yield 'sequence length too long' => ['3007020101020102', 'ECDSA signature has a malformed SEQUENCE length.'];

        yield 'sequence length too short' => ['3005020101020102', 'ECDSA signature has a malformed SEQUENCE length.'];

        yield 'component not an integer' => ['3006040101020102', 'ECDSA signature component is not a DER INTEGER.'];

        yield 'negative component' => ['3006020180020101', 'ECDSA signature component is negative.'];

        yield 'trailing data inside the sequence' => ['3009020101020102020103', 'ECDSA signature has trailing data.'];
    }
}
