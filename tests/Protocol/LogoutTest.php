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
use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\AbstractMessage;
use Nexus\Cassini\Protocol\AbstractStatusResponse;
use Nexus\Cassini\Protocol\LogoutRequest;
use Nexus\Cassini\Protocol\LogoutResponse;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Protocol\StatusCode;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(LogoutRequest::class)]
#[CoversClass(LogoutResponse::class)]
#[CoversClass(AbstractStatusResponse::class)]
#[CoversClass(AbstractMessage::class)]
final class LogoutTest extends TestCase
{
    private const string REQUEST = <<<'XML'
        <samlp:LogoutRequest
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_logout-1"
          Version="2.0"
          IssueInstant="2026-09-15T13:00:00Z"
          Destination="https://idp.example.com/slo"
          NotOnOrAfter="2026-09-15T13:05:00Z"
          Reason="urn:oasis:names:tc:SAML:2.0:logout:user">
          <saml:Issuer>https://sp.example.com</saml:Issuer>
          <saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:transient">_opaque</saml:NameID>
          <samlp:SessionIndex>_session-1</samlp:SessionIndex>
          <samlp:SessionIndex>_session-2</samlp:SessionIndex>
        </samlp:LogoutRequest>
        XML;
    private const string RESPONSE = <<<'XML'
        <samlp:LogoutResponse
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_logout-2"
          Version="2.0"
          IssueInstant="2026-09-15T13:00:01Z"
          Destination="https://sp.example.com/slo"
          InResponseTo="_logout-1">
          <saml:Issuer>https://idp.example.com</saml:Issuer>
          <samlp:Status>
            <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success">
              <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:PartialLogout"/>
            </samlp:StatusCode>
          </samlp:Status>
        </samlp:LogoutResponse>
        XML;

