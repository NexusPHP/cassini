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

use Nexus\Cassini\Assertion\Advice;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Advice::class)]
final class AdviceTest extends TestCase
{
    private const string FULL = <<<'XML'
        <saml:Advice xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
          <saml:AssertionIDRef>_earlier-1</saml:AssertionIDRef>
          <saml:AssertionURIRef>https://idp.example.com/assertions/2</saml:AssertionURIRef>
          <saml:AssertionURIRef>https://idp.example.com/assertions/3</saml:AssertionURIRef>
          <saml:Assertion ID="_advice-1" Version="2.0" IssueInstant="2026-09-15T11:00:00Z">
            <saml:Issuer>https://idp.example.com</saml:Issuer>
            <ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#"/>
          </saml:Assertion>
          <saml:EncryptedAssertion>
            <xenc:EncryptedData xmlns:xenc="http://www.w3.org/2001/04/xmlenc#"/>
          </saml:EncryptedAssertion>
          <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
          <ext:Hint xmlns:ext="urn:example:ext">cheap</ext:Hint>
        </saml:Advice>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::FULL);
        $advice = Advice::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($advice->toXml(new \DOMDocument())));
        self::assertSame(['_earlier-1'], $advice->assertionIdRefs);
        self::assertSame(
            ['https://idp.example.com/assertions/2', 'https://idp.example.com/assertions/3'],
            $advice->assertionUriRefs,
        );
        self::assertCount(1, $advice->assertions);
        self::assertSame('_advice-1', $advice->assertions[0]->attribute('ID'));
        self::assertCount(1, $advice->encryptedAssertions);
        self::assertCount(2, $advice->others);
        self::assertSame('cheap', $advice->others[1]->text());
    }

    public function testToXml(): void
    {
        $samples = new Samples();
        $advice = new Advice(
            ['_earlier-1'],
            ['https://idp.example.com/assertions/2', 'https://idp.example.com/assertions/3'],
            [
                $samples->element($samples->compact(<<<'XML'
                    <saml:Assertion ID="_advice-1" Version="2.0" IssueInstant="2026-09-15T11:00:00Z">
                      <saml:Issuer>https://idp.example.com</saml:Issuer>
                      <ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#"/>
                    </saml:Assertion>
                    XML)),
            ],
            [
                $samples->element(
                    '<saml:EncryptedAssertion><xenc:EncryptedData xmlns:xenc="http://www.w3.org/2001/04/xmlenc#"/></saml:EncryptedAssertion>',
                ),
            ],
            [
                $samples->element('<ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>'),
                $samples->element('<ext:Hint xmlns:ext="urn:example:ext">cheap</ext:Hint>'),
            ],
        );

        self::assertSame($samples->compact(self::FULL), $samples->serialize($advice->toXml(new \DOMDocument())));
    }

    public function testEmptyAdviceRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new Advice())->toXml(new \DOMDocument()));

        self::assertSame('<saml:Advice xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"/>', $xml);

        $advice = Advice::fromXml($samples->element($xml));

        self::assertSame([], $advice->assertionIdRefs);
        self::assertSame([], $advice->assertionUriRefs);
        self::assertSame([], $advice->assertions);
        self::assertSame([], $advice->encryptedAssertions);
        self::assertSame([], $advice->others);
    }

    public function testUnknownElementsOfTheAssertionNamespaceAreNotKept(): void
    {
        $advice = Advice::fromXml((new Samples())->element('<saml:Advice><saml:Unknown/></saml:Advice>'));

        self::assertSame([], $advice->others);
    }

    #[DataProvider('provideFromXmlRejectsCases')]
    public function testFromXmlRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        Advice::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFromXmlRejectsCases(): iterable
    {
        yield 'blank identifier reference' => [
            '<saml:Advice><saml:AssertionIDRef/></saml:Advice>',
            'Element <saml:AssertionIDRef> must not be empty.',
        ];

        yield 'blank location reference' => [
            '<saml:Advice><saml:AssertionURIRef> </saml:AssertionURIRef></saml:Advice>',
            'Element <saml:AssertionURIRef> must not be empty.',
        ];
    }

    public function testAnAssertionThatCannotBeReadIsStillCarried(): void
    {
        $advice = Advice::fromXml((new Samples())->element(
            '<saml:Advice><saml:Assertion><saml:Subject><saml:EncryptedID/></saml:Subject></saml:Assertion></saml:Advice>',
        ));

        self::assertCount(1, $advice->assertions);
    }
}
