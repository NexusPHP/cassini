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
use Nexus\Cassini\Binding\HttpRedirectBinding;
use Nexus\Cassini\Binding\InboundMessage;
use Nexus\Cassini\Binding\RedirectSignature;
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Exception\CredentialException;
use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\AuthnRequest;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Protocol\LogoutResponse;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\Signature\Signer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AbstractUserAgentBinding::class)]
#[CoversClass(HttpRedirectBinding::class)]
#[CoversClass(InboundMessage::class)]
final class HttpRedirectBindingTest extends TestCase
{
    private const string DESTINATION = 'https://idp.example.com/sso';

    /**
     * SAML bindings §3.4.8, the request of the worked example.
     */
    private const string SPEC_REQUEST = <<<'TEXT'
        fVFdS8MwFH0f7D%2BUvGdNsq62oSsIQyhMESc%2B%2BJYlmRbWpObeyvz3puv2IMjyFM7HPedyK1DdsZdb%2F%2BEHfLFfgwVMTt3RgTw
        zazIEJ72CFqRTnQWJWu7uH7dSLJjsg0ev%2FZFMlttiBWADtt6R%2BSyJr9msiRH7O70sCm31Mj%2Bo%2BC%2B1KA5GlEWeZaogSQMw2M
        YBKodrIhjLKONU8FdeSsZkVr6T5M0GiHMjvWCknqZXZ2OoPxF7kGnaGOuwxZ%2Fn4L9bY8NC%2By4du1XpRXnxPcXizSZ58KFTeHujEWk
        NPZylsh9bAMYYUjO2Uiy3jCpTCMo5M1StVjmN9SO150sl9lU6RV2Dp0vsLIy7NM7YU82r9B90PrvCf85W%2FwL8zSVQzAEAAA%3D%3D
        TEXT;