    public function testRequestFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::REQUEST);
        $request = LogoutRequest::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($request->toXml(new \DOMDocument())));
        self::assertSame(NameIdFormat::Transient, $request->nameId?->format);
        self::assertSame(['_session-1', '_session-2'], $request->sessionIndexes);
        self::assertSame('2026-09-15T13:05:00+00:00', $request->notOnOrAfter?->format(\DATE_ATOM));
    }

    public function testRequestToXml(): void
    {
        $samples = new Samples();

        self::assertSame(
            $samples->compact(self::REQUEST),
            $samples->serialize($this->fullRequest()->toXml(new \DOMDocument())),
        );
    }

    public function testMinimalRequestRoundTrips(): void
    {
        $samples = new Samples();
        $request = new LogoutRequest('_l', new \DateTimeImmutable('2026-09-15T13:00:00Z'), new NameId('scott'));
        $xml = $samples->serialize($request->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <samlp:LogoutRequest
              xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
              xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              ID="_l"
              Version="2.0"
              IssueInstant="2026-09-15T13:00:00Z">
              <saml:NameID>scott</saml:NameID>
            </samlp:LogoutRequest>
            XML), $xml);

        $read = LogoutRequest::fromXml($samples->element($xml));

        self::assertSame($xml, $samples->serialize($read->toXml(new \DOMDocument())));
        self::assertSame([], $read->sessionIndexes);
        self::assertNull($read->notOnOrAfter);
        self::assertNull($read->reason);
    }

    #[DataProvider('provideRequestRequiresOneIdentifierCases')]
    public function testRequestRequiresOneIdentifier(string $children): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:LogoutRequest> must hold either a <saml:NameID> or a <saml:BaseID>.');

        LogoutRequest::fromXml((new Samples())->element(\sprintf(
            '<samlp:LogoutRequest ID="_l" Version="2.0" IssueInstant="2026-09-15T13:00:00Z">%s</samlp:LogoutRequest>',
            $children,
        )));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRequestRequiresOneIdentifierCases(): iterable
    {
        yield 'neither' => [''];

        yield 'both' => ['<saml:BaseID/><saml:NameID>scott</saml:NameID>'];
    }

    public function testRequestWithBaseIdRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->compact(<<<'XML'
            <samlp:LogoutRequest
              xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
              xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              ID="_l"
              Version="2.0"
              IssueInstant="2026-09-15T13:00:00Z">
              <saml:BaseID
                xmlns:ext="urn:example:ext"
                xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                xsi:type="ext:CardId">42</saml:BaseID>
              <samlp:SessionIndex>_session-1</samlp:SessionIndex>
            </samlp:LogoutRequest>
            XML);
        $request = LogoutRequest::fromXml($samples->element($xml));

        self::assertNull($request->nameId);
        self::assertSame('42', $request->baseId?->text());
        self::assertSame($xml, $samples->serialize($request->toXml(new \DOMDocument())));
    }

    public function testRequestRejectsRepeatedNameId(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:LogoutRequest> has more than one <saml:NameID> child.');

        LogoutRequest::fromXml((new Samples())->element(<<<'XML'
            <samlp:LogoutRequest ID="_l" Version="2.0" IssueInstant="2026-09-15T13:00:00Z">
              <saml:NameID>a</saml:NameID>
              <saml:NameID>b</saml:NameID>
            </samlp:LogoutRequest>
            XML));
    }

    public function testRequestRejectsRepeatedBaseId(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:LogoutRequest> has more than one <saml:BaseID> child.');

        LogoutRequest::fromXml((new Samples())->element('<samlp:LogoutRequest ID="_l" Version="2.0" IssueInstant="2026-09-15T13:00:00Z"><saml:BaseID/><saml:BaseID/></samlp:LogoutRequest>'));
    }

    public function testRequestRejectsEncryptedIdentifier(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Child <saml:EncryptedID> of <samlp:LogoutRequest> must be decrypted first.');

        LogoutRequest::fromXml((new Samples())->element('<samlp:LogoutRequest ID="_l" Version="2.0" IssueInstant="2026-09-15T13:00:00Z"><saml:EncryptedID/></samlp:LogoutRequest>'));
    }

    public function testRequestRejectsAnotherMessage(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <samlp:LogoutRequest> element, got <samlp:AuthnRequest>.');

        LogoutRequest::fromXml((new Samples())->element('<samlp:AuthnRequest ID="_l" Version="2.0" IssueInstant="2026-09-15T13:00:00Z"/>'));
    }

    public function testResponseFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::RESPONSE);
        $response = LogoutResponse::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($response->toXml(new \DOMDocument())));
        self::assertSame([StatusCode::PartialLogout], $response->status->subCodes);
        self::assertSame('_logout-1', $response->inResponseTo);
    }

    public function testResponseToXml(): void
    {
        $samples = new Samples();

        self::assertSame(
            $samples->compact(self::RESPONSE),
            $samples->serialize($this->fullResponse()->toXml(new \DOMDocument())),
        );
    }

    public function testResponseRejectsAnotherMessage(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <samlp:LogoutResponse> element, got <samlp:Response>.');

        LogoutResponse::fromXml((new Samples())->element('<samlp:Response ID="_l" Version="2.0" IssueInstant="2026-09-15T13:00:00Z"/>'));
    }

    private function fullRequest(): LogoutRequest
    {
        return new LogoutRequest(
            '_logout-1',
            new \DateTimeImmutable('2026-09-15T13:00:00Z'),
            new NameId('_opaque', NameIdFormat::Transient),
            issuer: new NameId('https://sp.example.com'),
            destination: 'https://idp.example.com/slo',
            sessionIndexes: ['_session-1', '_session-2'],
            notOnOrAfter: new \DateTimeImmutable('2026-09-15T13:05:00Z'),
            reason: 'urn:oasis:names:tc:SAML:2.0:logout:user',
        );
    }

    private function fullResponse(): LogoutResponse
    {
        return new LogoutResponse(
            '_logout-2',
            new \DateTimeImmutable('2026-09-15T13:00:01Z'),
            new Status(StatusCode::Success, [StatusCode::PartialLogout]),
            '_logout-1',
            new NameId('https://idp.example.com'),
            'https://sp.example.com/slo',
        );
    }
}
