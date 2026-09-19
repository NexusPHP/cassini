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
use Nexus\Cassini\Protocol\ManageNameIdRequest;
use Nexus\Cassini\Protocol\ManageNameIdResponse;
use Nexus\Cassini\Protocol\NameIdMappingRequest;
use Nexus\Cassini\Protocol\NameIdMappingResponse;
use Nexus\Cassini\Protocol\NameIdPolicy;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(ManageNameIdRequest::class)]
#[CoversClass(ManageNameIdResponse::class)]
#[CoversClass(NameIdMappingRequest::class)]
#[CoversClass(NameIdMappingResponse::class)]
final class NameIdManagementTest extends TestCase
{
    private const string HEADER = 'ID="_m" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"';
    private const string MANAGE = <<<'XML'
        <samlp:ManageNameIDRequest
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_m"
          Version="2.0"
          IssueInstant="2026-09-15T12:00:00Z">
          <saml:Issuer>https://sp.example.com</saml:Issuer>
          <saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent">_old</saml:NameID>
          %s
        </samlp:ManageNameIDRequest>
        XML;
    private const string MAPPING_REQUEST = <<<'XML'
        <samlp:NameIDMappingRequest
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_m"
          Version="2.0"
          IssueInstant="2026-09-15T12:00:00Z">
          %s
          <samlp:NameIDPolicy Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent"/>
        </samlp:NameIDMappingRequest>
        XML;
    private const string MAPPING_RESPONSE = <<<'XML'
        <samlp:NameIDMappingResponse
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_m"
          Version="2.0"
          IssueInstant="2026-09-15T12:00:00Z"
          InResponseTo="_request">
          <samlp:Status>
            <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
          </samlp:Status>
          <saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent">_mapped</saml:NameID>
        </samlp:NameIDMappingResponse>
        XML;

    public function testManageRequestWithANewIdentifierRoundTrips(): void
    {
        $samples = new Samples();
        $full = $samples->compact(\sprintf(self::MANAGE, '<samlp:NewID>_new</samlp:NewID>'));
        $request = ManageNameIdRequest::fromXml($samples->element($full));

        self::assertSame('_old', $request->nameId->value);
        self::assertSame('_new', $request->newId);
        self::assertSame($full, $samples->serialize($request->toXml(new \DOMDocument())));
        self::assertSame($full, $samples->serialize((new ManageNameIdRequest(
            '_m',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new NameId('_old', NameIdFormat::Persistent),
            '_new',
            new NameId('https://sp.example.com'),
        ))->toXml(new \DOMDocument())));
    }

    public function testManageRequestThatTerminatesRoundTrips(): void
    {
        $samples = new Samples();
        $full = $samples->compact(\sprintf(self::MANAGE, '<samlp:Terminate/>'));
        $request = ManageNameIdRequest::fromXml($samples->element($full));

        self::assertNull($request->newId);
        self::assertSame($full, $samples->serialize($request->toXml(new \DOMDocument())));
        self::assertSame($full, $samples->serialize((new ManageNameIdRequest(
            '_m',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new NameId('_old', NameIdFormat::Persistent),
            null,
            new NameId('https://sp.example.com'),
        ))->toXml(new \DOMDocument())));
    }

