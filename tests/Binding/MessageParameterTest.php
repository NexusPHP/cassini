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

use Nexus\Cassini\Binding\MessageParameter;
use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(MessageParameter::class)]
final class MessageParameterTest extends TestCase
{
    #[DataProvider('provideAProtocolMessageHasItsParameterCases')]
    public function testAProtocolMessageHasItsParameter(string $localName, MessageParameter $expected): void
    {
        $message = (new Samples())->element(\sprintf('<samlp:%s/>', $localName))->node;

        self::assertSame($expected, MessageParameter::fromMessage($message));
    }

    /**
     * @return iterable<string, array{string, MessageParameter}>
     */
    public static function provideAProtocolMessageHasItsParameterCases(): iterable
    {
        $requests = [
            'AssertionIDRequest',
            'SubjectQuery',
            'AuthnQuery',
            'AttributeQuery',
            'AuthzDecisionQuery',
            'AuthnRequest',
            'ArtifactResolve',
            'ManageNameIDRequest',
            'LogoutRequest',
            'NameIDMappingRequest',
        ];
        $responses = [
            'Response',
            'ArtifactResponse',
            'ManageNameIDResponse',
            'LogoutResponse',
            'NameIDMappingResponse',
        ];

        foreach ($requests as $localName) {
            yield $localName => [$localName, MessageParameter::Request];
        }

        foreach ($responses as $localName) {
            yield $localName => [$localName, MessageParameter::Response];
        }
    }

    #[DataProvider('provideAnElementThatIsNotAMessageIsRefusedCases')]
    public function testAnElementThatIsNotAMessageIsRefused(string $name): void
    {
        $element = (new Samples())->element(\sprintf('<%s/>', $name))->node;

        $this->expectException(BindingException::class);
        $this->expectExceptionMessage(\sprintf('Element <%s> is not a SAML protocol message.', $name));

        MessageParameter::fromMessage($element);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAnElementThatIsNotAMessageIsRefusedCases(): iterable
    {
        yield 'a message name of another namespace' => ['saml:Response'];

        yield 'a part of a response' => ['samlp:Status'];

        yield 'a part of a request' => ['samlp:NameIDPolicy'];

        yield 'an element of no namespace' => ['AuthnRequest'];
    }
}