    public function testARequestTravelsInTheLocationOfARedirect(): void
    {
        $request = $this->authnRequest();

        $response = $this->binding()->encode($request, self::DESTINATION);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('no-cache, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $response->getHeaderLine('Pragma'));

        $location = $response->getHeaderLine('Location');
        self::assertMatchesRegularExpression('~\Ahttps://idp\.example\.com/sso\?SAMLRequest=[A-Za-z0-9%]+\z~', $location);

        $inbound = $this->binding()->decode(new ServerRequest('GET', $location));
        self::assertSame((new Samples())->serialize($request), (new Samples())->serialize($inbound->message->node));
        self::assertSame(Binding::HttpRedirect, $inbound->binding);
        self::assertNull($inbound->relayState);
        self::assertNull($inbound->querySignature);
    }

    public function testAnInboundMessageHasNoRelayStateOrQuerySignatureByDefault(): void
    {
        $inbound = new InboundMessage(Binding::HttpPost, (new Samples())->element('<samlp:Response/>'));

        self::assertSame(Binding::HttpPost, $inbound->binding);
        self::assertNull($inbound->relayState);
        self::assertNull($inbound->querySignature);
    }

    public function testAResponseTravelsInTheResponseParameter(): void
    {
        $document = new \DOMDocument();
        $logoutResponse = (new LogoutResponse(
            '_lr',
            new \DateTimeImmutable('2026-09-20T08:00:00Z'),
            new Status(),
        ))->toXml($document);

        $location = $this->binding()->encode($logoutResponse, 'https://sp.example.com/slo')->getHeaderLine('Location');

        self::assertStringStartsWith('https://sp.example.com/slo?SAMLResponse=', $location);
        self::assertSame(
            'samlp:LogoutResponse',
            $this->binding()->decode(new ServerRequest('GET', $location))->message->node->nodeName,
        );
    }

    /**
     * @param non-empty-string $expected
     */
    #[DataProvider('provideTheMessageJoinsTheDestinationCases')]
    public function testTheMessageJoinsTheDestination(string $destination, string $expected): void
    {
        $location = $this->binding()->encode($this->authnRequest(), $destination)->getHeaderLine('Location');

        self::assertStringStartsWith($expected, $location);
    }

    /**
     * @return iterable<string, array{string, non-empty-string}>
     */
    public static function provideTheMessageJoinsTheDestinationCases(): iterable
    {
        yield 'no query' => ['https://idp.example.com/sso', 'https://idp.example.com/sso?SAMLRequest='];

        yield 'a query' => ['https://idp.example.com/sso?tenant=a', 'https://idp.example.com/sso?tenant=a&SAMLRequest='];

        yield 'an empty query' => ['https://idp.example.com/sso?', 'https://idp.example.com/sso?SAMLRequest='];

        yield 'an open query' => ['https://idp.example.com/sso?tenant=a&', 'https://idp.example.com/sso?tenant=a&SAMLRequest='];

        yield 'an uppercase scheme' => ['HTTP://idp.example.com/sso', 'HTTP://idp.example.com/sso?SAMLRequest='];
    }

    #[DataProvider('provideADestinationThatIsNotAnHttpUrlIsRefusedCases')]
    public function testADestinationThatIsNotAnHttpUrlIsRefused(string $destination): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The destination must be an absolute http or https URL without a fragment.');

        $this->binding()->encode($this->authnRequest(), $destination);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideADestinationThatIsNotAnHttpUrlIsRefusedCases(): iterable
    {
        yield 'a fragment' => ['https://idp.example.com/sso#top'];

        yield 'a fragment after a query' => ['https://idp.example.com/sso?tenant=a#top'];

        yield 'a line break' => ["https://idp.example.com/sso\r\nSet-Cookie: a=b"];

        yield 'a space' => ['https://idp.example.com/s so'];

        yield 'a delete character' => ["https://idp.example.com/sso\x7F"];

        yield 'a backslash' => ['https://idp.example.com\@evil.example/sso'];

        yield 'text that is not UTF-8' => ["https://idp.example.com/\xE9/sso"];

        yield 'another scheme' => ['javascript:alert(1)'];

        yield 'no scheme' => ['//idp.example.com/sso'];

        yield 'no host' => ['https:/sso'];

        yield 'an unreadable URL' => ['https:///sso'];

        yield 'empty' => [''];
    }

    #[DataProvider('provideADestinationThatHoldsABindingParameterIsRefusedCases')]
    public function testADestinationThatHoldsABindingParameterIsRefused(string $name): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('The destination must not hold the %s parameter.', $name));

        $this->binding()->encode($this->authnRequest(), \sprintf('https://idp.example.com/sso?tenant=a&%s=x', $name));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideADestinationThatHoldsABindingParameterIsRefusedCases(): iterable
    {
        foreach (['SAMLRequest', 'SAMLResponse', 'RelayState', 'SigAlg', 'Signature', 'SAMLEncoding'] as $name) {
            yield $name => [$name];
        }
    }

    public function testADestinationThatHoldsABindingParameterIsRefusedBeforeSigning(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The destination must not hold the SAMLRequest parameter.');

        $this->binding((new Keys())->rsaPrivateKey())->encode($this->authnRequest(), 'https://idp.example.com/sso?SAMLRequest=x');
    }

    public function testTheRelayStateIsUrlEncoded(): void
    {
        $location = $this->binding()
            ->encode($this->authnRequest(), self::DESTINATION, 'a b+c/d&e')
            ->getHeaderLine('Location')
        ;

        self::assertStringEndsWith('&RelayState=a%20b%2Bc%2Fd%26e', $location);
        self::assertSame('a b+c/d&e', $this->binding()->decode(new ServerRequest('GET', $location))->relayState);
    }

    public function testAnEqualsSignInsideAValueBelongsToTheValue(): void
    {
        $inbound = $this->binding()->decode(new ServerRequest(
            'GET',
            \sprintf('https://idp.example.com/sso?%s&RelayState=a=b=c', $this->query()),
        ));

        self::assertSame('a=b=c', $inbound->relayState);
    }