    #[DataProvider('provideManageRequestRejectsCases')]
    public function testManageRequestRejects(string $children, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        ManageNameIdRequest::fromXml((new Samples())->element(\sprintf(
            '<samlp:ManageNameIDRequest %s>%s</samlp:ManageNameIDRequest>',
            self::HEADER,
            $children,
        )));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideManageRequestRejectsCases(): iterable
    {
        yield 'no name identifier' => [
            '<samlp:Terminate/>',
            'Element <samlp:ManageNameIDRequest> is missing the required <saml:NameID> child.',
        ];

        yield 'repeated name identifier' => [
            '<saml:NameID>a</saml:NameID><saml:NameID>b</saml:NameID><samlp:Terminate/>',
            'Element <samlp:ManageNameIDRequest> has more than one <saml:NameID> child.',
        ];

        yield 'encrypted identifier' => [
            '<saml:EncryptedID/><samlp:Terminate/>',
            'Child <saml:EncryptedID> of <samlp:ManageNameIDRequest> must be decrypted first.',
        ];

        yield 'new encrypted identifier' => [
            '<saml:NameID>a</saml:NameID><samlp:NewEncryptedID/>',
            'Child <samlp:NewEncryptedID> of <samlp:ManageNameIDRequest> must be decrypted first.',
        ];

        yield 'neither a new identifier nor a termination' => [
            '<saml:NameID>a</saml:NameID>',
            'Element <samlp:ManageNameIDRequest> must hold either a <samlp:NewID> or a <samlp:Terminate>.',
        ];

        yield 'a new identifier with a termination' => [
            '<saml:NameID>a</saml:NameID><samlp:NewID>b</samlp:NewID><samlp:Terminate/>',
            'Element <samlp:ManageNameIDRequest> must hold either a <samlp:NewID> or a <samlp:Terminate>.',
        ];

        yield 'blank new identifier' => [
            '<saml:NameID>a</saml:NameID><samlp:NewID/>',
            'Element <samlp:NewID> must not be empty.',
        ];

        yield 'repeated new identifier' => [
            '<saml:NameID>a</saml:NameID><samlp:NewID>b</samlp:NewID><samlp:NewID>c</samlp:NewID>',
            'Element <samlp:ManageNameIDRequest> has more than one <samlp:NewID> child.',
        ];

        yield 'repeated termination' => [
            '<saml:NameID>a</saml:NameID><samlp:Terminate/><samlp:Terminate/>',
            'Element <samlp:ManageNameIDRequest> has more than one <samlp:Terminate> child.',
        ];
    }

    public function testManageRequestRejectsAnotherMessage(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <samlp:ManageNameIDRequest> element, got <samlp:LogoutRequest>.');

        ManageNameIdRequest::fromXml((new Samples())->element(\sprintf('<samlp:LogoutRequest %s/>', self::HEADER)));
    }

    public function testManageResponseRoundTrips(): void
    {
        $samples = new Samples();
        $response = new ManageNameIdResponse('_m', new \DateTimeImmutable('2026-09-15T12:00:00Z'), new Status(), '_request');
        $xml = $samples->serialize($response->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <samlp:ManageNameIDResponse
              xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
              xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              ID="_m"
              Version="2.0"
              IssueInstant="2026-09-15T12:00:00Z"
              InResponseTo="_request">
              <samlp:Status>
                <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
              </samlp:Status>
            </samlp:ManageNameIDResponse>
            XML), $xml);
        self::assertSame('_request', ManageNameIdResponse::fromXml($samples->element($xml))->inResponseTo);
    }

    public function testManageResponseRejectsAnotherMessage(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <samlp:ManageNameIDResponse> element, got <samlp:LogoutResponse>.');

        ManageNameIdResponse::fromXml((new Samples())->element(\sprintf('<samlp:LogoutResponse %s/>', self::HEADER)));
    }

    public function testMappingRequestWithANameIdentifierRoundTrips(): void
    {
        $samples = new Samples();
        $full = $samples->compact(\sprintf(self::MAPPING_REQUEST, '<saml:NameID>scott</saml:NameID>'));
        $request = NameIdMappingRequest::fromXml($samples->element($full));

        self::assertSame('scott', $request->nameId?->value);
        self::assertNull($request->baseId);
        self::assertSame(NameIdFormat::Persistent, $request->nameIdPolicy->format);
        self::assertSame($full, $samples->serialize($request->toXml(new \DOMDocument())));
        self::assertSame($full, $samples->serialize((new NameIdMappingRequest(
            '_m',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new NameId('scott'),
            new NameIdPolicy(NameIdFormat::Persistent),
        ))->toXml(new \DOMDocument())));
    }

    public function testMappingRequestWithABaseIdentifierRoundTrips(): void
    {
        $samples = new Samples();
        $full = $samples->compact(\sprintf(
            self::MAPPING_REQUEST,
            '<saml:BaseID xmlns:ext="urn:example:ext" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:type="ext:CardId">42</saml:BaseID>',
        ));
        $request = NameIdMappingRequest::fromXml($samples->element($full));

        self::assertNull($request->nameId);
        self::assertSame('42', $request->baseId?->text());
        self::assertSame($full, $samples->serialize($request->toXml(new \DOMDocument())));
    }

