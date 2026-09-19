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

use Nexus\Cassini\Binding\AbstractUserAgentBinding;
use Nexus\Cassini\Binding\HttpPostBinding;
use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\AuthnRequest;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Protocol\LogoutResponse;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use Nexus\Cassini\Xml\Signature\Signer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * @internal
 */
#[CoversClass(AbstractUserAgentBinding::class)]
#[CoversClass(HttpPostBinding::class)]
final class HttpPostBindingTest extends TestCase
{
    private const string DESTINATION = 'https://sp.example.com/acs';

    /**
     * SAML bindings §3.5.8, the request of the worked example.
     */
    private const string SPEC_REQUEST = <<<'TEXT'
        PHNhbWxwOkxvZ291dFJlcXVlc3QgeG1sbnM6c2FtbHA9InVybjpvYXNpczpuYW1l
        czp0YzpTQU1MOjIuMDpwcm90b2NvbCIgeG1sbnM9InVybjpvYXNpczpuYW1lczp0
        YzpTQU1MOjIuMDphc3NlcnRpb24iDQogICAgSUQ9ImQyYjdjMzg4Y2VjMzZmYTdj
        MzljMjhmZDI5ODY0NGE4IiBJc3N1ZUluc3RhbnQ9IjIwMDQtMDEtMjFUMTk6MDA6
        NDlaIiBWZXJzaW9uPSIyLjAiPg0KICAgIDxJc3N1ZXI+aHR0cHM6Ly9JZGVudGl0
        eVByb3ZpZGVyLmNvbS9TQU1MPC9Jc3N1ZXI+DQogICAgPE5hbWVJRCBGb3JtYXQ9
        InVybjpvYXNpczpuYW1lczp0YzpTQU1MOjIuMDpuYW1laWQtZm9ybWF0OnBlcnNp
        c3RlbnQiPjAwNWEwNmUwLWFkODItMTEwZC1hNTU2LTAwNDAwNWIxM2EyYjwvTmFt
        ZUlEPg0KICAgIDxzYW1scDpTZXNzaW9uSW5kZXg+MTwvc2FtbHA6U2Vzc2lvbklu
        ZGV4Pg0KPC9zYW1scDpMb2dvdXRSZXF1ZXN0Pg==
        TEXT;

    /**
     * SAML bindings §3.5.8, the response of the worked example.
     */
    private const string SPEC_RESPONSE = <<<'TEXT'
        PHNhbWxwOkxvZ291dFJlc3BvbnNlIHhtbG5zOnNhbWxwPSJ1cm46b2FzaXM6bmFt
        ZXM6dGM6U0FNTDoyLjA6cHJvdG9jb2wiIHhtbG5zPSJ1cm46b2FzaXM6bmFtZXM6
        dGM6U0FNTDoyLjA6YXNzZXJ0aW9uIg0KICAgIElEPSJiMDczMGQyMWI2MjgxMTBk
        OGI3ZTAwNDAwNWIxM2EyYiIgSW5SZXNwb25zZVRvPSJkMmI3YzM4OGNlYzM2ZmE3
        YzM5YzI4ZmQyOTg2NDRhOCINCiAgICBJc3N1ZUluc3RhbnQ9IjIwMDQtMDEtMjFU
        MTk6MDA6NDlaIiBWZXJzaW9uPSIyLjAiPg0KICAgIDxJc3N1ZXI+aHR0cHM6Ly9T
        ZXJ2aWNlUHJvdmlkZXIuY29tL1NBTUw8L0lzc3Vlcj4NCiAgICA8c2FtbHA6U3Rh
        dHVzPg0KICAgICAgICA8c2FtbHA6U3RhdHVzQ29kZSBWYWx1ZT0idXJuOm9hc2lz
        Om5hbWVzOnRjOlNBTUw6Mi4wOnN0YXR1czpTdWNjZXNzIi8+DQogICAgPC9zYW1s
        cDpTdGF0dXM+DQo8L3NhbWxwOkxvZ291dFJlc3BvbnNlPg==
        TEXT;

