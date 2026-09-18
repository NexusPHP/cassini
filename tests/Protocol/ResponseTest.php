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

use Nexus\Cassini\Assertion\Assertion;
use Nexus\Cassini\Assertion\AuthnContextClass;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\AbstractMessage;
use Nexus\Cassini\Protocol\AbstractStatusResponse;
use Nexus\Cassini\Protocol\Consent;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Protocol\StatusCode;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Response::class)]
#[CoversClass(AbstractStatusResponse::class)]
#[CoversClass(AbstractMessage::class)]
final class ResponseTest extends TestCase
{
    private const string FULL = <<<'XML'
        <samlp:Response
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_response-1"
          Version="2.0"
          IssueInstant="2026-09-15T12:00:00Z"
          Destination="https://sp.example.com/acs"
          Consent="urn:oasis:names:tc:SAML:2.0:consent:prior"
          InResponseTo="_request-1">
          <saml:Issuer>https://idp.example.com</saml:Issuer>
          <samlp:Extensions xmlns:ext="urn:example:ext">
            <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
          </samlp:Extensions>
          <samlp:Status>
            <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
          </samlp:Status>
          <saml:Assertion ID="_a1" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
            <saml:Issuer>https://idp.example.com</saml:Issuer>
          </saml:Assertion>
          <saml:Assertion ID="_a2" Version="2.0" IssueInstant="2026-09-15T12:00:01Z">
            <saml:Issuer>https://idp.example.com</saml:Issuer>
          </saml:Assertion>
        </samlp:Response>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::FULL);
        $response = Response::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($response->toXml(new \DOMDocument())));
        self::assertSame(Consent::Prior, $response->consent);
        self::assertSame('2026-09-15T12:00:00+00:00', $response->issueInstant->format(\DATE_ATOM));
        self::assertSame(
            ['_a1', '_a2'],
            array_map(static fn(Assertion $assertion): string => $assertion->id, $response->assertions),
        );
    }

    public function testToXml(): void
    {
        $samples = new Samples();

        self::assertSame(
            $samples->compact(self::FULL),
            $samples->serialize($this->fullResponse()->toXml(new \DOMDocument())),
        );
    }

    public function testMinimalResponseRoundTrips(): void
    {
        $samples = new Samples();
        $response = new Response('_r', new \DateTimeImmutable('2026-09-15T12:00:00Z'), new Status(StatusCode::Requester));
        $xml = $samples->serialize($response->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <samlp:Response
              xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
              xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              ID="_r"
              Version="2.0"
              IssueInstant="2026-09-15T12:00:00Z">
              <samlp:Status>
                <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Requester"/>
              </samlp:Status>
            </samlp:Response>
            XML), $xml);

        $read = Response::fromXml($samples->element($xml));

        self::assertSame($xml, $samples->serialize($read->toXml(new \DOMDocument())));
        self::assertSame(StatusCode::Requester, $read->status->code);
        self::assertNull($read->issuer);
        self::assertNull($read->destination);
        self::assertNull($read->consent);
        self::assertNull($read->inResponseTo);
        self::assertSame([], $read->assertions);
    }

    public function testReadsTheSharedSampleResponse(): void
    {
        $samples = new Samples();
        $response = Response::fromXml(new Element($samples->responseElement($samples->response())));

        self::assertSame(Samples::RESPONSE_ID, $response->id);
        self::assertSame('https://idp.example.com', $response->issuer?->value);
        self::assertSame(StatusCode::Success, $response->status->code);
        self::assertSame(Samples::ASSERTION_ID, $response->assertions[0]->id);
    }

    public function testReadsTheSimpleSamlPhpResponse(): void
    {
        $xml = file_get_contents(\sprintf('%s/../Fixtures/interop/simplesamlphp-signed-response.xml', __DIR__));
        self::assertIsString($xml);

        $root = (new DocumentLoader())->load($xml)->documentElement;
        self::assertInstanceOf(\DOMElement::class, $root);

        $response = Response::fromXml(new Element($root));

        self::assertSame(StatusCode::Success, $response->status->code);
        self::assertCount(1, $response->assertions);
        self::assertSame(AuthnContextClass::Password, $response->assertions[0]->authnStatements[0]->context->classRef);
        self::assertSame(NameIdFormat::Transient, $response->assertions[0]->subject?->nameId?->format);
    }

    public function testRequiresStatus(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> is missing the required <samlp:Status> child.');

        Response::fromXml((new Samples())->element('<samlp:Response ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>'));
    }

    public function testRejectsAnotherMessage(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <samlp:Response> element, got <samlp:LogoutResponse>.');

        Response::fromXml((new Samples())->element('<samlp:LogoutResponse ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>'));
    }

    public function testRejectsEncryptedAssertion(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Child <saml:EncryptedAssertion> of <samlp:Response> must be decrypted first.');

        Response::fromXml((new Samples())->element(<<<'XML'
            <samlp:Response ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
              <samlp:Status>
                <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
              </samlp:Status>
              <saml:EncryptedAssertion/>
            </samlp:Response>
            XML));
    }

    private function fullResponse(): Response
    {
        $issuer = new NameId('https://idp.example.com');

        return new Response(
            '_response-1',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new Status(),
            '_request-1',
            $issuer,
            'https://sp.example.com/acs',
            Consent::Prior,
            [(new Samples())->element('<ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>')],
            [
                new Assertion('_a1', new \DateTimeImmutable('2026-09-15T12:00:00Z'), $issuer),
                new Assertion('_a2', new \DateTimeImmutable('2026-09-15T12:00:01Z'), $issuer),
            ],
        );
    }
}
