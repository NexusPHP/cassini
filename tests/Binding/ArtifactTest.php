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

namespace Nexus\Cassini\Tests\Binding;

use Nexus\Cassini\Binding\Artifact;
use Nexus\Cassini\Exception\BindingException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Artifact::class)]
final class ArtifactTest extends TestCase
{
    /**
     * SAML bindings §3.6.8, the request artifact of the worked example.
     */
    private const string SPEC_ARTIFACT = 'AAQAADWNEw5VT47wcO4zX/iEzMmFQvGknDfws2ZtqSGdkNSbsW1cmVR0bzU=';

    private const string SPEC_ISSUER = 'https://IdentityProvider.com/SAML';

    public function testTheArtifactOfTheSpecificationIsReadAndWrittenAgain(): void
    {
        $artifact = Artifact::fromBase64(self::SPEC_ARTIFACT);

        self::assertSame(0, $artifact->endpointIndex);
        self::assertSame(sha1(self::SPEC_ISSUER, true), $artifact->sourceId);
        self::assertSame('9c37f0b3666da9219d90d49bb16d5c9954746f35', bin2hex($artifact->messageHandle));
        self::assertTrue($artifact->isIssuedBy(self::SPEC_ISSUER));
        self::assertFalse($artifact->isIssuedBy('https://ServiceProvider.com/SAML'));
        self::assertSame(self::SPEC_ARTIFACT, $artifact->toBase64());
    }

    public function testAnIssuerGetsARandomHandleAndItsOwnSourceId(): void
    {
        $first = Artifact::fromIssuer('https://idp.example.com', 7);
        $second = Artifact::fromIssuer('https://idp.example.com', 7);

        self::assertSame(7, $first->endpointIndex);
        self::assertSame(sha1('https://idp.example.com', true), $first->sourceId);
        self::assertSame(20, \strlen($first->messageHandle));
        self::assertNotSame($first->messageHandle, $second->messageHandle);
        self::assertSame(60, \strlen($first->toBase64()));
    }

    public function testASourceIdThatIsAPrefixOfTheHashIsNotTheIssuer(): void
    {
        $artifact = Artifact::fromBase64(base64_encode("\x00\x04\x00\x00".substr(sha1(self::SPEC_ISSUER, true), 0, 19)."\x00".str_repeat('h', 20)));

        self::assertFalse($artifact->isIssuedBy(self::SPEC_ISSUER));
    }

    /**
     * @param int<0, 65535> $index
     */
    #[DataProvider('provideTheEndpointIndexTravelsInTwoBytesCases')]
    public function testTheEndpointIndexTravelsInTwoBytes(int $index, string $hex): void
    {
        $artifact = Artifact::fromIssuer('https://idp.example.com', $index);

        $bytes = base64_decode($artifact->toBase64(), true);

        self::assertNotFalse($bytes);
        self::assertSame(\sprintf('0004%s', $hex), bin2hex(substr($bytes, 0, 4)));
        self::assertSame($index, Artifact::fromBase64($artifact->toBase64())->endpointIndex);
    }

    /**
     * @return iterable<string, array{int<0, 65535>, string}>
     */
    public static function provideTheEndpointIndexTravelsInTwoBytesCases(): iterable
    {
        yield 'zero' => [0, '0000'];

        yield 'one' => [1, '0001'];

        yield 'high byte' => [256, '0100'];

        yield 'the largest' => [65535, 'ffff'];
    }

    public function testWhiteSpaceAroundTheBase64TextIsIgnored(): void
    {
        $artifact = Artifact::fromBase64(\sprintf("\n  %s\n  ", self::SPEC_ARTIFACT));

        self::assertSame(self::SPEC_ARTIFACT, $artifact->toBase64());
    }

    #[DataProvider('provideTextThatIsNotAnArtifactIsRefusedCases')]
    public function testTextThatIsNotAnArtifactIsRefused(string $text, string $message): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage($message);

        Artifact::fromBase64($text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTextThatIsNotAnArtifactIsRefusedCases(): iterable
    {
        $length = 'The artifact must be the base64 text of 44 bytes.';

        yield 'empty' => ['', $length];

        yield 'one byte' => [base64_encode("\x00"), $length];

        yield 'not base64' => ['*'.substr(self::SPEC_ARTIFACT, 1), $length];

        yield 'one byte short' => [base64_encode("\x00\x04".str_repeat('a', 41)), $length];

        yield 'one byte long' => [base64_encode("\x00\x04".str_repeat('a', 43)), $length];

        yield 'a type code alone' => [base64_encode("\x00\x02"), 'Artifact type 0x0002 is not supported.'];

        yield 'a SAML 1.1 type 0x0001 artifact of 42 bytes' => [base64_encode("\x00\x01".str_repeat('a', 40)), 'Artifact type 0x0001 is not supported.'];

        yield 'an unknown type at the SAML 2.0 length' => [base64_encode("\xFF\x04".str_repeat('a', 42)), 'Artifact type 0xff04 is not supported.'];
    }
}
