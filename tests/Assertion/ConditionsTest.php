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

namespace Nexus\Cassini\Tests\Assertion;

use Nexus\Cassini\Assertion\AudienceRestriction;
use Nexus\Cassini\Assertion\Conditions;
use Nexus\Cassini\Assertion\ProxyRestriction;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Conditions::class)]
#[CoversClass(AudienceRestriction::class)]
#[CoversClass(ProxyRestriction::class)]
final class ConditionsTest extends TestCase
{
    private const string FULL = <<<'XML'
        <saml:Conditions xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          NotBefore="2026-09-15T11:59:00Z" NotOnOrAfter="2026-09-15T12:05:00Z">
          <saml:AudienceRestriction>
            <saml:Audience>https://sp.example.com</saml:Audience>
            <saml:Audience>https://other.example.com</saml:Audience>
          </saml:AudienceRestriction>
          <saml:AudienceRestriction>
            <saml:Audience>https://federation.example.com</saml:Audience>
          </saml:AudienceRestriction>
          <saml:OneTimeUse/>
          <saml:ProxyRestriction Count="2">
            <saml:Audience>https://proxy.example.com</saml:Audience>
          </saml:ProxyRestriction>
        </saml:Conditions>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $conditions = Conditions::fromXml($samples->element($samples->compact(self::FULL)));

        self::assertSame('2026-09-15T11:59:00+00:00', $conditions->notBefore?->format(\DATE_ATOM));
        self::assertSame('2026-09-15T12:05:00+00:00', $conditions->notOnOrAfter?->format(\DATE_ATOM));
        self::assertCount(2, $conditions->audienceRestrictions);
        self::assertSame(['https://sp.example.com', 'https://other.example.com'], $conditions->audienceRestrictions[0]->audiences);
        self::assertSame(['https://federation.example.com'], $conditions->audienceRestrictions[1]->audiences);
        self::assertTrue($conditions->oneTimeUse);
        self::assertSame(2, $conditions->proxyRestriction?->count);
        self::assertSame(['https://proxy.example.com'], $conditions->proxyRestriction->audiences);
    }

    public function testToXml(): void
    {
        $conditions = new Conditions(
            new \DateTimeImmutable('2026-09-15T11:59:00Z'),
            new \DateTimeImmutable('2026-09-15T12:05:00Z'),
            [
                new AudienceRestriction(['https://sp.example.com', 'https://other.example.com']),
                new AudienceRestriction(['https://federation.example.com']),
            ],
            true,
            new ProxyRestriction(2, ['https://proxy.example.com']),
        );

        $samples = new Samples();

        self::assertSame(
            $samples->compact(self::FULL),
            $samples->serialize($conditions->toXml(new \DOMDocument())),
        );
    }

    public function testEmptyConditionsRoundTrip(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new Conditions())->toXml(new \DOMDocument()));

        self::assertSame('<saml:Conditions xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"/>', $xml);

        $conditions = Conditions::fromXml($samples->element($xml));

        self::assertNull($conditions->notBefore);
        self::assertNull($conditions->notOnOrAfter);
        self::assertSame([], $conditions->audienceRestrictions);
        self::assertFalse($conditions->oneTimeUse);
        self::assertNull($conditions->proxyRestriction);
    }

    public function testEmptyProxyRestrictionRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new ProxyRestriction())->toXml(new \DOMDocument()));

        self::assertSame('<saml:ProxyRestriction xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"/>', $xml);

        $read = ProxyRestriction::fromXml($samples->element($xml));

        self::assertNull($read->count);
        self::assertSame([], $read->audiences);
    }

    public function testConditionsOfAnExtensionTypeAreWrittenFirst(): void
    {
        $samples = new Samples();
        $conditions = new Conditions(
            oneTimeUse: true,
            otherConditions: [
                $samples->element(
                    '<saml:Condition xmlns:ext="urn:example:ext" xsi:type="ext:Geo">EU</saml:Condition>',
                ),
            ],
        );

        self::assertSame($samples->compact(<<<'XML'
            <saml:Conditions xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <saml:Condition
                xmlns:ext="urn:example:ext"
                xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                xsi:type="ext:Geo">EU</saml:Condition>
              <saml:OneTimeUse/>
            </saml:Conditions>
            XML), $samples->serialize($conditions->toXml(new \DOMDocument())));
        self::assertSame([], (new Conditions())->otherConditions);
    }

    #[DataProvider('provideRejectsConditionsItDoesNotUnderstandCases')]
    public function testRejectsConditionsItDoesNotUnderstand(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        Conditions::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRejectsConditionsItDoesNotUnderstandCases(): iterable
    {
        yield 'typed extension point' => [
            '<saml:Conditions><saml:Condition xsi:type="saml:OneTimeUseType"/></saml:Conditions>',
            'Condition <saml:Condition> is not supported.',
        ];

        yield 'substitution group member' => [
            '<saml:Conditions><saml:OneTimeUse/><ext:DelegationRestriction xmlns:ext="urn:example:ext"/></saml:Conditions>',
            'Condition <ext:DelegationRestriction> is not supported.',
        ];

        yield 'known name in another namespace' => [
            '<saml:Conditions><samlp:AudienceRestriction/></saml:Conditions>',
            'Condition <samlp:AudienceRestriction> is not supported.',
        ];

        yield 'repeated one-time use' => [
            '<saml:Conditions><saml:OneTimeUse/><saml:OneTimeUse/></saml:Conditions>',
            'Element <saml:Conditions> has more than one <saml:OneTimeUse> child.',
        ];

        yield 'repeated proxy restriction' => [
            '<saml:Conditions><saml:ProxyRestriction/><saml:ProxyRestriction/></saml:Conditions>',
            'Element <saml:Conditions> has more than one <saml:ProxyRestriction> child.',
        ];
    }

    public function testAudienceRestrictionRequiresAnAudience(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:AudienceRestriction> must hold at least one <saml:Audience>.');

        AudienceRestriction::fromXml((new Samples())->element('<saml:AudienceRestriction/>'));
    }
}
