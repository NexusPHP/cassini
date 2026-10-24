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
use Nexus\Cassini\Binding\AbstractRequester;
use Nexus\Cassini\Binding\SoapRequester;
use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\AttributeQuery;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\RecordingClient;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use Nexus\Cassini\Xml\Signature\Signer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response as HttpResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

/**
 * @internal
 */
#[CoversClass(AbstractRequester::class)]
#[CoversClass(SoapRequester::class)]
final class SoapRequesterTest extends TestCase
{
    private const string ENDPOINT = 'https://idp.example.com/attribute';
    private const string SOAP = 'xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"';

    public function testTheRequestTravelsInAnEnvelopeAndTheResponseComesBack(): void
    {
        $client = new RecordingClient(new HttpResponse(200, [], $this->envelope($this->responseXml())));
        $query = $this->query();
        $trace = (new Samples())->element('<ext:Trace xmlns:ext="urn:example:ext">t</ext:Trace>');

        $inbound = $this->requester($client)->send($query, self::ENDPOINT, $trace);

        $request = $client->request;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame(self::ENDPOINT, (string) $request->getUri());
        self::assertSame('text/xml; charset=UTF-8', $request->getHeaderLine('Content-Type'));
        self::assertSame('"http://www.oasis-open.org/committees/security"', $request->getHeaderLine('SOAPAction'));
        self::assertSame('no-cache, no-store', $request->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $request->getHeaderLine('Pragma'));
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
                    XML, (new Samples())->serialize($query))),
            ),
            (string) $request->getBody(),
        );

        self::assertSame(Binding::Soap, $inbound->binding);
        self::assertSame($this->responseXml(), (new Samples())->serialize($inbound->message->node));
        self::assertNull($inbound->relayState);
        self::assertNull($inbound->querySignature);
    }

    public function testTheBodyComesFromTheInjectedStreamFactory(): void
    {
        $factory = new Psr17Factory();
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects($this->once())
            ->method('createStream')
            ->with(self::stringContains('<samlp:AttributeQuery'))
            ->willReturn($factory->createStream('marked'))
        ;
        $client = new RecordingClient(new HttpResponse(200, [], $this->envelope($this->responseXml())));

        (new SoapRequester($client, $factory, $streams))->send($this->query(), self::ENDPOINT);

        self::assertSame('marked', (string) $client->request?->getBody());
    }

    public function testASignatureSurvivesTheEnvelope(): void
    {
        $keys = new Keys();
        $response = (new Response('_r', new \DateTimeImmutable('2026-09-25T08:00:01Z'), new Status()))->toXml(new \DOMDocument());
        (new Signer())->sign($response, $keys->rsaPrivateKey());
        $client = new RecordingClient(new HttpResponse(200, [], $this->envelope((new Samples())->serialize($response))));

        $inbound = $this->requester($client)->send($this->query(), self::ENDPOINT);

        $certificate = $keys->rsaCertificate();
        self::assertSame($certificate, (new SignatureVerifier())->verify($inbound->message->node, [$certificate])->signer);
    }

    public function testAnUppercaseSchemeIsAccepted(): void
    {
        $client = new RecordingClient(new HttpResponse(200, [], $this->envelope($this->responseXml())));

        $this->requester($client)->send($this->query(), 'HTTPS://idp.example.com/attribute');

        self::assertSame('idp.example.com', $client->request?->getUri()->getHost());
    }

    public function testAMandatoryHeaderForAnotherActorIsIgnored(): void
    {
        $client = new RecordingClient(new HttpResponse(200, [], $this->envelope(
            $this->responseXml(),
            '<ext:Trace xmlns:ext="urn:example:ext" SOAP-ENV:mustUnderstand="1" SOAP-ENV:actor="urn:example:proxy"/>',
        )));

        $inbound = $this->requester($client)->send($this->query(), self::ENDPOINT);

        self::assertSame('samlp:Response', $inbound->message->node->nodeName);
    }

    #[DataProvider('provideAFaultIsReportedCases')]
    public function testAFaultIsReported(int $status, string $fault, string $message): void
    {
        $client = new RecordingClient(new HttpResponse($status, [], $this->envelope($fault)));

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage($message);

        $this->requester($client)->send($this->query(), self::ENDPOINT);
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function provideAFaultIsReportedCases(): iterable
    {
        yield 'a client fault with 500' => [
            500,
            "<SOAP-ENV:Fault><faultcode>SOAP-ENV:Client</faultcode><faultstring>Bad &amp; wrong\nline</faultstring></SOAP-ENV:Fault>",
            'The SOAP responder returned the fault SOAP-ENV:Client: Bad & wrong line',
        ];

        yield 'a fault with 200' => [
            200,
            '<SOAP-ENV:Fault><faultcode>soap:Server</faultcode><faultstring>down</faultstring></SOAP-ENV:Fault>',
            'The SOAP responder returned the fault soap:Server: down',
        ];

        yield 'a fault without texts' => [
            500,
            '<SOAP-ENV:Fault><faultcode xmlns="urn:x">no</faultcode></SOAP-ENV:Fault>',
            'The SOAP responder returned the fault : ',
        ];

        yield 'a fault with markup in its text' => [
            500,
            '<SOAP-ENV:Fault><faultcode>c</faultcode><faultstring>x<b>y</b></faultstring></SOAP-ENV:Fault>',
            'The SOAP responder returned the fault c: xy',
        ];
    }

    public function testALongFaultTextIsCutToTwoHundredCharacters(): void
    {
        $client = new RecordingClient(new HttpResponse(500, [], $this->envelope(\sprintf(
            '<SOAP-ENV:Fault><faultcode>SOAP-ENV:Server</faultcode><faultstring>%s</faultstring></SOAP-ENV:Fault>',
            str_repeat('a', 199).str_repeat('é', 2),
        ))));

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('The SOAP responder returned the fault SOAP-ENV:Server: %sé', str_repeat('a', 199)));

        $this->requester($client)->send($this->query(), self::ENDPOINT);
    }

    #[DataProvider('provideAnotherStatusIsReportedBeforeTheBodyIsReadCases')]
    public function testAnotherStatusIsReportedBeforeTheBodyIsRead(int $status, string $body): void
    {
        $client = new RecordingClient(new HttpResponse($status, [], $body));

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('The SOAP responder answered with the status %d.', $status));

        $this->requester($client)->send($this->query(), self::ENDPOINT);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function provideAnotherStatusIsReportedBeforeTheBodyIsReadCases(): iterable
    {
        yield 'forbidden with a page' => [403, '<html><body>Forbidden</body></html>'];

        yield 'accepted with an envelope' => [202, '<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"><SOAP-ENV:Body><a xmlns="urn:x"/></SOAP-ENV:Body></SOAP-ENV:Envelope>'];

        yield 'a redirect' => [307, ''];
    }

    #[DataProvider('provideAServerErrorWithoutAFaultIsRefusedCases')]
    public function testAServerErrorWithoutAFaultIsRefused(string $body, ?string $cause): void
    {
        $client = new RecordingClient(new HttpResponse(500, [], $body));

        try {
            $this->requester($client)->send($this->query(), self::ENDPOINT);
            self::fail('Expected an exception.');
        } catch (BindingException $exception) {
            self::assertSame('The SOAP responder answered with the status 500 and no fault.', $exception->getMessage());
            self::assertSame($cause, $exception->getPrevious()?->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function provideAServerErrorWithoutAFaultIsRefusedCases(): iterable
    {
        yield 'an HTML page' => ['<html><body>Error</body></html>', 'Expected a <SOAP-ENV:Envelope> element, got <html>.'];

        yield 'an empty body' => ['', 'XML input is empty.'];

        yield 'a response' => [
            '<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"><SOAP-ENV:Body><samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"/></SOAP-ENV:Body></SOAP-ENV:Envelope>',
            null,
        ];
    }

    public function testAMandatoryHeaderIsRefused(): void
    {
        $client = new RecordingClient(new HttpResponse(200, [], $this->envelope(
            $this->responseXml(),
            '<ext:Trace xmlns:ext="urn:example:ext" SOAP-ENV:mustUnderstand="1"/>',
        )));

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Mandatory SOAP header <ext:Trace> is not supported.');

        $this->requester($client)->send($this->query(), self::ENDPOINT);
    }

    public function testARequestInTheAnswerIsRefused(): void
    {
        $client = new RecordingClient(new HttpResponse(200, [], $this->envelope((new Samples())->serialize($this->query()))));

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Element <samlp:AttributeQuery> is not a SAML response.');

        $this->requester($client)->send($this->query(), self::ENDPOINT);
    }

    public function testAnAnswerThatIsNotAnEnvelopeIsRefused(): void
    {
        $client = new RecordingClient(new HttpResponse(200, [], $this->responseXml()));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <SOAP-ENV:Envelope> element, got <samlp:Response>.');

        $this->requester($client)->send($this->query(), self::ENDPOINT);
    }

    public function testAnAnswerPastTheLimitIsRefused(): void
    {
        $factory = new Psr17Factory();
        $client = new RecordingClient(new HttpResponse(200, [], $this->envelope($this->responseXml())));
        $requester = new SoapRequester($client, $factory, $factory, new DocumentLoader(64));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input exceeds the 64 byte limit.');

        $requester->send($this->query(), self::ENDPOINT);
    }

    public function testTheDefaultLimitFitsARealEnvelope(): void
    {
        $client = new RecordingClient(new HttpResponse(200, [], $this->paddedEnvelope(262145)));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input exceeds the 262144 byte limit.');

        $this->requester($client)->send($this->query(), self::ENDPOINT);
    }

    public function testAnAnswerOfTheDefaultLimitIsRead(): void
    {
        $client = new RecordingClient(new HttpResponse(200, [], $this->paddedEnvelope(262144)));

        self::assertSame('samlp:Response', $this->requester($client)->send($this->query(), self::ENDPOINT)->message->node->nodeName);
    }

    public function testTheAnswerIsReadInPartsUpToTheLimit(): void
    {
        $factory = new Psr17Factory();
        $envelope = $this->envelope($this->responseXml());
        $reads = [];
        $requested = [];
        $stream = self::createStub(StreamInterface::class);
        $stream->method('read')->willReturnCallback(static function (int $length) use (&$reads, &$requested, $envelope): string {
            $requested[] = $length;
            $chunk = substr($envelope, array_sum($reads), min($length, 7));
            $reads[] = \strlen($chunk);

            return $chunk;
        });

        $inbound = (new SoapRequester(new RecordingClient(new HttpResponse(200, [], $stream)), $factory, $factory))->send($this->query(), self::ENDPOINT);

        self::assertSame('samlp:Response', $inbound->message->node->nodeName);
        self::assertSame(\strlen($envelope), array_sum($reads));
        self::assertSame(SoapRequester::DEFAULT_MAX_BYTES + 1, $requested[0]);
        self::assertSame(SoapRequester::DEFAULT_MAX_BYTES + 1 - 7, $requested[1]);
    }

    public function testAnAnswerBeyondTheLimitIsNotReadToItsEnd(): void
    {
        $factory = new Psr17Factory();
        $reads = 0;
        $stream = self::createStub(StreamInterface::class);
        $stream->method('read')->willReturnCallback(static function (int $length) use (&$reads): string {
            ++$reads;

            return str_repeat('A', min($length, 1024));
        });
        $requester = new SoapRequester(new RecordingClient(new HttpResponse(200, [], $stream)), $factory, $factory, new DocumentLoader(4096));

        try {
            $requester->send($this->query(), self::ENDPOINT);
            self::fail('Expected an exception.');
        } catch (XmlException $exception) {
            self::assertSame('XML input exceeds the 4096 byte limit.', $exception->getMessage());
            self::assertSame(5, $reads);
        }
    }

    public function testAResponseIsNotSent(): void
    {
        $response = (new Response('_r', new \DateTimeImmutable('2026-09-25T08:00:01Z'), new Status()))->toXml(new \DOMDocument());

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Element <samlp:Response> is not a SAML request.');

        $this->requester(new RecordingClient(new HttpResponse()))->send($response, self::ENDPOINT);
    }

    public function testAMessageInsideAnotherElementIsNotSent(): void
    {
        $nested = (new Samples())->element('<samlp:AuthnRequest/>')->node;

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Message <samlp:AuthnRequest> must be the document element.');

        $this->requester(new RecordingClient(new HttpResponse()))->send($nested, self::ENDPOINT);
    }

    #[DataProvider('provideAnEndpointThatIsNotAnHttpUrlIsRefusedCases')]
    public function testAnEndpointThatIsNotAnHttpUrlIsRefused(string $endpoint): void
    {
        $client = new RecordingClient(new HttpResponse());

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The endpoint must be an absolute http or https URL without a fragment.');

        try {
            $this->requester($client)->send($this->query(), $endpoint);
        } finally {
            self::assertNull($client->request);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAnEndpointThatIsNotAnHttpUrlIsRefusedCases(): iterable
    {
        yield 'no scheme' => ['idp.example.com:8080/attribute'];

        yield 'no host' => ['http:///attribute'];

        yield 'a path after the scheme' => ['https:attribute'];

        yield 'text that is not UTF-8' => ["https://idp.example.com/\xE9"];

        yield 'a file' => ['file:///etc/passwd'];

        yield 'a fragment' => ['https://idp.example.com/attribute#x'];

        yield 'a space' => ['https://idp.example.com/attri bute'];

        yield 'a backslash' => ['https://idp.example.com\@evil.example/'];

        yield 'empty' => [''];
    }

    private function requester(RecordingClient $client): SoapRequester
    {
        $factory = new Psr17Factory();

        return new SoapRequester($client, $factory, $factory);
    }

    private function query(): \DOMElement
    {
        $query = new AttributeQuery('_q', new \DateTimeImmutable('2026-09-25T08:00:00Z'), new Subject(new NameId('scott')));

        return $query->toXml(new \DOMDocument());
    }

    private function responseXml(): string
    {
        $response = new Response('_r', new \DateTimeImmutable('2026-09-25T08:00:01Z'), new Status(), inResponseTo: '_q');

        return (new Samples())->serialize($response->toXml(new \DOMDocument()));
    }

    private function envelope(string $body, string $headers = ''): string
    {
        $header = '' === $headers ? '' : \sprintf('<SOAP-ENV:Header>%s</SOAP-ENV:Header>', $headers);

        return \sprintf('<SOAP-ENV:Envelope %s>%s<SOAP-ENV:Body>%s</SOAP-ENV:Body></SOAP-ENV:Envelope>', self::SOAP, $header, $body);
    }

    private function paddedEnvelope(int $bytes): string
    {
        $template = $this->envelope('<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" Pad="%s"/>');

        return \sprintf($template, str_repeat('a', $bytes - \strlen(\sprintf($template, ''))));
    }
}
