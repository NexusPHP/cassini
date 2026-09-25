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

use Nexus\Cassini\Binding\SoapEnvelope;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(SoapEnvelope::class)]
final class SoapEnvelopeTest extends TestCase
{
    private const string SOAP = 'xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"';
    private const string ENVELOPE = <<<'XML'
        <SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/">
          <SOAP-ENV:Header>
            <ext:Trace xmlns:ext="urn:example:ext" SOAP-ENV:mustUnderstand="1">t-1</ext:Trace>
            <ext:Hint xmlns:ext="urn:example:ext">h</ext:Hint>
          </SOAP-ENV:Header>
          <SOAP-ENV:Body>
            <samlp:AuthnRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" ID="_r" Version="2.0" IssueInstant="2026-09-25T08:00:00Z"/>
          </SOAP-ENV:Body>
        </SOAP-ENV:Envelope>
        XML;

    public function testAnEnvelopeIsReadAndWrittenAgain(): void
    {
        $envelope = SoapEnvelope::fromXml((new Samples())->element(self::ENVELOPE));

        self::assertSame('samlp:AuthnRequest', $envelope->body->node->nodeName);
        self::assertCount(2, $envelope->headers);
        self::assertSame('ext:Trace', $envelope->headers[0]->node->nodeName);
        self::assertSame('ext:Hint', $envelope->headers[1]->node->nodeName);
        self::assertSame(
            (new Samples())->compact(self::ENVELOPE),
            (new Samples())->serialize($envelope->toXml(new \DOMDocument())),
        );
    }

    public function testAnEnvelopeWithoutHeadersHasNoHeaderElement(): void
    {
        $body = (new Samples())->element('<samlp:LogoutRequest/>');

        $xml = (new Samples())->serialize((new SoapEnvelope($body))->toXml(new \DOMDocument()));

        self::assertSame(
            (new Samples())->compact(<<<'XML'
                <SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/">
                  <SOAP-ENV:Body>
                    <samlp:LogoutRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"/>
                  </SOAP-ENV:Body>
                </SOAP-ENV:Envelope>
                XML),
            $xml,
        );
        self::assertSame([], SoapEnvelope::fromXml((new Samples())->element($xml))->headers);
    }

