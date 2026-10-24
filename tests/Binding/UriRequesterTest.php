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

use Nexus\Cassini\Assertion\Assertion;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Binding\AbstractRequester;
use Nexus\Cassini\Binding\UriRequester;
use Nexus\Cassini\Binding\UriResponder;
use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Exception\XmlException;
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
use Psr\Http\Message\RequestFactoryInterface;

/**
 * @internal
 */
#[CoversClass(AbstractRequester::class)]
#[CoversClass(UriRequester::class)]
final class UriRequesterTest extends TestCase
{
    /**
     * SAML bindings §3.7.5.6, the endpoint of the worked example.
     */
    private const string ENDPOINT = 'https://www.example.com/SamlService';

    /**
     * SAML bindings §3.7.5.6, the ID of the worked example.
     */
    private const string ID = 'abcde';

    private const string ASSERTION = <<<'XML'
        <saml:Assertion
            xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
            ID="abcde"
            Version="2.0"
            IssueInstant="2026-10-24T08:00:00Z">
            <saml:Issuer>https://idp.example.com</saml:Issuer>
        </saml:Assertion>
        XML;

    public function testTheRequestOfTheSpecificationReturnsTheAssertion(): void
    {
        $client = $this->client(200, self::ASSERTION);

        $assertion = $this->requester($client)->resolve(self::ID, self::ENDPOINT);

        $request = $client->request;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://www.example.com/SamlService?ID=abcde', (string) $request->getUri());
        self::assertSame('no-cache, no-store', $request->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $request->getHeaderLine('Pragma'));
        self::assertSame('', (string) $request->getBody());
        self::assertNotNull($assertion);
        self::assertSame((new Samples())->compact(self::ASSERTION), (new Samples())->serialize($assertion->node));
    }

    public function testASignedAssertionFromTheResponderStillVerifies(): void
    {
        $keys = new Keys();
        $element = (new Assertion('_a1', new \DateTimeImmutable('2026-10-24T08:00:00Z'), new NameId('https://idp.example.com')))->toXml(new \DOMDocument());
        (new Signer())->sign($element, $keys->rsaPrivateKey());
        $factory = new Psr17Factory();
        $client = new RecordingClient((new UriResponder($factory, $factory))->respond($element, '_a1'));

        $assertion = $this->requester($client)->resolve('_a1', self::ENDPOINT);

        self::assertNotNull($assertion);
        self::assertSame($keys->rsaCertificate()->toPem(), (new SignatureVerifier())->verify($assertion->node, [$keys->rsaCertificate()])->signer->toPem());
    }

    public function testAnUnknownAssertionIsNull(): void
    {
        self::assertNull($this->requester($this->client(404, 'not found'))->resolve(self::ID, self::ENDPOINT));
    }

    public function testTheRequestComesFromTheInjectedRequestFactory(): void
    {
        $requestFactory = self::createStub(RequestFactoryInterface::class);
        $requestFactory->method('createRequest')->willReturn((new Psr17Factory())->createRequest('GET', 'https://marked.example.com/'));
        $client = $this->client(200, self::ASSERTION);

        (new UriRequester($client, $requestFactory))->resolve(self::ID, self::ENDPOINT);

        self::assertSame('marked.example.com', $client->request?->getUri()->getHost());
    }

