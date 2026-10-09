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

namespace Nexus\Cassini\Tests\Metadata;

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Metadata\Endpoint;
use Nexus\Cassini\Metadata\IndexedEndpoint;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Endpoint::class)]
#[CoversClass(IndexedEndpoint::class)]
final class EndpointTest extends TestCase
{
    private const string ENDPOINT = <<<'XML'
        <md:SingleLogoutService xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
          Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"
          Location="https://idp.example.com/slo"
          ResponseLocation="https://idp.example.com/slo/return"/>
        XML;
    private const string INDEXED = <<<'XML'
        <md:AssertionConsumerService xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
          Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"
          Location="https://sp.example.com/acs"
          ResponseLocation="https://sp.example.com/acs/return"
          index="1"
          isDefault="true"/>
        XML;

    public function testEndpointFromXml(): void
    {
        $samples = new Samples();
        $endpoint = Endpoint::fromXml($samples->element($samples->compact(self::ENDPOINT)));

        self::assertSame(Binding::HttpRedirect, $endpoint->binding);
        self::assertSame('https://idp.example.com/slo', $endpoint->location);
        self::assertSame('https://idp.example.com/slo/return', $endpoint->responseLocation);
    }

    public function testEndpointToXml(): void
    {
        $samples = new Samples();
        $endpoint = new Endpoint(
            Binding::HttpRedirect,
            'https://idp.example.com/slo',
            'https://idp.example.com/slo/return',
        );

        self::assertSame(
            $samples->compact(self::ENDPOINT),
            $samples->serialize($endpoint->toXml(new \DOMDocument(), 'SingleLogoutService')),
        );
    }

    public function testContentAndAttributesOfOtherNamespacesRoundTrip(): void
    {
        $samples = new Samples();
        $endpoint = $samples->compact(<<<'XML'
            <md:SingleSignOnService
              xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
              xmlns:ns8cf3cb13="urn:example:attr"
              Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"
              Location="https://idp.example.com/sso"
              ns8cf3cb13:Tier="gold">
              <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
              <ext:Hint xmlns:ext="urn:example:ext">cheap</ext:Hint>
            </md:SingleSignOnService>
            XML);
        $indexed = $samples->compact(<<<'XML'
            <md:AssertionConsumerService
              xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
              xmlns:ns8cf3cb13="urn:example:attr"
              Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"
              Location="https://sp.example.com/acs"
              ns8cf3cb13:Tier="gold"
              index="0">
              <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
              <ext:Hint xmlns:ext="urn:example:ext">cheap</ext:Hint>
            </md:AssertionConsumerService>
            XML);

        $readEndpoint = Endpoint::fromXml($samples->element($endpoint));
        $readIndexed = IndexedEndpoint::fromXml($samples->element($indexed));

        self::assertSame(['{urn:example:attr}Tier' => 'gold'], $readEndpoint->otherAttributes);
        self::assertSame(['{urn:example:attr}Tier' => 'gold'], $readIndexed->otherAttributes);
        self::assertSame('cheap', $readEndpoint->content[1]->text());
        self::assertSame('cheap', $readIndexed->content[1]->text());
        self::assertSame(
            $endpoint,
            $samples->serialize($readEndpoint->toXml(new \DOMDocument(), 'SingleSignOnService')),
        );
        self::assertSame(
            $indexed,
            $samples->serialize($readIndexed->toXml(new \DOMDocument(), 'AssertionConsumerService')),
        );

        $plain = Endpoint::fromXml($samples->element($samples->compact(self::ENDPOINT)));
        $plainIndexed = IndexedEndpoint::fromXml($samples->element($samples->compact(self::INDEXED)));

        self::assertSame([], $plain->content);
        self::assertSame([], $plain->otherAttributes);
        self::assertSame([], $plainIndexed->content);
        self::assertSame([], $plainIndexed->otherAttributes);
    }

    public function testEndpointWithACustomBindingRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize(
            (new Endpoint('urn:example:binding', 'https://idp.example.com/sso'))->toXml(
                new \DOMDocument(),
                'SingleSignOnService',
            ),
        );

        self::assertSame($samples->compact(<<<'XML'
            <md:SingleSignOnService xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
              Binding="urn:example:binding"
              Location="https://idp.example.com/sso"/>
            XML), $xml);

        $read = Endpoint::fromXml($samples->element($xml));