    #[DataProvider('provideTheMandatoryHeadersAreTheOnesForThisNodeCases')]
    public function testTheMandatoryHeadersAreTheOnesForThisNode(string $attributes, bool $mandatory): void
    {
        $envelope = SoapEnvelope::fromXml((new Samples())->element(\sprintf(
            '<SOAP-ENV:Envelope %s><SOAP-ENV:Header><h xmlns="urn:x" %s/></SOAP-ENV:Header><SOAP-ENV:Body><b xmlns="urn:x"/></SOAP-ENV:Body></SOAP-ENV:Envelope>',
            self::SOAP,
            $attributes,
        )));

        self::assertCount($mandatory ? 1 : 0, $envelope->mandatoryHeaders());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideTheMandatoryHeadersAreTheOnesForThisNodeCases(): iterable
    {
        yield 'no attribute' => ['', false];

        yield 'mustUnderstand 1' => ['SOAP-ENV:mustUnderstand="1"', true];

        yield 'mustUnderstand true' => ['SOAP-ENV:mustUnderstand="true"', true];

        yield 'mustUnderstand 1 with white space' => ['SOAP-ENV:mustUnderstand=" 1&#10;"', true];

        yield 'mustUnderstand 0' => ['SOAP-ENV:mustUnderstand="0"', false];

        yield 'mustUnderstand TRUE' => ['SOAP-ENV:mustUnderstand="TRUE"', false];

        yield 'mustUnderstand without a namespace' => ['mustUnderstand="1"', false];

        yield 'the next actor' => ['SOAP-ENV:mustUnderstand="1" SOAP-ENV:actor="http://schemas.xmlsoap.org/soap/actor/next"', true];

        yield 'the next actor with white space' => ['SOAP-ENV:mustUnderstand="1" SOAP-ENV:actor=" http://schemas.xmlsoap.org/soap/actor/next "', true];

        yield 'an empty actor' => ['SOAP-ENV:mustUnderstand="1" SOAP-ENV:actor=""', true];

        yield 'another actor' => ['SOAP-ENV:mustUnderstand="1" SOAP-ENV:actor="urn:example:proxy"', false];
    }

    public function testTheMandatoryHeadersKeepTheirOrderInAList(): void
    {
        $envelope = SoapEnvelope::fromXml((new Samples())->element(\sprintf(
            '<SOAP-ENV:Envelope %s><SOAP-ENV:Header><a xmlns="urn:x" SOAP-ENV:mustUnderstand="1"/><b xmlns="urn:x"/><c xmlns="urn:x" SOAP-ENV:mustUnderstand="1"/></SOAP-ENV:Header><SOAP-ENV:Body><d xmlns="urn:x"/></SOAP-ENV:Body></SOAP-ENV:Envelope>',
            self::SOAP,
        )));

        self::assertSame(['a', 'c'], array_map(static fn($header): string => $header->node->nodeName, $envelope->mandatoryHeaders()));
    }

    #[DataProvider('provideAnEnvelopeOfAnotherShapeIsRefusedCases')]
    public function testAnEnvelopeOfAnotherShapeIsRefused(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        SoapEnvelope::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAnEnvelopeOfAnotherShapeIsRefusedCases(): iterable
    {
        $soap = self::SOAP;
        $order = 'Element <SOAP-ENV:Envelope> must start with its <SOAP-ENV:Header> and <SOAP-ENV:Body>.';
        $one = 'Element <SOAP-ENV:Body> must hold exactly one element.';

        yield 'another root' => [
            \sprintf('<SOAP-ENV:Body %s/>', $soap),
            'Expected a <SOAP-ENV:Envelope> element, got <SOAP-ENV:Body>.',
        ];

        yield 'a SOAP 1.2 envelope' => [
            '<env:Envelope xmlns:env="http://www.w3.org/2003/05/soap-envelope"><env:Body><a xmlns="urn:x"/></env:Body></env:Envelope>',
            'Expected a <SOAP-ENV:Envelope> element, got <env:Envelope>.',
        ];

        yield 'no body' => [
            \sprintf('<SOAP-ENV:Envelope %s/>', $soap),
            'Element <SOAP-ENV:Envelope> is missing the required <SOAP-ENV:Body> child.',
        ];

        yield 'two bodies' => [
            \sprintf('<SOAP-ENV:Envelope %s><SOAP-ENV:Body><a xmlns="urn:x"/></SOAP-ENV:Body><SOAP-ENV:Body><a xmlns="urn:x"/></SOAP-ENV:Body></SOAP-ENV:Envelope>', $soap),
            'Element <SOAP-ENV:Envelope> has more than one <SOAP-ENV:Body> child.',
        ];

        yield 'two headers' => [
            \sprintf('<SOAP-ENV:Envelope %s><SOAP-ENV:Header/><SOAP-ENV:Header/><SOAP-ENV:Body><a xmlns="urn:x"/></SOAP-ENV:Body></SOAP-ENV:Envelope>', $soap),
            'Element <SOAP-ENV:Envelope> has more than one <SOAP-ENV:Header> child.',
        ];

        yield 'a header after the body' => [
            \sprintf('<SOAP-ENV:Envelope %s><SOAP-ENV:Body><a xmlns="urn:x"/></SOAP-ENV:Body><SOAP-ENV:Header/></SOAP-ENV:Envelope>', $soap),
            $order,
        ];

        yield 'an element before the body' => [
            \sprintf('<SOAP-ENV:Envelope %s><x xmlns="urn:x"/><SOAP-ENV:Body><a xmlns="urn:x"/></SOAP-ENV:Body></SOAP-ENV:Envelope>', $soap),
            $order,
        ];

        yield 'an element between the header and the body' => [
            \sprintf('<SOAP-ENV:Envelope %s><SOAP-ENV:Header/><x xmlns="urn:x"/><SOAP-ENV:Body><a xmlns="urn:x"/></SOAP-ENV:Body></SOAP-ENV:Envelope>', $soap),
            $order,
        ];

        yield 'a body with text only' => [
            \sprintf('<SOAP-ENV:Envelope %s><SOAP-ENV:Body>text</SOAP-ENV:Body></SOAP-ENV:Envelope>', $soap),
            $one,
        ];

        yield 'two body elements' => [
            \sprintf('<SOAP-ENV:Envelope %s><SOAP-ENV:Body><a xmlns="urn:x"/><b xmlns="urn:x"/></SOAP-ENV:Body></SOAP-ENV:Envelope>', $soap),
            $one,
        ];

        yield 'text beside the body element' => [
            \sprintf('<SOAP-ENV:Envelope %s><SOAP-ENV:Body>junk<a xmlns="urn:x">t</a></SOAP-ENV:Body></SOAP-ENV:Envelope>', $soap),
            $one,
        ];
    }

    public function testAnElementAfterTheBodyIsIgnored(): void
    {
        $envelope = SoapEnvelope::fromXml((new Samples())->element(\sprintf(
            '<SOAP-ENV:Envelope %s><SOAP-ENV:Body> <a xmlns="urn:x">t</a> </SOAP-ENV:Body><x xmlns="urn:x"/></SOAP-ENV:Envelope>',
            self::SOAP,
        )));

        self::assertSame('a', $envelope->body->node->nodeName);
    }

    public function testWhiteSpaceInsideTheBodyElementIsKept(): void
    {
        $envelope = SoapEnvelope::fromXml((new Samples())->element(\sprintf(
            "<SOAP-ENV:Envelope %s><SOAP-ENV:Body>\n<a xmlns=\"urn:x\"> t </a>\n</SOAP-ENV:Body></SOAP-ENV:Envelope>",
            self::SOAP,
        )));

        self::assertSame(' t ', $envelope->body->node->textContent);
    }
}
