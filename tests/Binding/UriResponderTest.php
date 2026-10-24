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
use Nexus\Cassini\Binding\UriResponder;
use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response as HttpResponse;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * @internal
 */
#[CoversClass(UriResponder::class)]
final class UriResponderTest extends TestCase
{
    private const string ASSERTION = <<<'XML'
        <saml:Assertion
            xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
            ID="abcde"
            Version="2.0"
            IssueInstant="2026-10-24T08:00:00Z">
            <saml:Issuer>https://idp.example.com</saml:Issuer>
        </saml:Assertion>
        XML;

    #[DataProvider('provideTheIdIsReadFromTheQueryCases')]
    public function testTheIdIsReadFromTheQuery(string $query): void
    {
        self::assertSame('abcde', $this->responder()->decode(new ServerRequest('GET', \sprintf('https://www.example.com/SamlService?%s', $query))));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTheIdIsReadFromTheQueryCases(): iterable
    {
        yield 'the example of the specification' => ['ID=abcde'];

        yield 'percent-encoded' => ['ID=%61bcde'];

        yield 'beside other parameters' => ['x=1&ID=abcde&y=2'];

        yield 'beside an empty pair' => ['&ID=abcde&'];
    }

    public function testAnotherMethodIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('A URI request must arrive in a GET request.');

        $this->responder()->decode(new ServerRequest('POST', 'https://www.example.com/SamlService?ID=abcde'));
    }

    #[DataProvider('provideARequestWithoutOneIdIsRefusedCases')]
    public function testARequestWithoutOneIdIsRefused(string $query): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The request must hold one ID parameter.');

        $this->responder()->decode(new ServerRequest('GET', \sprintf('https://www.example.com/SamlService?%s', $query)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideARequestWithoutOneIdIsRefusedCases(): iterable
    {
        yield 'no query' => [''];

        yield 'another name' => ['id=abcde'];

        yield 'a repeated ID' => ['ID=abcdf&ID=abcde'];

        yield 'an encoded name' => ['%49D=abcde'];

        yield 'a leading space' => ['+ID=abcde'];

        yield 'a NUL tail' => ['ID%00x=abcde'];

        yield 'an array suffix' => ['ID[]=abcde'];

        yield 'a spelling after the plain name' => ['ID=abcde&%49D=other'];

        yield 'a leading space before the plain name' => ['+ID=other&ID=abcde'];

        yield 'an array suffix before the plain name' => ['ID[]=other&ID=abcde'];

        yield 'a NUL tail before the plain name' => ['ID%00x=other&ID=abcde'];
    }

    #[DataProvider('provideAnIdThatIsNotAnNcNameIsRefusedCases')]
    public function testAnIdThatIsNotAnNcNameIsRefused(string $query): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The assertion ID must be an NCName.');

        $this->responder()->decode(new ServerRequest('GET', \sprintf('https://www.example.com/SamlService?%s', $query)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAnIdThatIsNotAnNcNameIsRefusedCases(): iterable
    {
        yield 'empty' => ['ID='];

        yield 'no value' => ['ID'];

        yield 'a wildcard' => ['ID=%2A'];

        yield 'a line break' => ['ID=a%0D%0Ab'];

        yield 'a NUL' => ['ID=a%00b'];

        yield 'a plus sign' => ['ID=a+b'];

        yield 'an equals sign' => ['ID=abcde=x'];
    }

    public function testTheAssertionIsReturnedAsInTheSpecification(): void
    {
        $response = $this->responder()->respond($this->assertion(), 'abcde');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/samlassertion+xml', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-cache, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $response->getHeaderLine('Pragma'));
        self::assertSame((new Samples())->compact(self::ASSERTION), (string) $response->getBody());
    }

    public function testTheResponseComesFromTheInjectedResponseFactory(): void
    {
        $factory = new Psr17Factory();
        $responseFactory = self::createStub(ResponseFactoryInterface::class);
        $responseFactory->method('createResponse')->willReturn(new HttpResponse(200, ['X-Marked' => 'yes']));

        $response = (new UriResponder($responseFactory, $factory))->respond($this->assertion(), 'abcde');

        self::assertSame('yes', $response->getHeaderLine('X-Marked'));
    }

    public function testTheBodyComesFromTheInjectedStreamFactory(): void
    {
        $factory = new Psr17Factory();
        $streamFactory = self::createStub(StreamFactoryInterface::class);
        $streamFactory->method('createStream')->willReturn($factory->createStream('marked'));

        $response = (new UriResponder($factory, $streamFactory))->respond($this->assertion(), 'abcde');

        self::assertSame('marked', (string) $response->getBody());
    }

    /**
     * @param non-empty-string $xml
     */
    #[DataProvider('provideAnElementThatIsNotAnAssertionIsNotReturnedCases')]
    public function testAnElementThatIsNotAnAssertionIsNotReturned(string $xml, string $name): void
    {
        $document = new \DOMDocument();
        $document->loadXML($xml);
        \assert($document->documentElement instanceof \DOMElement);

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('Element <%s> is not a SAML assertion.', $name));

        $this->responder()->respond($document->documentElement, 'abcde');
    }

    /**
     * @return iterable<string, array{non-empty-string, string}>
     */
    public static function provideAnElementThatIsNotAnAssertionIsNotReturnedCases(): iterable
    {
        yield 'a response' => ['<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" ID="abcde"/>', 'samlp:Response'];

        yield 'an assertion of another namespace' => ['<Assertion xmlns="urn:example" ID="abcde"/>', 'Assertion'];

        yield 'an issuer' => ['<saml:Issuer xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="abcde"/>', 'saml:Issuer'];
    }

    public function testAnAssertionInsideAnotherElementIsNotReturned(): void
    {
        $nested = (new Samples())->element('<saml:Assertion ID="abcde"/>')->node;

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('Assertion <saml:Assertion> must be the document element.');

        $this->responder()->respond($nested, 'abcde');
    }

    public function testAnAssertionWithAnotherIdIsNotReturned(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The assertion does not have the requested ID.');

        $this->responder()->respond($this->assertion(), 'abcdf');
    }

    public function testAnAssertionWithoutAnIdIsNotReturned(): void
    {
        $document = new \DOMDocument();
        $document->loadXML('<saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"/>');
        \assert($document->documentElement instanceof \DOMElement);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Assertion> lacks a valid "ID" identifier attribute.');

        $this->responder()->respond($document->documentElement, '');
    }

    private function responder(): UriResponder
    {
        $factory = new Psr17Factory();

        return new UriResponder($factory, $factory);
    }

    private function assertion(): \DOMElement
    {
        return (new Assertion('abcde', new \DateTimeImmutable('2026-10-24T08:00:00Z'), new NameId('https://idp.example.com')))->toXml(new \DOMDocument());
    }
}
