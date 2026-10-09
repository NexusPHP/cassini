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
use Nexus\Cassini\Binding\Artifact;
use Nexus\Cassini\Binding\HttpArtifactBinding;
use Nexus\Cassini\Binding\InboundArtifact;
use Nexus\Cassini\Exception\BindingException;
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
#[CoversClass(HttpArtifactBinding::class)]
#[CoversClass(InboundArtifact::class)]
final class HttpArtifactBindingTest extends TestCase
{
    private const string DESTINATION = 'https://ServiceProvider.com/SAML/SLO/Browser';

    /**
     * SAML bindings §3.6.8, the request artifact of the worked example.
     */
    private const string SPEC_ARTIFACT = 'AAQAADWNEw5VT47wcO4zX/iEzMmFQvGknDfws2ZtqSGdkNSbsW1cmVR0bzU=';

    /**
     * SAML bindings §3.6.8, the response artifact of the worked example.
     */
    private const string SPEC_RESPONSE_ARTIFACT = 'AAQAAFGIZXv5+QaBaE5qYurHWJO1nAgLAsqfnyiDHIggbFU0mlSGFTyQiPc=';

    private const string SPEC_RELAY_STATE = '0043bfc1bc45110dae17004005b13a2b';

    public function testTheArtifactTravelsInTheLocationOfARedirectAsInTheSpecification(): void
    {
        $response = $this->binding()->encode($this->artifact(), self::DESTINATION, self::SPEC_RELAY_STATE);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('no-cache, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $response->getHeaderLine('Pragma'));
        self::assertSame(
            'https://ServiceProvider.com/SAML/SLO/Browser?SAMLart=AAQAADWNEw5VT47wcO4zX%2FiEzMmFQvGknDfws2ZtqSGdkNSbsW1cmVR0bzU%3D&RelayState=0043bfc1bc45110dae17004005b13a2b',
            $response->getHeaderLine('Location'),
        );
    }

    public function testTheLocationOfTheSpecificationDecodes(): void
    {
        $location = 'https://IdentityProvider.com/SAML/SLO/Response?SAMLart=AAQAAFGIZXv5%2BQaBaE5qYurHWJO1nAgLAsqfnyiDHIggbFU0mlSGFTyQiPc%3D&RelayState=0043bfc1bc45110dae17004005b13a2b';

        $inbound = $this->binding()->decode(new ServerRequest('GET', $location));

        self::assertSame(self::SPEC_RESPONSE_ARTIFACT, $inbound->artifact->toBase64());
        self::assertTrue($inbound->artifact->isIssuedBy('https://ServiceProvider.com/SAML'));
        self::assertSame(self::SPEC_RELAY_STATE, $inbound->relayState);
    }

    public function testAPlusSignIsBase64InTheArtifactAndASpaceInTheRelayState(): void
    {
        $query = \sprintf('SAMLart=%s&RelayState=a+b', self::SPEC_RESPONSE_ARTIFACT);

        $inbound = $this->binding()->decode(new ServerRequest(
            'GET',
            \sprintf('%s?%s', self::DESTINATION, $query),
            serverParams: ['QUERY_STRING' => $query],
        ));

        self::assertSame(self::SPEC_RESPONSE_ARTIFACT, $inbound->artifact->toBase64());
        self::assertSame('a b', $inbound->relayState);
    }

    #[DataProvider('provideADestinationThatHoldsABindingParameterIsRefusedCases')]
    public function testADestinationThatHoldsABindingParameterIsRefused(string $name): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('The destination must not hold the %s parameter.', $name));

        $this->binding()->encode($this->artifact(), \sprintf('https://sp.example.com/acs?tenant=a&%s=x', $name));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideADestinationThatHoldsABindingParameterIsRefusedCases(): iterable
    {
        yield 'SAMLart' => ['SAMLart'];

        yield 'RelayState' => ['RelayState'];
    }

    public function testADestinationThatIsNotAnHttpUrlIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The destination must be an absolute http or https URL without a fragment.');