        self::assertSame('urn:example:binding', $read->binding);
        self::assertNull($read->responseLocation);
    }

    public function testIndexedEndpointFromXml(): void
    {
        $samples = new Samples();
        $endpoint = IndexedEndpoint::fromXml($samples->element($samples->compact(self::INDEXED)));

        self::assertSame(1, $endpoint->index);
        self::assertSame(Binding::HttpPost, $endpoint->binding);
        self::assertSame('https://sp.example.com/acs', $endpoint->location);
        self::assertTrue($endpoint->isDefault);
        self::assertSame('https://sp.example.com/acs/return', $endpoint->responseLocation);
    }

    public function testAnIndexAboveTheUnsignedShortRangeIsRefused(): void
    {
        $samples = new Samples();

        self::assertSame(65535, IndexedEndpoint::fromXml($samples->element(
            '<md:AssertionConsumerService index="65535" Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="https://sp.example.com/acs"/>',
        ))->index);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Attribute "index" of <md:AssertionConsumerService> must not exceed 65535.');

        IndexedEndpoint::fromXml($samples->element(
            '<md:AssertionConsumerService index="65536" Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST" Location="https://sp.example.com/acs"/>',
        ));
    }

    public function testIndexedEndpointToXml(): void
    {
        $samples = new Samples();
        $endpoint = new IndexedEndpoint(
            1,
            Binding::HttpPost,
            'https://sp.example.com/acs',
            true,
            'https://sp.example.com/acs/return',
        );

        self::assertSame(
            $samples->compact(self::INDEXED),
            $samples->serialize($endpoint->toXml(new \DOMDocument(), 'AssertionConsumerService')),
        );
    }

    public function testAnIndexedEndpointIsAnEndpoint(): void
    {
        $accept = static fn(Endpoint $endpoint): string => $endpoint->location;

        self::assertSame(
            'https://sp.example.com/acs',
            $accept(new IndexedEndpoint(0, Binding::HttpPost, 'https://sp.example.com/acs')),
        );
    }

    public function testMinimalIndexedEndpointRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize(
            (new IndexedEndpoint(0, 'urn:example:binding', 'https://sp.example.com/acs'))->toXml(
                new \DOMDocument(),
                'ArtifactResolutionService',
            ),
        );

        self::assertSame($samples->compact(<<<'XML'
            <md:ArtifactResolutionService xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
              Binding="urn:example:binding"
              Location="https://sp.example.com/acs"
              index="0"/>
            XML), $xml);

        $read = IndexedEndpoint::fromXml($samples->element($xml));

        self::assertSame(0, $read->index);
        self::assertSame('urn:example:binding', $read->binding);
        self::assertNull($read->isDefault);
        self::assertNull($read->responseLocation);
    }

    #[DataProvider('provideEndpointRejectsCases')]
    public function testEndpointRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        Endpoint::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideEndpointRejectsCases(): iterable
    {
        yield 'missing binding' => [
            '<md:SingleLogoutService xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" Location="https://idp.example.com/slo"/>',
            'Element <md:SingleLogoutService> is missing the required "Binding" attribute.',
        ];

        yield 'missing location' => [
            '<md:SingleLogoutService xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" Binding="urn:example:binding"/>',
            'Element <md:SingleLogoutService> is missing the required "Location" attribute.',
        ];
    }

    #[DataProvider('provideIndexedEndpointRejectsCases')]
    public function testIndexedEndpointRejects(string $attributes, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        IndexedEndpoint::fromXml((new Samples())->element(\sprintf(
            '<md:AssertionConsumerService xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" %s/>',
            $attributes,
        )));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideIndexedEndpointRejectsCases(): iterable
    {
        yield 'missing index' => [
            'Binding="urn:example:binding" Location="https://sp.example.com/acs"',
            'Element <md:AssertionConsumerService> is missing the required "index" attribute.',
        ];

        yield 'missing binding' => [
            'index="0" Location="https://sp.example.com/acs"',
            'Element <md:AssertionConsumerService> is missing the required "Binding" attribute.',
        ];

        yield 'missing location' => [
            'index="0" Binding="urn:example:binding"',
            'Element <md:AssertionConsumerService> is missing the required "Location" attribute.',
        ];

        yield 'invalid default flag' => [
            'index="0" Binding="urn:example:binding" Location="https://sp.example.com/acs" isDefault="yes"',
            'Attribute "isDefault" of <md:AssertionConsumerService> is not a valid boolean.',
        ];
    }
}