    public function testARequestTravelsInAFormThatSubmitsItself(): void
    {
        $request = $this->authnRequest();

        $response = $this->binding()->encode($request, 'https://idp.example.com/sso?a="1"&b=<2>', 'a"b<c>&\'d');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-cache, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $response->getHeaderLine('Pragma'));
        self::assertSame(
            'default-src \'none\'; script-src \'sha256-8lDeP0UDwCO6/RhblgeH/ctdBzjVpJxrXizsnIk3cEQ=\'',
            $response->getHeaderLine('Content-Security-Policy'),
        );
        self::assertSame(
            \sprintf(
                <<<'HTML'
                    <!DOCTYPE html>
                    <html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en">
                    <head>
                    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>
                    <title>Continue</title>
                    </head>
                    <body>
                    <form method="post" action="https://idp.example.com/sso?a=&quot;1&quot;&amp;b=&lt;2&gt;">
                    <div>
                    <input type="hidden" name="SAMLRequest" value="%s"/>
                    <input type="hidden" name="RelayState" value="a&quot;b&lt;c&gt;&amp;&#039;d"/>
                    </div>
                    <p>If this page stays open, select Continue.</p>
                    <p><input type="submit" value="Continue"/></p>
                    </form>
                    <script type="text/javascript">document.forms[0].submit();</script>
                    </body>
                    </html>
                    HTML,
                base64_encode((new Samples())->serialize($request)),
            ),
            (string) $response->getBody(),
        );
    }

    public function testThePublishedHashIsTheHashOfTheScriptOfThePage(): void
    {
        $page = (string) $this->binding()->encode($this->authnRequest(), self::DESTINATION)->getBody();

        self::assertSame(1, preg_match('~<script type="text/javascript">(?<script>.*)</script>~s', $page, $matches));
        self::assertSame(
            \sprintf('sha256-%s', base64_encode(hash('sha256', $matches['script'], true))),
            HttpPostBinding::SCRIPT_HASH,
        );
    }

    public function testThePageIsWellFormedXml(): void
    {
        $page = (string) $this->binding()->encode($this->authnRequest(), self::DESTINATION, 'a"b<c>&\'d é')->getBody();
        self::assertNotSame('', $page);

        self::assertTrue((new \DOMDocument())->loadXML($page));
    }

    public function testTheBodyComesFromTheInjectedStreamFactory(): void
    {
        $factory = new Psr17Factory();
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects($this->once())
            ->method('createStream')
            ->with(self::stringStartsWith('<!DOCTYPE html>'))
            ->willReturn($factory->createStream('marked'))
        ;

        $response = (new HttpPostBinding($factory, $streams))->encode($this->authnRequest(), self::DESTINATION);

        self::assertSame('marked', (string) $response->getBody());
    }

    #[DataProvider('provideARelayStateThatAFormCannotReturnIsRefusedCases')]
    public function testARelayStateThatAFormCannotReturnIsRefused(string $relayState): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The relay state must be UTF-8 text without control characters.');

        $this->binding()->encode($this->authnRequest(), self::DESTINATION, $relayState);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideARelayStateThatAFormCannotReturnIsRefusedCases(): iterable
    {
        yield 'text that is not UTF-8' => ["a\xE9b"];

        yield 'a null byte' => ["a\x00b"];

        yield 'a tab' => ["a\tb"];

        yield 'a line break at the end' => ["ab\n"];

        yield 'the last control character' => ["a\x1Fb"];

        yield 'a delete character' => ["a\x7Fb"];
    }

    public function testAResponseTravelsInTheResponseControl(): void
    {
        $model = new LogoutResponse('_lr', new \DateTimeImmutable('2026-09-20T08:00:00Z'), new Status());

        $page = (string) $this->binding()->encode($model->toXml(new \DOMDocument()), self::DESTINATION)->getBody();

        self::assertStringContainsString('<input type="hidden" name="SAMLResponse" value="', $page);
        self::assertStringNotContainsString('name="SAMLRequest"', $page);
    }

    #[DataProvider('provideNoRelayStateLeavesTheControlOutCases')]
    public function testNoRelayStateLeavesTheControlOut(?string $relayState): void
    {
        $page = (string) $this->binding()->encode($this->authnRequest(), self::DESTINATION, $relayState)->getBody();

        self::assertStringNotContainsString('RelayState', $page);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function provideNoRelayStateLeavesTheControlOutCases(): iterable
    {
        yield 'null' => [null];

        yield 'empty' => [''];
    }

    public function testASignedMessageKeepsItsSignature(): void
    {
        $keys = new Keys();
        $request = $this->authnRequest(self::DESTINATION);
        (new Signer())->sign($request, $keys->rsaPrivateKey());

        $response = $this->binding()->encode($request, self::DESTINATION, 'token');
        $inbound = $this->binding()->decode($this->submit((string) $response->getBody()));

        self::assertSame(Binding::HttpPost, $inbound->binding);
        self::assertSame('token', $inbound->relayState);
        self::assertNull($inbound->querySignature);
        self::assertSame((new Samples())->serialize($request), (new Samples())->serialize($inbound->message->node));

        $certificate = $keys->rsaCertificate();
        self::assertSame($certificate, (new SignatureVerifier())->verify($inbound->message->node, [$certificate])->signer);
    }

    public function testASignedMessageNamesItsDestination(): void
    {
        $request = $this->authnRequest('https://sp.example.com/other');
        (new Signer())->sign($request, (new Keys())->rsaPrivateKey());

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(
            'Signed message <samlp:AuthnRequest> must have the Destination "https://sp.example.com/acs".',
        );

        $this->binding()->encode($request, self::DESTINATION);
    }

    public function testAMessageWithoutASignatureNeedsNoDestinationAttribute(): void
    {
        $page = (string) $this->binding()->encode($this->authnRequest(), self::DESTINATION)->getBody();

        self::assertStringContainsString('action="https://sp.example.com/acs"', $page);
    }

    public function testASignedAssertionInsideAMessageWithoutASignatureNeedsNoDestinationAttribute(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        $response->removeAttribute('Destination');
        (new Signer())->sign((new Samples())->assertionElement($document), (new Keys())->rsaPrivateKey());

        $page = (string) $this->binding()->encode($response, self::DESTINATION)->getBody();

        self::assertStringContainsString('name="SAMLResponse"', $page);
    }

    public function testAMessageWithoutADocumentIsRefused(): void
    {
        $detached = new \DOMElement('samlp:AuthnRequest', '', 'urn:oasis:names:tc:SAML:2.0:protocol');

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Message <samlp:AuthnRequest> must be the document element.');

        $this->binding()->encode($detached, self::DESTINATION);
    }

    public function testAnElementThatIsNotAMessageIsRefused(): void
    {
        $document = (new DocumentLoader())->load('<saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"/>');
        \assert($document->documentElement instanceof \DOMElement);

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Element <saml:Assertion> is not a SAML protocol message.');

        $this->binding()->encode($document->documentElement, self::DESTINATION);
    }

    public function testADestinationThatIsNotAnHttpUrlIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The destination must be an absolute http or https URL without a fragment.');

        $this->binding()->encode($this->authnRequest(), 'javascript:alert(1)');
    }

    public function testTheResponseOfTheSpecificationDecodes(): void
    {
        $request = (new ServerRequest('POST', self::DESTINATION))->withParsedBody(['SAMLResponse' => self::SPEC_RESPONSE]);

        $inbound = $this->binding()->decode($request);

        self::assertSame('samlp:LogoutResponse', $inbound->message->node->nodeName);
        self::assertSame('b0730d21b628110d8b7e004005b13a2b', $inbound->message->node->getAttribute('ID'));
        self::assertNull($inbound->relayState);
    }

    public function testTheRequestOfTheSpecificationDecodes(): void
    {
        $request = (new ServerRequest('POST', self::DESTINATION))->withParsedBody([
            'RelayState' => '0043bfc1bc45110dae17004005b13a2b',
            'SAMLRequest' => self::SPEC_REQUEST,
        ]);

        $inbound = $this->binding()->decode($request);

        self::assertSame(Binding::HttpPost, $inbound->binding);
        self::assertSame('samlp:LogoutRequest', $inbound->message->node->nodeName);
        self::assertSame('d2b7c388cec36fa7c39c28fd298644a8', $inbound->message->node->getAttribute('ID'));
        self::assertSame('0043bfc1bc45110dae17004005b13a2b', $inbound->relayState);
        self::assertNull($inbound->querySignature);
    }

    #[DataProvider('provideTheBodyIsReadWithoutAParsedBodyCases')]
    public function testTheBodyIsReadWithoutAParsedBody(mixed $parsedBody): void
    {
        $request = new ServerRequest(
            'POST',
            self::DESTINATION,
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            \sprintf('SAMLRequest=%s&RelayState=a+b', rawurlencode($this->encoded())),
        );
        \assert(null === $parsedBody || [] === $parsedBody || \is_object($parsedBody));

        $inbound = $this->binding()->decode($request->withParsedBody($parsedBody));

        self::assertSame('samlp:AuthnRequest', $inbound->message->node->nodeName);
        self::assertSame('a b', $inbound->relayState);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideTheBodyIsReadWithoutAParsedBodyCases(): iterable
    {
        yield 'null' => [null];

        yield 'an object' => [new \stdClass()];

        yield 'an empty array' => [[]];
    }

    public function testAFormWithMoreControlsThanPhpParsesIsRead(): void
    {
        $body = \sprintf('%sSAMLRequest=%s', str_repeat('a=1&', 1001), rawurlencode($this->encoded()));

        $inbound = $this->binding()->decode(new ServerRequest('POST', self::DESTINATION, [], $body));

        self::assertSame('samlp:AuthnRequest', $inbound->message->node->nodeName);
    }

    #[DataProvider('provideAControlOfTheBodyThatPhpReadsAsAnotherIsRefusedCases')]
    public function testAControlOfTheBodyThatPhpReadsAsAnotherIsRefused(string $controls, string $message): void
    {
        $body = \sprintf('SAMLRequest=%s&%s', rawurlencode($this->encoded()), $controls);

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage($message);

        $this->binding()->decode(new ServerRequest('POST', self::DESTINATION, [], $body));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAControlOfTheBodyThatPhpReadsAsAnotherIsRefusedCases(): iterable
    {
        yield 'a repeated message' => ['SAMLRequest=PGEvPg%3D%3D', 'Parameter SAMLRequest is repeated.'];

        yield 'a repeated relay state' => ['RelayState=a&RelayState=b', 'Parameter RelayState is repeated.'];

        yield 'a leading space' => ['%20SAMLResponse=PGEvPg%3D%3D', 'Parameter SAMLResponse has an ambiguous spelling.'];

        yield 'an array suffix' => ['RelayState[]=a', 'Parameter RelayState has an ambiguous spelling.'];
    }

    /**
     * @param array<string, string> $controls
     */
    #[DataProvider('provideNoRelayStateIsNullCases')]
    public function testNoRelayStateIsNull(array $controls): void
    {
        $request = (new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            ['SAMLRequest' => $this->encoded()] + $controls,
        );

        self::assertNull($this->binding()->decode($request)->relayState);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideNoRelayStateIsNullCases(): iterable
    {
        yield 'absent' => [[]];

        yield 'empty' => [['RelayState' => '']];
    }

    public function testAGetRequestIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('An HTTP-POST message must arrive in a POST request.');

        $this->binding()->decode((new ServerRequest('GET', self::DESTINATION))->withParsedBody(['SAMLRequest' => $this->encoded()]));
    }

    /**
     * @param array<string, string> $controls
     */
    #[DataProvider('provideAFormWithoutOneMessageIsRefusedCases')]
    public function testAFormWithoutOneMessageIsRefused(array $controls): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The form must hold one SAMLRequest or one SAMLResponse control.');

        $this->binding()->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody($controls));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideAFormWithoutOneMessageIsRefusedCases(): iterable
    {
        yield 'no control' => [[]];

        yield 'no message' => [['RelayState' => 'token']];

        yield 'an empty message' => [['SAMLResponse' => '']];

        yield 'both messages' => [['SAMLRequest' => 'PGEvPg==', 'SAMLResponse' => 'PGEvPg==']];
    }

    #[DataProvider('provideAControlWithSeveralValuesIsRefusedCases')]
    public function testAControlWithSeveralValuesIsRefused(string $name): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('Form control %s must hold one value.', $name));

        $this->binding()->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            [$name => ['a', 'b']] + ['SAMLRequest' => $this->encoded()],
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAControlWithSeveralValuesIsRefusedCases(): iterable
    {
        yield 'SAMLRequest' => ['SAMLRequest'];

        yield 'SAMLResponse' => ['SAMLResponse'];

        yield 'RelayState' => ['RelayState'];
    }

    #[DataProvider('provideAMessageThatIsNotBase64IsRefusedCases')]
    public function testAMessageThatIsNotBase64IsRefused(string $value): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Form control SAMLResponse is not valid base64.');

        $this->binding()->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(['SAMLResponse' => $value]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAMessageThatIsNotBase64IsRefusedCases(): iterable
    {
        yield 'outside the alphabet' => ['**'];

        yield 'white space only' => [" \n"];
    }

    public function testAMessageThatIsNotXmlIsRefused(): void
    {
        $this->expectException(XmlException::class);

        $this->binding()->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            ['SAMLRequest' => base64_encode('not xml')],
        ));
    }

    public function testARequestInTheResponseControlIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Element <samlp:AuthnRequest> must not arrive in the SAMLResponse parameter.');

        $this->binding()->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            ['SAMLResponse' => $this->encoded()],
        ));
    }

    public function testAnElementThatIsNotAMessageDoesNotDecode(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Element <samlp:Status> is not a SAML protocol message.');

        $this->binding()->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            ['SAMLResponse' => base64_encode('<samlp:Status xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"/>')],
        ));
    }

    public function testTheDefaultLimitFitsARealMessage(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input exceeds the 262144 byte limit.');

        $this->binding()->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            ['SAMLRequest' => base64_encode($this->paddedRequest(262145))],
        ));
    }

    public function testAControlLongerThanTwiceTheLimitIsNotDecoded(): void
    {
        $factory = new Psr17Factory();
        $binding = new HttpPostBinding($factory, $factory, new DocumentLoader(64));

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Form control SAMLResponse does not hold a message of at most 64 bytes.');

        $binding->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            ['SAMLResponse' => str_repeat('A', 129)],
        ));
    }

    public function testAControlOfTwiceTheLimitIsDecoded(): void
    {
        $factory = new Psr17Factory();
        $binding = new HttpPostBinding($factory, $factory, new DocumentLoader(64));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input exceeds the 64 byte limit.');

        $binding->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            ['SAMLResponse' => str_repeat('A', 128)],
        ));
    }

    public function testTheInjectedLoaderParsesTheMessage(): void
    {
        $factory = new Psr17Factory();
        $binding = new HttpPostBinding($factory, $factory, new DocumentLoader(8 * 1024 * 1024));

        $inbound = $binding->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            ['SAMLRequest' => base64_encode($this->paddedRequest(DocumentLoader::DEFAULT_MAX_BYTES + 1))],
        ));

        self::assertSame('samlp:AuthnRequest', $inbound->message->node->nodeName);
    }

    private function binding(): HttpPostBinding
    {
        $factory = new Psr17Factory();

        return new HttpPostBinding($factory, $factory);
    }

    private function authnRequest(?string $destination = null): \DOMElement
    {
        $request = new AuthnRequest('_request', new \DateTimeImmutable('2026-09-20T08:00:00Z'), destination: $destination);

        return $request->toXml(new \DOMDocument());
    }

    private function encoded(): string
    {
        return base64_encode((new Samples())->serialize($this->authnRequest()));
    }

    private function paddedRequest(int $bytes): string
    {
        $template = '<samlp:AuthnRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" Pad="%s"/>';

        return \sprintf($template, str_repeat('a', $bytes - \strlen(\sprintf($template, ''))));
    }

    /**
     * Builds the request that a user agent sends when it submits the form of the page.
     */
    private function submit(string $page): ServerRequest
    {
        \assert('' !== $page);
        $document = new \DOMDocument();
        $document->loadXML($page);
        $controls = [];

        foreach ($document->getElementsByTagName('input') as $input) {
            if ($input->getAttribute('type') === 'hidden') {
                $controls[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }

        $form = $document->getElementsByTagName('form')->item(0);
        \assert($form instanceof \DOMElement);

        return (new ServerRequest('POST', $form->getAttribute('action')))->withParsedBody($controls);
    }
}