        $this->binding()->encode($this->artifact(), 'https://sp.example.com/acs#top');
    }

    public function testADestinationThatIsNotAnHttpUrlIsRefusedForAForm(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The destination must be an absolute http or https URL without a fragment.');

        $this->binding()->encodeForm($this->artifact(), '/acs');
    }

    public function testTheRelayStateIsUrlEncodedAndDecodedAgain(): void
    {
        $location = $this->binding()->encode($this->artifact(), self::DESTINATION, 'a b+c/d&e')->getHeaderLine('Location');

        self::assertStringEndsWith('&RelayState=a%20b%2Bc%2Fd%26e', $location);
        self::assertSame('a b+c/d&e', $this->binding()->decode(new ServerRequest('GET', $location))->relayState);
    }

    public function testNoRelayStateLeavesTheParameterOut(): void
    {
        $location = $this->binding()->encode($this->artifact(), self::DESTINATION, '')->getHeaderLine('Location');
        $page = (string) $this->binding()->encodeForm($this->artifact(), self::DESTINATION, '')->getBody();

        self::assertStringNotContainsString('RelayState', $location);
        self::assertStringNotContainsString('RelayState', $page);
        self::assertSame($location, $this->binding()->encode($this->artifact(), self::DESTINATION)->getHeaderLine('Location'));
        self::assertNull($this->binding()->decode(new ServerRequest('GET', $location))->relayState);
    }

    public function testTheArtifactTravelsInAFormThatSubmitsItself(): void
    {
        $response = $this->binding()->encodeForm($this->artifact(), 'https://sp.example.com/acs?a="1"&b=<2>', 'a"b<c>&\'d');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-cache, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $response->getHeaderLine('Pragma'));
        self::assertSame(
            \sprintf('default-src \'none\'; script-src \'%s\'', HttpArtifactBinding::SCRIPT_HASH),
            $response->getHeaderLine('Content-Security-Policy'),
        );
        self::assertSame(
            <<<'HTML'
                <!DOCTYPE html>
                <html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en">
                <head>
                <meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>
                <title>Continue</title>
                </head>
                <body>
                <form method="post" action="https://sp.example.com/acs?a=&quot;1&quot;&amp;b=&lt;2&gt;">
                <div>
                <input type="hidden" name="SAMLart" value="AAQAADWNEw5VT47wcO4zX/iEzMmFQvGknDfws2ZtqSGdkNSbsW1cmVR0bzU="/>
                <input type="hidden" name="RelayState" value="a&quot;b&lt;c&gt;&amp;&#039;d"/>
                </div>
                <p>If this page stays open, select Continue.</p>
                <p><input type="submit" value="Continue"/></p>
                </form>
                <script type="text/javascript">document.forms[0].submit();</script>
                </body>
                </html>
                HTML,
            (string) $response->getBody(),
        );
    }

    public function testTheBodyOfTheFormComesFromTheInjectedStreamFactory(): void
    {
        $factory = new Psr17Factory();
        $streamFactory = self::createStub(StreamFactoryInterface::class);
        $streamFactory->method('createStream')->willReturn($factory->createStream('marked'));

        $response = (new HttpArtifactBinding($factory, $streamFactory))->encodeForm($this->artifact(), self::DESTINATION);

        self::assertSame('marked', (string) $response->getBody());
    }

    #[DataProvider('provideARelayStateThatAFormCannotReturnIsRefusedCases')]
    public function testARelayStateThatAFormCannotReturnIsRefused(string $relayState): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The relay state must be UTF-8 text without control characters.');

        $this->binding()->encodeForm($this->artifact(), self::DESTINATION, $relayState);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideARelayStateThatAFormCannotReturnIsRefusedCases(): iterable
    {
        yield 'a line break' => ["a\nb"];

        yield 'a non-character' => ["a\u{FFFF}b"];
    }

    public function testARelayStateWithALineBreakTravelsInAQueryString(): void
    {
        $location = $this->binding()->encode($this->artifact(), self::DESTINATION, "a\nb")->getHeaderLine('Location');

        self::assertStringEndsWith('&RelayState=a%0Ab', $location);
    }

    /**
     * @param ?array<string, string> $parsedBody
     */
    #[DataProvider('provideTheFormIsReadFromTheParsedBodyOrTheBodyCases')]
    public function testTheFormIsReadFromTheParsedBodyOrTheBody(?array $parsedBody): void
    {
        $request = new ServerRequest(
            'POST',
            self::DESTINATION,
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            \sprintf('other=1&SAMLart=%s&RelayState=a+b%%26c', urlencode(self::SPEC_RESPONSE_ARTIFACT)),
        );

        $inbound = $this->binding()->decode($request->withParsedBody($parsedBody));

        self::assertSame(self::SPEC_RESPONSE_ARTIFACT, $inbound->artifact->toBase64());
        self::assertSame('a b&c', $inbound->relayState);
    }

    /**
     * @return iterable<string, array{?array<string, string>}>
     */
    public static function provideTheFormIsReadFromTheParsedBodyOrTheBodyCases(): iterable
    {
        yield 'no parsed body' => [null];

        yield 'an empty parsed body' => [[]];

        yield 'a parsed body' => [['SAMLart' => self::SPEC_RESPONSE_ARTIFACT, 'RelayState' => 'a b&c']];
    }

    #[DataProvider('provideARepeatedParameterIsRefusedCases')]
    public function testARepeatedParameterIsRefused(string $query, string $message): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage($message);

        $this->binding()->decode(new ServerRequest('GET', \sprintf('%s?%s', self::DESTINATION, $query)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideARepeatedParameterIsRefusedCases(): iterable
    {
        $artifact = rawurlencode(self::SPEC_ARTIFACT);

        yield 'a repeated artifact' => [\sprintf('SAMLart=%s&SAMLart=%s', $artifact, $artifact), 'Parameter SAMLart is repeated.'];

        yield 'a repeated relay state' => [\sprintf('SAMLart=%s&RelayState=a&RelayState=b', $artifact), 'Parameter RelayState is repeated.'];
    }

    #[DataProvider('provideAControlWithSeveralValuesIsRefusedCases')]
    public function testAControlWithSeveralValuesIsRefused(string $name): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('Form control %s must hold one value.', $name));

        $this->binding()->decode((new ServerRequest('POST', self::DESTINATION))->withParsedBody(
            ['SAMLart' => self::SPEC_ARTIFACT, 'RelayState' => 'r', $name => ['a', 'b']],
        ));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAControlWithSeveralValuesIsRefusedCases(): iterable
    {
        yield 'SAMLart' => ['SAMLart'];

        yield 'RelayState' => ['RelayState'];
    }

    public function testAnotherMethodIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('An artifact must arrive in a GET or a POST request.');

        $this->binding()->decode(new ServerRequest('PUT', \sprintf('%s?SAMLart=%s', self::DESTINATION, self::SPEC_ARTIFACT)));
    }

    #[DataProvider('provideARequestWithoutAnArtifactIsRefusedCases')]
    public function testARequestWithoutAnArtifactIsRefused(ServerRequest $request): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The request must hold one SAMLart parameter.');

        $this->binding()->decode($request);
    }

    /**
     * @return iterable<string, array{ServerRequest}>
     */
    public static function provideARequestWithoutAnArtifactIsRefusedCases(): iterable
    {
        yield 'no query' => [new ServerRequest('GET', self::DESTINATION)];

        yield 'an empty artifact' => [new ServerRequest('GET', \sprintf('%s?SAMLart=&RelayState=r', self::DESTINATION))];

        yield 'a different parameter' => [new ServerRequest('GET', \sprintf('%s?SAMLRequest=%s', self::DESTINATION, self::SPEC_ARTIFACT))];

        yield 'an empty form' => [(new ServerRequest('POST', self::DESTINATION))->withParsedBody([])];

        yield 'an empty control' => [(new ServerRequest('POST', self::DESTINATION))->withParsedBody(['SAMLart' => ''])];
    }

    public function testAnArtifactThatDoesNotDecodeIsRefused(): void
    {
        $this->expectException(BindingException::class);
        $this->expectExceptionMessage('The artifact must be the base64 text of 44 bytes.');

        $this->binding()->decode(new ServerRequest('GET', \sprintf('%s?SAMLart=AAQA', self::DESTINATION)));
    }

    #[DataProvider('provideAnEmptyRelayStateIsNullCases')]
    public function testAnEmptyRelayStateIsNull(ServerRequest $request): void
    {
        self::assertNull($this->binding()->decode($request)->relayState);
    }

    /**
     * @return iterable<string, array{ServerRequest}>
     */
    public static function provideAnEmptyRelayStateIsNullCases(): iterable
    {
        yield 'a query' => [new ServerRequest('GET', \sprintf('%s?SAMLart=%s&RelayState=', self::DESTINATION, rawurlencode(self::SPEC_ARTIFACT)))];

        yield 'a form' => [(new ServerRequest('POST', self::DESTINATION))->withParsedBody(['SAMLart' => self::SPEC_ARTIFACT, 'RelayState' => ''])];
    }

    private function binding(): HttpArtifactBinding
    {
        $factory = new Psr17Factory();

        return new HttpArtifactBinding($factory, $factory);
    }

    private function artifact(): Artifact
    {
        return Artifact::fromBase64(self::SPEC_ARTIFACT);
    }
}
