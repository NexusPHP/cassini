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

namespace Nexus\Cassini\Tests\Protocol;

use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\ArtifactResolve;
use Nexus\Cassini\Protocol\ArtifactResponse;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\Element;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(ArtifactResolve::class)]
#[CoversClass(ArtifactResponse::class)]
final class ArtifactTest extends TestCase
{
    private const string RESOLVE = <<<'XML'
        <samlp:ArtifactResolve
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_resolve-1"
          Version="2.0"
          IssueInstant="2026-09-15T12:00:00Z"
          Destination="https://idp.example.com/artifact">
          <saml:Issuer>https://sp.example.com</saml:Issuer>
          <samlp:Artifact>AAQAAMh48/1oXIM+sDo7Dh2qMp1HM4IF5DaRNmDj6RdUmllwn9jJHyEgIi8=</samlp:Artifact>
        </samlp:ArtifactResolve>
        XML;
    private const string RESPONSE = <<<'XML'
        <samlp:ArtifactResponse
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_artifact-response-1"
          Version="2.0"
          IssueInstant="2026-09-15T12:00:01Z"
          InResponseTo="_resolve-1">
          <saml:Issuer>https://idp.example.com</saml:Issuer>
          <samlp:Status>
            <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
          </samlp:Status>
          <samlp:Response ID="_response-1" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
            <samlp:Status>
              <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
            </samlp:Status>
          </samlp:Response>
        </samlp:ArtifactResponse>
        XML;

    public function testResolveFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::RESOLVE);
        $resolve = ArtifactResolve::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($resolve->toXml(new \DOMDocument())));
        self::assertSame('_resolve-1', $resolve->id);
        self::assertSame('AAQAAMh48/1oXIM+sDo7Dh2qMp1HM4IF5DaRNmDj6RdUmllwn9jJHyEgIi8=', $resolve->artifact);
    }

    public function testResolveToXml(): void
    {
        $samples = new Samples();
        $resolve = new ArtifactResolve(
            '_resolve-1',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            'AAQAAMh48/1oXIM+sDo7Dh2qMp1HM4IF5DaRNmDj6RdUmllwn9jJHyEgIi8=',
            new NameId('https://sp.example.com'),
            'https://idp.example.com/artifact',
        );

        self::assertSame($samples->compact(self::RESOLVE), $samples->serialize($resolve->toXml(new \DOMDocument())));
    }

    #[DataProvider('provideResolveRejectsCases')]
    public function testResolveRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        ArtifactResolve::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideResolveRejectsCases(): iterable
    {
        yield 'another message' => [
            '<samlp:ArtifactResponse ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Expected a <samlp:ArtifactResolve> element, got <samlp:ArtifactResponse>.',
        ];

        yield 'no artifact' => [
            '<samlp:ArtifactResolve ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Element <samlp:ArtifactResolve> is missing the required <samlp:Artifact> child.',
        ];

        yield 'blank artifact' => [
            '<samlp:ArtifactResolve ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><samlp:Artifact/></samlp:ArtifactResolve>',
            'Element <samlp:Artifact> must not be empty.',
        ];

        yield 'repeated artifact' => [
            '<samlp:ArtifactResolve ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><samlp:Artifact>YQ==</samlp:Artifact><samlp:Artifact>Yg==</samlp:Artifact></samlp:ArtifactResolve>',
            'Element <samlp:ArtifactResolve> has more than one <samlp:Artifact> child.',
        ];
    }

    public function testResponseFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::RESPONSE);
        $response = ArtifactResponse::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($response->toXml(new \DOMDocument())));
        self::assertSame('_resolve-1', $response->inResponseTo);
        self::assertInstanceOf(Element::class, $response->message);
        self::assertSame('_response-1', Response::fromXml($response->message)->id);
    }

    public function testResponseToXml(): void
    {
        $samples = new Samples();
        $response = new ArtifactResponse(
            '_artifact-response-1',
            new \DateTimeImmutable('2026-09-15T12:00:01Z'),
            new Status(),
            '_resolve-1',
            new NameId('https://idp.example.com'),
            message: $samples->element($samples->compact(<<<'XML'
                <samlp:Response ID="_response-1" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
                  <samlp:Status>
                    <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
                  </samlp:Status>
                </samlp:Response>
                XML)),
        );

        self::assertSame($samples->compact(self::RESPONSE), $samples->serialize($response->toXml(new \DOMDocument())));
    }

    public function testResponseWithoutAMessageRoundTrips(): void
    {
        $samples = new Samples();
        $response = new ArtifactResponse('_r', new \DateTimeImmutable('2026-09-15T12:00:00Z'), new Status());
        $xml = $samples->serialize($response->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <samlp:ArtifactResponse
              xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
              xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              ID="_r"
              Version="2.0"
              IssueInstant="2026-09-15T12:00:00Z">
              <samlp:Status>
                <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
              </samlp:Status>
            </samlp:ArtifactResponse>
            XML), $xml);
        self::assertNull(ArtifactResponse::fromXml($samples->element($xml))->message);
    }

    #[DataProvider('provideResponseRejectsCases')]
    public function testResponseRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        ArtifactResponse::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideResponseRejectsCases(): iterable
    {
        yield 'another message' => [
            '<samlp:ArtifactResolve ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Expected a <samlp:ArtifactResponse> element, got <samlp:ArtifactResolve>.',
        ];

        yield 'no status' => [
            '<samlp:ArtifactResponse ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Element <samlp:ArtifactResponse> is missing the required <samlp:Status> child.',
        ];

        yield 'two messages' => [
            <<<'XML'
                <samlp:ArtifactResponse ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
                  <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
                  <samlp:Response/>
                  <samlp:LogoutRequest/>
                </samlp:ArtifactResponse>
                XML,
            'Element <samlp:ArtifactResponse> must hold no more than one protocol message.',
        ];

        yield 'a message on each side of the status' => [
            <<<'XML'
                <samlp:ArtifactResponse ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
                  <samlp:Response/>
                  <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
                  <samlp:Response/>
                </samlp:ArtifactResponse>
                XML,
            'Element <samlp:ArtifactResponse> must hold no more than one protocol message.',
        ];

        yield 'a message before the status' => [
            <<<'XML'
                <samlp:ArtifactResponse ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
                  <samlp:Response/>
                  <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
                </samlp:ArtifactResponse>
                XML,
            'The protocol message of <samlp:ArtifactResponse> must follow its <samlp:Status>.',
        ];

        yield 'a message that does not follow the status directly' => [
            <<<'XML'
                <samlp:ArtifactResponse ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
                  <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
                  <ds:Signature/>
                  <samlp:Response/>
                </samlp:ArtifactResponse>
                XML,
            'The protocol message of <samlp:ArtifactResponse> must follow its <samlp:Status>.',
        ];
    }

    public function testResponseTakesNoHeaderElementAsItsMessage(): void
    {
        $response = ArtifactResponse::fromXml((new Samples())->element(<<<'XML'
            <samlp:ArtifactResponse ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
              <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
              <saml:Issuer>https://idp.example.com</saml:Issuer>
              <ds:Signature/>
              <samlp:Extensions><ext:Hint xmlns:ext="urn:example:ext"/></samlp:Extensions>
            </samlp:ArtifactResponse>
            XML));

        self::assertNull($response->message);
    }
}