    #[DataProvider('provideMappingRequestRejectsCases')]
    public function testMappingRequestRejects(string $children, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        NameIdMappingRequest::fromXml((new Samples())->element(\sprintf(
            '<samlp:NameIDMappingRequest %s>%s</samlp:NameIDMappingRequest>',
            self::HEADER,
            $children,
        )));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMappingRequestRejectsCases(): iterable
    {
        yield 'no identifier' => [
            '<samlp:NameIDPolicy/>',
            'Element <samlp:NameIDMappingRequest> must hold either a <saml:NameID> or a <saml:BaseID>.',
        ];

        yield 'two identifiers' => [
            '<saml:BaseID/><saml:NameID>a</saml:NameID><samlp:NameIDPolicy/>',
            'Element <samlp:NameIDMappingRequest> must hold either a <saml:NameID> or a <saml:BaseID>.',
        ];

        yield 'encrypted identifier' => [
            '<saml:EncryptedID/><samlp:NameIDPolicy/>',
            'Child <saml:EncryptedID> of <samlp:NameIDMappingRequest> must be decrypted first.',
        ];

        yield 'no policy' => [
            '<saml:NameID>a</saml:NameID>',
            'Element <samlp:NameIDMappingRequest> is missing the required <samlp:NameIDPolicy> child.',
        ];

        yield 'repeated base identifier' => [
            '<saml:BaseID/><saml:BaseID/><samlp:NameIDPolicy/>',
            'Element <samlp:NameIDMappingRequest> has more than one <saml:BaseID> child.',
        ];

        yield 'repeated name identifier' => [
            '<saml:NameID>a</saml:NameID><saml:NameID>b</saml:NameID><samlp:NameIDPolicy/>',
            'Element <samlp:NameIDMappingRequest> has more than one <saml:NameID> child.',
        ];

        yield 'repeated policy' => [
            '<saml:NameID>a</saml:NameID><samlp:NameIDPolicy/><samlp:NameIDPolicy/>',
            'Element <samlp:NameIDMappingRequest> has more than one <samlp:NameIDPolicy> child.',
        ];
    }

    public function testMappingRequestRejectsAnotherMessage(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <samlp:NameIDMappingRequest> element, got <samlp:LogoutRequest>.');

        NameIdMappingRequest::fromXml((new Samples())->element(\sprintf('<samlp:LogoutRequest %s/>', self::HEADER)));
    }

    public function testMappingResponseRoundTrips(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::MAPPING_RESPONSE);
        $response = NameIdMappingResponse::fromXml($samples->element($full));

        self::assertSame('_mapped', $response->nameId->value);
        self::assertSame('_request', $response->inResponseTo);
        self::assertSame($full, $samples->serialize($response->toXml(new \DOMDocument())));
        self::assertSame($full, $samples->serialize((new NameIdMappingResponse(
            '_m',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new Status(),
            new NameId('_mapped', NameIdFormat::Persistent),
            '_request',
        ))->toXml(new \DOMDocument())));
    }

    #[DataProvider('provideMappingResponseRejectsCases')]
    public function testMappingResponseRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        NameIdMappingResponse::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMappingResponseRejectsCases(): iterable
    {
        $status = '<samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>';

        yield 'another message' => [
            \sprintf('<samlp:LogoutResponse %s/>', self::HEADER),
            'Expected a <samlp:NameIDMappingResponse> element, got <samlp:LogoutResponse>.',
        ];

        yield 'no name identifier' => [
            \sprintf('<samlp:NameIDMappingResponse %s>%s</samlp:NameIDMappingResponse>', self::HEADER, $status),
            'Element <samlp:NameIDMappingResponse> is missing the required <saml:NameID> child.',
        ];

        yield 'repeated name identifier' => [
            \sprintf(
                '<samlp:NameIDMappingResponse %s>%s<saml:NameID>a</saml:NameID><saml:NameID>b</saml:NameID></samlp:NameIDMappingResponse>',
                self::HEADER,
                $status,
            ),
            'Element <samlp:NameIDMappingResponse> has more than one <saml:NameID> child.',
        ];

        yield 'encrypted identifier' => [
            \sprintf(
                '<samlp:NameIDMappingResponse %s>%s<saml:EncryptedID/></samlp:NameIDMappingResponse>',
                self::HEADER,
                $status,
            ),
            'Child <saml:EncryptedID> of <samlp:NameIDMappingResponse> must be decrypted first.',
        ];
    }
}
