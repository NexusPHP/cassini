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

use Nexus\Cassini\Protocol\AbstractMessage;
use Nexus\Cassini\Protocol\ArtifactResolve;
use Nexus\Cassini\Protocol\ArtifactResponse;
use Nexus\Cassini\Protocol\AssertionIdRequest;
use Nexus\Cassini\Protocol\AttributeQuery;
use Nexus\Cassini\Protocol\AuthnQuery;
use Nexus\Cassini\Protocol\AuthnRequest;
use Nexus\Cassini\Protocol\AuthzDecisionQuery;
use Nexus\Cassini\Protocol\LogoutRequest;
use Nexus\Cassini\Protocol\LogoutResponse;
use Nexus\Cassini\Protocol\ManageNameIdRequest;
use Nexus\Cassini\Protocol\ManageNameIdResponse;
use Nexus\Cassini\Protocol\NameIdMappingRequest;
use Nexus\Cassini\Protocol\NameIdMappingResponse;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\Element;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AbstractMessage::class)]
#[CoversClass(ArtifactResolve::class)]
#[CoversClass(ArtifactResponse::class)]
#[CoversClass(AssertionIdRequest::class)]
#[CoversClass(AttributeQuery::class)]
#[CoversClass(AuthnQuery::class)]
#[CoversClass(AuthnRequest::class)]
#[CoversClass(AuthzDecisionQuery::class)]
#[CoversClass(LogoutRequest::class)]
#[CoversClass(LogoutResponse::class)]
#[CoversClass(ManageNameIdRequest::class)]
#[CoversClass(ManageNameIdResponse::class)]
#[CoversClass(NameIdMappingRequest::class)]
#[CoversClass(NameIdMappingResponse::class)]
#[CoversClass(Response::class)]
final class ExtensionsTest extends TestCase
{
    private const string MESSAGE = <<<'XML'
        <samlp:%1$s
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_m"
          Version="2.0"
          IssueInstant="2026-09-15T12:00:00Z"
          Destination="https://example.com/endpoint"
          Consent="urn:oasis:names:tc:SAML:2.0:consent:prior"%2$s>
          <saml:Issuer>https://issuer.example.com</saml:Issuer>
          <samlp:Extensions>
            <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
            <ext:Hint xmlns:ext="urn:example:ext">cheap</ext:Hint>
          </samlp:Extensions>
          %3$s
        </samlp:%1$s>
        XML;
    private const string STATUS = <<<'XML'
        <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
        XML;
    private const string SUBJECT = '<saml:Subject><saml:NameID>scott</saml:NameID></saml:Subject>';

    /**
     * @param \Closure(Element): AbstractMessage $read
     */
    #[DataProvider('provideEveryMessageCarriesItsHeaderAndItsExtensionsCases')]
    public function testEveryMessageCarriesItsHeaderAndItsExtensions(
        \Closure $read,
        string $name,
        string $attributes,
        string $children,
    ): void {
        $samples = new Samples();
        $xml = $samples->compact(\sprintf(self::MESSAGE, $name, $attributes, $children));
        $message = $read($samples->element($xml));

        self::assertSame('_m', $message->id);
        self::assertSame('https://issuer.example.com', $message->issuer?->value);
        self::assertSame('https://example.com/endpoint', $message->destination);
        self::assertCount(2, $message->extensions);
        self::assertSame('cheap', $message->extensions[1]->text());
        self::assertSame($xml, $samples->serialize($message->toXml(new \DOMDocument())));
    }

    /**
     * @return iterable<string, array{\Closure(Element): AbstractMessage, string, string, string}>
     */
    public static function provideEveryMessageCarriesItsHeaderAndItsExtensionsCases(): iterable
    {
        $nameId = '<saml:NameID>scott</saml:NameID>';
        $action = '<saml:Action Namespace="urn:example:actions">export</saml:Action>';

        yield 'AuthnRequest' => [AuthnRequest::fromXml(...), 'AuthnRequest', '', ''];

        yield 'Response' => [Response::fromXml(...), 'Response', '', self::STATUS];

        yield 'LogoutRequest' => [LogoutRequest::fromXml(...), 'LogoutRequest', '', $nameId];

        yield 'LogoutResponse' => [LogoutResponse::fromXml(...), 'LogoutResponse', '', self::STATUS];

        yield 'AssertionIDRequest' => [
            AssertionIdRequest::fromXml(...),
            'AssertionIDRequest',
            '',
            '<saml:AssertionIDRef>_a</saml:AssertionIDRef>',
        ];

        yield 'AuthnQuery' => [AuthnQuery::fromXml(...), 'AuthnQuery', '', self::SUBJECT];

        yield 'AttributeQuery' => [AttributeQuery::fromXml(...), 'AttributeQuery', '', self::SUBJECT];

        yield 'AuthzDecisionQuery' => [
            AuthzDecisionQuery::fromXml(...),
            'AuthzDecisionQuery',
            ' Resource="urn:r"',
            \sprintf('%s%s', self::SUBJECT, $action),
        ];

        yield 'ArtifactResolve' => [
            ArtifactResolve::fromXml(...),
            'ArtifactResolve',
            '',
            '<samlp:Artifact>YQ==</samlp:Artifact>',
        ];

        yield 'ArtifactResponse' => [ArtifactResponse::fromXml(...), 'ArtifactResponse', '', self::STATUS];

        yield 'ManageNameIDRequest' => [
            ManageNameIdRequest::fromXml(...),
            'ManageNameIDRequest',
            '',
            \sprintf('%s<samlp:Terminate/>', $nameId),
        ];

        yield 'ManageNameIDResponse' => [ManageNameIdResponse::fromXml(...), 'ManageNameIDResponse', '', self::STATUS];

        yield 'NameIDMappingRequest' => [
            NameIdMappingRequest::fromXml(...),
            'NameIDMappingRequest',
            '',
            \sprintf('%s<samlp:NameIDPolicy/>', $nameId),
        ];

        yield 'NameIDMappingResponse' => [
            NameIdMappingResponse::fromXml(...),
            'NameIDMappingResponse',
            '',
            \sprintf('%s%s', self::STATUS, $nameId),
        ];
    }
}