    public function testAnEmptyRelayStateIsLeftOut(): void
    {
        $location = $this->binding()->encode($this->authnRequest(), self::DESTINATION, '')->getHeaderLine('Location');

        self::assertStringNotContainsString('RelayState', $location);
    }

    public function testASigningKeySignsTheQueryString(): void
    {
        $keys = new Keys();
        $binding = $this->binding($keys->rsaPrivateKey());

        $location = $binding->encode($this->authnRequest(self::DESTINATION), self::DESTINATION, 'token')
            ->getHeaderLine('Location')
        ;

        self::assertMatchesRegularExpression(
            '~&RelayState=token&SigAlg=http%3A%2F%2Fwww\.w3\.org%2F2001%2F04%2Fxmldsig-more%23rsa-sha256&Signature=[^&]+\z~',
            $location,
        );

        $signature = $binding->decode(new ServerRequest('GET', $location))->querySignature;
        self::assertInstanceOf(RedirectSignature::class, $signature);
        self::assertSame(SignatureAlgorithm::RsaSha256, $signature->algorithm);

        $beforeSignature = strstr($location, '&Signature=', true);
        self::assertIsString($beforeSignature);
        self::assertSame(substr($beforeSignature, \strlen(self::DESTINATION) + 1), $signature->signedQuery);

        $certificate = $keys->rsaCertificate();
        self::assertSame($certificate, $signature->verify([$certificate])->signer);
    }

    public function testTheConfiguredAlgorithmSignsTheQueryString(): void
    {
        $keys = new Keys();
        $binding = $this->binding($keys->ec256PrivateKey(), SignatureAlgorithm::EcdsaSha256);

        $location = $binding->encode($this->authnRequest(self::DESTINATION), self::DESTINATION)->getHeaderLine('Location');
        $signature = $binding->decode(new ServerRequest('GET', $location))->querySignature;

        self::assertInstanceOf(RedirectSignature::class, $signature);
        self::assertStringNotContainsString('RelayState', $signature->signedQuery);
        self::assertSame(SignatureAlgorithm::EcdsaSha256, $signature->verify([$keys->ec256Certificate()])->signatureAlgorithm);
    }

    public function testAnEllipticCurveKeyNeedsAnEcdsaAlgorithm(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage(
            'Algorithm "http://www.w3.org/2001/04/xmldsig-more#rsa-sha256" cannot be used with a Ec key.',
        );

        $this->binding((new Keys())->ec256PrivateKey())->encode($this->authnRequest(self::DESTINATION), self::DESTINATION);
    }

    public function testAnXmlSignatureStaysOutOfTheQueryString(): void
    {
        $keys = new Keys();
        $request = $this->authnRequest(self::DESTINATION);
        (new Signer())->sign($request, $keys->rsaPrivateKey());
        $signed = (new Samples())->serialize($request);

        $location = $this->binding($keys->rsaPrivateKey())->encode($request, self::DESTINATION)->getHeaderLine('Location');
        $inbound = $this->binding()->decode(new ServerRequest('GET', $location));

        self::assertSame($signed, (new Samples())->serialize($request));
        self::assertSame(
            (new Samples())->serialize($this->authnRequest(self::DESTINATION)),
            (new Samples())->serialize($inbound->message->node),
        );
    }

    public function testASignedMessageNeedsASigningKey(): void
    {
        $request = $this->authnRequest(self::DESTINATION);
        (new Signer())->sign($request, (new Keys())->rsaPrivateKey());

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Signed message <samlp:AuthnRequest> needs a signing key for its query string.');

        $this->binding()->encode($request, self::DESTINATION);
    }

    public function testASignedMessageNamesItsDestination(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(
            'Signed message <samlp:AuthnRequest> must have the Destination "https://idp.example.com/sso".',
        );

        $this->binding((new Keys())->rsaPrivateKey())->encode($this->authnRequest(), self::DESTINATION);
    }

