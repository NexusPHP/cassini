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

use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Binding\SoapFaultCode;
use Nexus\Cassini\Binding\SoapResponder;
use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\AttributeQuery;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\DocumentLoader;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * @internal
 */
#[CoversClass(SoapResponder::class)]
final class SoapResponderTest extends TestCase
{
    private const string ENDPOINT = 'https://idp.example.com/attribute';
    private const string SOAP = 'xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"';

    public function testTheRequestIsReadFromTheEnvelope(): void
    {
        $request = new ServerRequest('POST', self::ENDPOINT, [], $this->envelope(
            $this->queryXml(),
            '<ext:Trace xmlns:ext="urn:example:ext" SOAP-ENV:mustUnderstand="1" SOAP-ENV:actor="urn:example:proxy"/>',
        ));

        $inbound = $this->responder()->decode($request);

        self::assertSame(Binding::Soap, $inbound->binding);
        self::assertSame($this->queryXml(), (new Samples())->serialize($inbound->message->node));
        self::assertNull($inbound->relayState);
        self::assertNull($inbound->querySignature);
    }

    public function testAGetRequestIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('A SOAP message must arrive in a POST request.');

        $this->responder()->decode(new ServerRequest('GET', self::ENDPOINT, [], $this->envelope($this->queryXml())));
    }

    public function testAMandatoryHeaderIsRefused(): void
    {
        $request = new ServerRequest('POST', self::ENDPOINT, [], $this->envelope(
            $this->queryXml(),
            '<ext:Trace xmlns:ext="urn:example:ext" SOAP-ENV:mustUnderstand="1"/>',
        ));

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Mandatory SOAP header <ext:Trace> is not supported.');

        $this->responder()->decode($request);
    }

    #[DataProvider('provideABodyThatIsNotARequestIsRefusedCases')]
    public function testABodyThatIsNotARequestIsRefused(string $body, string $message): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage($message);

        $this->responder()->decode(new ServerRequest('POST', self::ENDPOINT, [], $this->envelope($body)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideABodyThatIsNotARequestIsRefusedCases(): iterable
    {
        yield 'a response' => [
            '<samlp:LogoutResponse xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"/>',
            'Element <samlp:LogoutResponse> is not a SAML request.',
        ];

        yield 'a fault' => [
            '<SOAP-ENV:Fault><faultcode>SOAP-ENV:Client</faultcode></SOAP-ENV:Fault>',
            'Element <SOAP-ENV:Fault> is not a SAML protocol message.',
        ];
    }

    public function testABodyThatIsNotAnEnvelopeIsRefused(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <SOAP-ENV:Envelope> element, got <samlp:AttributeQuery>.');

        $this->responder()->decode(new ServerRequest('POST', self::ENDPOINT, [], $this->queryXml()));
    }

    public function testABodyPastTheLimitIsRefused(): void
    {
        $factory = new Psr17Factory();
        $responder = new SoapResponder($factory, $factory, new DocumentLoader(64));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input exceeds the 64 byte limit.');

        $responder->decode(new ServerRequest('POST', self::ENDPOINT, [], $this->envelope($this->queryXml())));
    }

    public function testTheDefaultLimitFitsARealEnvelope(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input exceeds the 262144 byte limit.');

        $this->responder()->decode(new ServerRequest('POST', self::ENDPOINT, [], $this->paddedEnvelope(262145)));
    }

    public function testABodyOfTheDefaultLimitIsRead(): void
    {
        $inbound = $this->responder()->decode(new ServerRequest('POST', self::ENDPOINT, [], $this->paddedEnvelope(262144)));

        self::assertSame('samlp:AttributeQuery', $inbound->message->node->nodeName);
    }

    public function testTheResponseTravelsInAnEnvelope(): void
    {
        $response = $this->response();
        $trace = (new Samples())->element('<ext:Trace xmlns:ext="urn:example:ext">t</ext:Trace>');

        $http = $this->responder()->respond($response, $trace);

        self::assertSame(200, $http->getStatusCode());
        self::assertSame('text/xml; charset=UTF-8', $http->getHeaderLine('Content-Type'));
        self::assertSame('no-cache, no-store, must-revalidate, private', $http->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $http->getHeaderLine('Pragma'));
        self::assertFalse($http->hasHeader('ETag'));
        self::assertFalse($http->hasHeader('Last-Modified'));
        self::assertSame(
            \sprintf(
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n%s\n",
                (new Samples())->compact(\sprintf(<<<'XML'
                    <SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/">
                      <SOAP-ENV:Header>
                        <ext:Trace xmlns:ext="urn:example:ext">t</ext:Trace>
                      </SOAP-ENV:Header>
                      <SOAP-ENV:Body>%s</SOAP-ENV:Body>
                    </SOAP-ENV:Envelope>
                    XML, (new Samples())->serialize($response))),
            ),
            (string) $http->getBody(),
        );
    }

    public function testARequestIsNotAResponse(): void
    {
        $query = (new AttributeQuery('_q', new \DateTimeImmutable('2026-09-25T08:00:00Z'), new Subject(new NameId('scott'))))->toXml(new \DOMDocument());

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Element <samlp:AttributeQuery> is not a SAML response.');

        $this->responder()->respond($query);
    }

    public function testAMessageInsideAnotherElementIsNotSent(): void
    {
        $nested = (new Samples())->element('<samlp:Response/>')->node;

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Message <samlp:Response> must be the document element.');

        $this->responder()->respond($nested);
    }

    public function testAFaultTravelsWithAServerError(): void
    {
        $http = $this->responder()->fault(SoapFaultCode::Client, 'Bad & <wrong>');

        self::assertSame(500, $http->getStatusCode());
        self::assertSame('text/xml; charset=UTF-8', $http->getHeaderLine('Content-Type'));
        self::assertSame('no-cache, no-store, must-revalidate, private', $http->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $http->getHeaderLine('Pragma'));
        self::assertSame(
            \sprintf(
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n%s\n",
                (new Samples())->compact(<<<'XML'
                    <SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/">
                      <SOAP-ENV:Body>
                        <SOAP-ENV:Fault>
                          <faultcode>SOAP-ENV:Client</faultcode>
                          <faultstring>Bad &amp; &lt;wrong&gt;</faultstring>
                          <detail/>
                        </SOAP-ENV:Fault>
                      </SOAP-ENV:Body>
                    </SOAP-ENV:Envelope>
                    XML),
            ),
            (string) $http->getBody(),
        );
    }

    public function testAFaultAboutTheHeaderHasNoDetail(): void
    {
        $body = (string) $this->responder()->fault(SoapFaultCode::MustUnderstand, 'x')->getBody();

        self::assertStringContainsString('<faultcode>SOAP-ENV:MustUnderstand</faultcode>', $body);
        self::assertStringNotContainsString('<detail', $body);
    }

    #[DataProvider('provideAReasonThatXmlCannotCarryIsRefusedCases')]
    public function testAReasonThatXmlCannotCarryIsRefused(string $reason): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The reason of a fault must be UTF-8 text without control characters.');

        $this->responder()->fault(SoapFaultCode::Server, $reason);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAReasonThatXmlCannotCarryIsRefusedCases(): iterable
    {
        yield 'a control character' => ["a\x01b"];

        yield 'a null byte' => ["a\x00b"];

        yield 'a delete character' => ["a\x7Fb"];

        yield 'text that is not UTF-8' => ["a\xE9b"];
    }

    public function testAReasonWithLineBreaksIsAccepted(): void
    {
        $body = (string) $this->responder()->fault(SoapFaultCode::Server, "two\nlines\tand\r\ntabs é")->getBody();

        self::assertStringContainsString("<faultstring>two\nlines\tand&#13;\ntabs é</faultstring>", $body);
    }

    public function testTheBodyComesFromTheInjectedStreamFactory(): void
    {
        $factory = new Psr17Factory();
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects($this->once())
            ->method('createStream')
            ->with(self::stringContains('<SOAP-ENV:Fault>'))
            ->willReturn($factory->createStream('marked'))
        ;

        $http = (new SoapResponder($factory, $streams))->fault(SoapFaultCode::Server, 'x');

        self::assertSame('marked', (string) $http->getBody());
    }

    private function responder(): SoapResponder
    {
        $factory = new Psr17Factory();

        return new SoapResponder($factory, $factory);
    }

    private function response(): \DOMElement
    {
        $response = new Response('_r', new \DateTimeImmutable('2026-09-25T08:00:01Z'), new Status(), inResponseTo: '_q');

        return $response->toXml(new \DOMDocument());
    }

    private function queryXml(): string
    {
        $query = new AttributeQuery('_q', new \DateTimeImmutable('2026-09-25T08:00:00Z'), new Subject(new NameId('scott')));

        return (new Samples())->serialize($query->toXml(new \DOMDocument()));
    }

    private function envelope(string $body, string $headers = ''): string
    {
        $header = '' === $headers ? '' : \sprintf('<SOAP-ENV:Header>%s</SOAP-ENV:Header>', $headers);

        return \sprintf('<SOAP-ENV:Envelope %s>%s<SOAP-ENV:Body>%s</SOAP-ENV:Body></SOAP-ENV:Envelope>', self::SOAP, $header, $body);
    }

    private function paddedEnvelope(int $bytes): string
    {
        $template = $this->envelope('<samlp:AttributeQuery xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" Pad="%s"/>');

        return \sprintf($template, str_repeat('a', $bytes - \strlen(\sprintf($template, ''))));
    }
}