    #[DataProvider('provideAnIdThatIsNotAnNcNameIsRefusedCases')]
    public function testAnIdThatIsNotAnNcNameIsRefused(string $assertionId): void
    {
        $client = $this->client(200, self::ASSERTION);

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The assertion ID must be an NCName.');

        try {
            $this->requester($client)->resolve($assertionId, self::ENDPOINT);
        } finally {
            self::assertNull($client->request);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAnIdThatIsNotAnNcNameIsRefusedCases(): iterable
    {
        yield 'empty' => [''];

        yield 'a wildcard' => ['*'];

        yield 'a leading digit' => ['1abc'];

        yield 'a space' => ['a b'];

        yield 'a line break at the end' => ["abcde\n"];
    }

    #[DataProvider('provideAnEndpointThatIsNotAPlainHttpUrlIsRefusedCases')]
    public function testAnEndpointThatIsNotAPlainHttpUrlIsRefused(string $endpoint, string $message): void
    {
        $client = $this->client(200, self::ASSERTION);

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage($message);

        try {
            $this->requester($client)->resolve(self::ID, $endpoint);
        } finally {
            self::assertNull($client->request);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAnEndpointThatIsNotAPlainHttpUrlIsRefusedCases(): iterable
    {
        yield 'a fragment' => ['https://www.example.com/SamlService#x', 'The endpoint must be an absolute http or https URL without a fragment.'];

        yield 'a query string' => ['https://www.example.com/SamlService?tenant=a', 'The endpoint of the URI binding must not have a query string.'];

        yield 'an empty query string' => ['https://www.example.com/SamlService?', 'The endpoint of the URI binding must not have a query string.'];
    }

    #[DataProvider('provideAStatusOtherThan200Or404IsRefusedCases')]
    public function testAStatusOtherThan200Or404IsRefused(int $status): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('The URI responder answered with the status %d.', $status));

        $this->requester($this->client($status, self::ASSERTION))->resolve(self::ID, self::ENDPOINT);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideAStatusOtherThan200Or404IsRefusedCases(): iterable
    {
        yield 'refused' => [403];

        yield 'a redirect' => [302];

        yield 'a server error' => [500];

        yield 'no content' => [204];

        yield 'gone' => [410];
    }

    #[DataProvider('provideAnElementThatIsNotAnAssertionIsRefusedCases')]
    public function testAnElementThatIsNotAnAssertionIsRefused(string $xml): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The answer is not a SAML assertion.');

        $this->requester($this->client(200, $xml))->resolve(self::ID, self::ENDPOINT);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAnElementThatIsNotAnAssertionIsRefusedCases(): iterable
    {
        yield 'a response' => ['<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" ID="abcde"/>'];

        yield 'an assertion of another namespace' => ['<Assertion xmlns="urn:example" ID="abcde"/>'];

        yield 'an assertion of another name' => ['<saml:EncryptedAssertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="abcde"/>'];

        yield 'a long name' => [\sprintf('<%s/>', str_repeat('a', 4096))];
    }

    #[DataProvider('provideAnAssertionWithAnotherIdIsRefusedCases')]
    public function testAnAssertionWithAnotherIdIsRefused(string $id): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The assertion does not have the requested ID.');

        $this->requester($this->client(200, str_replace('ID="abcde"', \sprintf('ID="%s"', $id), self::ASSERTION)))->resolve(self::ID, self::ENDPOINT);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAnAssertionWithAnotherIdIsRefusedCases(): iterable
    {
        yield 'another ID' => ['abcdf'];

        yield 'a longer ID' => ['abcde1'];
    }

    #[DataProvider('provideAnAssertionWithoutOneValidIdIsRefusedCases')]
    public function testAnAssertionWithoutOneValidIdIsRefused(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        $this->requester($this->client(200, $xml))->resolve(self::ID, self::ENDPOINT);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAnAssertionWithoutOneValidIdIsRefusedCases(): iterable
    {
        yield 'no ID' => [
            '<saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"/>',
            'Element <saml:Assertion> lacks a valid "ID" identifier attribute.',
        ];

        yield 'the ID twice in the document' => [
            '<saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="abcde"><saml:Issuer ID="abcde">x</saml:Issuer></saml:Assertion>',
            'Identifier "abcde" is not unique within the document.',
        ];
    }

    public function testAnAnswerThatIsNotXmlIsRefused(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input is malformed: Start tag expected, \'<\' not found');

        $this->requester($this->client(200, 'not found'))->resolve(self::ID, self::ENDPOINT);
    }

    public function testTheDefaultLimitIsTheLimitOfTheOtherRequesters(): void
    {
        $assertion = (new Samples())->compact(self::ASSERTION);
        $padding = str_repeat('a', 262145 - \strlen($assertion) - \strlen(' Pad=""'));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input exceeds the 262144 byte limit.');

        $this->requester($this->client(200, str_replace(' ID=', \sprintf(' Pad="%s" ID=', $padding), $assertion)))->resolve(self::ID, self::ENDPOINT);
    }

    public function testTheInjectedLoaderLimitsTheAnswer(): void
    {
        $requester = new UriRequester($this->client(200, self::ASSERTION), new Psr17Factory(), new DocumentLoader(64));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input exceeds the 64 byte limit.');

        $requester->resolve(self::ID, self::ENDPOINT);
    }

    private function client(int $status, string $body): RecordingClient
    {
        $body = self::ASSERTION === $body ? (new Samples())->compact($body) : $body;

        return new RecordingClient(new HttpResponse($status, [], $body));
    }

    private function requester(RecordingClient $client): UriRequester
    {
        return new UriRequester($client, new Psr17Factory());
    }
}