    public function testAMessageInsideAnotherElementIsRefused(): void
    {
        $nested = (new Samples())->element('<samlp:AuthnRequest/>')->node;

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Message <samlp:AuthnRequest> must be the document element.');

        $this->binding()->encode($nested, self::DESTINATION);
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

    public function testTheRequestOfTheSpecificationDecodes(): void
    {
        $inbound = $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://ServiceProvider.com/SAML/SLO/Browser?SAMLRequest=%s&RelayState=0043bfc1bc45110dae17004005b13a2b',
            str_replace("\n", '', self::SPEC_REQUEST),
        )));

        self::assertSame('samlp:LogoutRequest', $inbound->message->node->nodeName);
        self::assertSame('d2b7c388cec36fa7c39c28fd298644a8', $inbound->message->node->getAttribute('ID'));
        self::assertSame('0043bfc1bc45110dae17004005b13a2b', $inbound->relayState);
        self::assertNull($inbound->querySignature);
    }

    public function testTheMisspelledAlgorithmOfTheSpecificationIsRefused(): void
    {
        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('The SigAlg parameter names a signature algorithm that is not supported.');

        $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://sp.example.com/slo?%s&SigAlg=http%%3A%%2F%%2Fwww.w3.org%%2F200%%2F09%%2Fxmldsig%%23rsa-sha1&Signature=NOTAREALSIGNATURE',
            $this->query(),
        )));
    }

    public function testTheSignedQueryKeepsTheReceivedEncodingInSigningOrder(): void
    {
        $keys = new Keys();
        $message = str_replace('%2B', '%2b', $this->query());
        $algorithm = 'http%3a%2f%2fwww.w3.org%2f2001%2f04%2fxmldsig-more%23rsa-sha256';
        $signedQuery = \sprintf('%s&RelayState=a+b&SigAlg=%s', $message, $algorithm);
        $value = $keys->rsaPrivateKey()->sign($signedQuery, SignatureAlgorithm::RsaSha256);

        $inbound = $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?SigAlg=%s&Signature=%s&utm=1&RelayState=a+b&%s',
            $algorithm,
            rawurlencode(base64_encode($value)),
            $message,
        )));

        self::assertSame('a b', $inbound->relayState);
        self::assertInstanceOf(RedirectSignature::class, $inbound->querySignature);
        self::assertSame($signedQuery, $inbound->querySignature->signedQuery);
        self::assertSame($value, $inbound->querySignature->value);
        self::assertSame(
            SignatureAlgorithm::RsaSha256,
            $inbound->querySignature->verify([$keys->rsaCertificate()])->signatureAlgorithm,
        );
    }

    #[DataProvider('provideAnEmptyRelayStateIsAbsentButStaysInTheSignedQueryCases')]
    public function testAnEmptyRelayStateIsAbsentButStaysInTheSignedQuery(string $relayState): void
    {
        $inbound = $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?%s&%s&SigAlg=%s&Signature=c2ln',
            $this->query(),
            $relayState,
            rawurlencode(SignatureAlgorithm::RsaSha256->value),
        )));

        self::assertNull($inbound->relayState);
        self::assertInstanceOf(RedirectSignature::class, $inbound->querySignature);
        self::assertSame('sig', $inbound->querySignature->value);
        self::assertStringContainsString('&RelayState=&SigAlg=', $inbound->querySignature->signedQuery);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAnEmptyRelayStateIsAbsentButStaysInTheSignedQueryCases(): iterable
    {
        yield 'no equals sign' => ['RelayState'];

        yield 'no value' => ['RelayState='];
    }

    public function testTheQueryStringOfTheServerIsReadBeforeTheUri(): void
    {
        $keys = new Keys();
        $signedQuery = \sprintf('%s&RelayState={a|b}&SigAlg=%s', $this->query(), rawurlencode(SignatureAlgorithm::RsaSha256->value));
        $value = rawurlencode(base64_encode($keys->rsaPrivateKey()->sign($signedQuery, SignatureAlgorithm::RsaSha256)));
        $query = \sprintf('%s&Signature=%s', $signedQuery, $value);

        $inbound = $this->binding()->decode(new ServerRequest(
            'GET',
            \sprintf('https://idp.example.com/sso?%s', $query),
            serverParams: ['QUERY_STRING' => $query],
        ));

        self::assertSame('{a|b}', $inbound->relayState);
        self::assertInstanceOf(RedirectSignature::class, $inbound->querySignature);
        self::assertSame($signedQuery, $inbound->querySignature->signedQuery);
        self::assertSame(SignatureAlgorithm::RsaSha256, $inbound->querySignature->verify([$keys->rsaCertificate()])->signatureAlgorithm);
    }

    #[DataProvider('provideTheUriIsReadWithoutAQueryStringOfTheServerCases')]
    public function testTheUriIsReadWithoutAQueryStringOfTheServer(mixed $queryString): void
    {
        $inbound = $this->binding()->decode(new ServerRequest(
            'GET',
            \sprintf('https://idp.example.com/sso?%s', $this->query()),
            serverParams: ['QUERY_STRING' => $queryString],
        ));

        self::assertSame('samlp:AuthnRequest', $inbound->message->node->nodeName);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideTheUriIsReadWithoutAQueryStringOfTheServerCases(): iterable
    {
        yield 'empty' => [''];

        yield 'not a string' => [['SAMLRequest' => 'a']];
    }

    public function testAPlusSignInsideTheMessageIsBase64(): void
    {
        $query = $this->query('_request-1');
        self::assertStringContainsString('%2B', $query);

        $inbound = $this->binding()->decode(new ServerRequest(
            'GET',
            \sprintf('https://idp.example.com/sso?%s', str_replace('%2B', '+', $query)),
        ));

        self::assertSame('samlp:AuthnRequest', $inbound->message->node->nodeName);
    }

    public function testTheDeflateEncodingMayBeNamed(): void
    {
        $inbound = $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?%s&SAMLEncoding=%s',
            $this->query(),
            rawurlencode(HttpRedirectBinding::DEFLATE_ENCODING),
        )));

        self::assertSame('samlp:AuthnRequest', $inbound->message->node->nodeName);
    }

    public function testAnotherEncodingIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The SAMLEncoding parameter names an encoding that is not supported.');

        $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?%s&SAMLEncoding=urn%%3Aexample%%3Aencoding',
            $this->query(),
        )));
    }

    public function testAPostRequestIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('An HTTP-Redirect message must arrive in a GET request.');

        $this->binding()->decode(new ServerRequest('POST', \sprintf('https://idp.example.com/sso?%s', $this->query())));
    }

    #[DataProvider('provideAQueryWithoutOneMessageIsRefusedCases')]
    public function testAQueryWithoutOneMessageIsRefused(string $query): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The query string must hold one SAMLRequest or one SAMLResponse parameter.');

        $this->binding()->decode(new ServerRequest('GET', \sprintf('https://idp.example.com/sso?%s', $query)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAQueryWithoutOneMessageIsRefusedCases(): iterable
    {
        yield 'no query' => [''];

        yield 'no message' => ['RelayState=token'];

        yield 'both messages' => ['SAMLRequest=fVE%3D&SAMLResponse=fVE%3D'];
    }

    #[DataProvider('provideARepeatedParameterIsRefusedCases')]
    public function testARepeatedParameterIsRefused(string $name, string $query): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('Parameter %s is repeated.', $name));

        $this->binding()->decode(new ServerRequest('GET', \sprintf('https://idp.example.com/sso?%s', $query)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideARepeatedParameterIsRefusedCases(): iterable
    {
        foreach (['SAMLRequest', 'SAMLResponse', 'RelayState', 'SigAlg', 'Signature', 'SAMLEncoding'] as $name) {
            yield $name => [$name, \sprintf('%1$s=a&other=b&%1$s=c', $name)];
        }
    }

    #[DataProvider('provideAnAmbiguousParameterNameIsRefusedCases')]
    public function testAnAmbiguousParameterNameIsRefused(string $name, string $spelling): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('Parameter %s has an ambiguous spelling.', $name));

        $this->binding()->decode(new ServerRequest(
            'GET',
            \sprintf('https://idp.example.com/sso?%s&%s=x', $this->query(), $spelling),
            serverParams: ['QUERY_STRING' => \sprintf('%s&%s=x', $this->query(), $spelling)],
        ));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAnAmbiguousParameterNameIsRefusedCases(): iterable
    {
        yield 'an encoded name' => ['SAMLRequest', 'SAML%52equest'];

        yield 'an array suffix' => ['SAMLRequest', 'SAMLRequest[]'];

        yield 'an array key' => ['Signature', 'Signature[0][x]'];

        yield 'a leading space' => ['RelayState', '%20RelayState'];

        yield 'a leading plus sign' => ['SigAlg', '+SigAlg'];

        yield 'a NUL tail' => ['RelayState', 'RelayState%00x'];
    }

    public function testAParameterOutsideTheBindingMayRepeat(): void
    {
        $inbound = $this->binding()->decode(new ServerRequest(
            'GET',
            \sprintf('https://idp.example.com/sso?tag=a&tag=b&%s', $this->query()),
        ));

        self::assertSame('samlp:AuthnRequest', $inbound->message->node->nodeName);
    }

    public function testAMessageThatIsNotBase64IsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Query parameter SAMLRequest is not valid base64.');

        $this->binding()->decode(new ServerRequest('GET', 'https://idp.example.com/sso?SAMLRequest=%2A%2A'));
    }

    public function testAMessageThatIsNotDeflatedIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(
            'Query parameter SAMLResponse does not inflate to a message of at most 262144 bytes.',
        );

        $this->binding()->decode(new ServerRequest('GET', 'https://idp.example.com/sso?SAMLResponse=AAAA'));
    }

    #[DataProvider('provideAMessageThatInflatesPastTheLimitIsRefusedCases')]
    public function testAMessageThatInflatesPastTheLimitIsRefused(int $bytes): void
    {
        $binding = new HttpRedirectBinding(new Psr17Factory(), loader: new DocumentLoader(4096));

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Query parameter SAMLRequest does not inflate to a message of at most 4096 bytes.');

        $binding->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?SAMLRequest=%s',
            rawurlencode(base64_encode((string) gzdeflate($this->paddedRequest($bytes)))),
        )));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideAMessageThatInflatesPastTheLimitIsRefusedCases(): iterable
    {
        yield 'one byte past' => [4097];

        yield 'inside the slack of zlib' => [4150];

        yield 'far past' => [12000];
    }

    public function testAMessageAtTheLimitIsRead(): void
    {
        $binding = new HttpRedirectBinding(new Psr17Factory(), loader: new DocumentLoader(4096));

        $inbound = $binding->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?SAMLRequest=%s',
            rawurlencode(base64_encode((string) gzdeflate($this->paddedRequest(4096)))),
        )));

        self::assertSame('samlp:AuthnRequest', $inbound->message->node->nodeName);
    }

    public function testTheDefaultLimitFitsAMessageInAUrl(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Query parameter SAMLRequest does not inflate to a message of at most 262144 bytes.');

        $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?SAMLRequest=%s',
            rawurlencode(base64_encode((string) gzdeflate($this->paddedRequest(262145)))),
        )));
    }

    public function testTheInjectedLoaderParsesTheMessage(): void
    {
        $binding = new HttpRedirectBinding(new Psr17Factory(), loader: new DocumentLoader(8 * 1024 * 1024));

        $inbound = $binding->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?SAMLRequest=%s',
            rawurlencode(base64_encode((string) gzdeflate($this->paddedRequest(DocumentLoader::DEFAULT_MAX_BYTES + 1)))),
        )));

        self::assertSame('samlp:AuthnRequest', $inbound->message->node->nodeName);
    }

    public function testAMessageThatKeptItsXmlSignatureIsRefused(): void
    {
        $request = $this->authnRequest(self::DESTINATION);
        (new Signer())->sign($request, (new Keys())->rsaPrivateKey());

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Child <ds:Signature> of <samlp:AuthnRequest> must not arrive over HTTP-Redirect.');

        $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?SAMLRequest=%s',
            rawurlencode(base64_encode((string) gzdeflate((new Samples())->serialize($request)))),
        )));
    }

    public function testAMessageThatIsNotXmlIsRefused(): void
    {
        $this->expectException(XmlException::class);

        $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?SAMLRequest=%s',
            rawurlencode(base64_encode((string) gzdeflate('not xml'))),
        )));
    }

    public function testARequestInTheResponseParameterIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Element <samlp:AuthnRequest> must not arrive in the SAMLResponse parameter.');

        $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?%s',
            str_replace('SAMLRequest=', 'SAMLResponse=', $this->query()),
        )));
    }

    public function testAResponseInTheRequestParameterIsRefused(): void
    {
        $model = new LogoutResponse('_lr', new \DateTimeImmutable('2026-09-20T08:00:00Z'), new Status());
        $location = $this->binding()->encode($model->toXml(new \DOMDocument()), self::DESTINATION)->getHeaderLine('Location');

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Element <samlp:LogoutResponse> must not arrive in the SAMLRequest parameter.');

        $this->binding()->decode(new ServerRequest('GET', str_replace('SAMLResponse=', 'SAMLRequest=', $location)));
    }

    public function testAnElementThatIsNotAMessageDoesNotDecode(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Element <samlp:Status> is not a SAML protocol message.');

        $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?SAMLRequest=%s',
            rawurlencode(base64_encode((string) gzdeflate(
                '<samlp:Status xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"/>',
            ))),
        )));
    }

    #[DataProvider('provideHalfASignatureIsRefusedCases')]
    public function testHalfASignatureIsRefused(string $parameter): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The Signature and SigAlg query parameters must arrive together.');

        $this->binding()->decode(new ServerRequest(
            'GET',
            \sprintf('https://idp.example.com/sso?%s&%s', $this->query(), $parameter),
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideHalfASignatureIsRefusedCases(): iterable
    {
        yield 'signature only' => ['Signature=c2ln'];

        yield 'algorithm only' => ['SigAlg=http%3A%2F%2Fwww.w3.org%2F2001%2F04%2Fxmldsig-more%23rsa-sha256'];
    }

    #[DataProvider('provideASignatureThatIsNotBase64IsRefusedCases')]
    public function testASignatureThatIsNotBase64IsRefused(string $value): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Query parameter Signature is not valid base64.');

        $this->binding()->decode(new ServerRequest('GET', \sprintf(
            'https://idp.example.com/sso?%s&SigAlg=%s&Signature=%s',
            $this->query(),
            rawurlencode(SignatureAlgorithm::RsaSha256->value),
            $value,
        )));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideASignatureThatIsNotBase64IsRefusedCases(): iterable
    {
        yield 'outside the alphabet' => ['%2A%2A'];

        yield 'empty' => [''];
    }

    private function binding(
        ?PrivateKey $signingKey = null,
        SignatureAlgorithm $algorithm = SignatureAlgorithm::RsaSha256,
    ): HttpRedirectBinding {
        return new HttpRedirectBinding(new Psr17Factory(), $signingKey, $algorithm);
    }

    private function authnRequest(?string $destination = null, string $id = '_request'): \DOMElement
    {
        $request = new AuthnRequest($id, new \DateTimeImmutable('2026-09-20T08:00:00Z'), destination: $destination);

        return $request->toXml(new \DOMDocument());
    }

    private function paddedRequest(int $bytes): string
    {
        $template = '<samlp:AuthnRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" Pad="%s"/>';

        return \sprintf($template, str_repeat('a', $bytes - \strlen(\sprintf($template, ''))));
    }

    private function query(string $id = '_request'): string
    {
        $location = $this->binding()->encode($this->authnRequest(id: $id), self::DESTINATION)->getHeaderLine('Location');

        return substr($location, \strlen(self::DESTINATION) + 1);
    }
}
