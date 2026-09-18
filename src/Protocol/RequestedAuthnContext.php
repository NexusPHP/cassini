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

namespace Nexus\Cassini\Protocol;

use Nexus\Cassini\Assertion\AuthnContextClass;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Authentication contexts a requester asks the identity provider to satisfy.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.3.2.2.1
 */
final readonly class RequestedAuthnContext
{
    /**
     * @param list<AuthnContextClass|string> $classRefs
     * @param list<string>                   $declRefs
     */
    public function __construct(
        public array $classRefs = [],
        public array $declRefs = [],
        public ?AuthnContextComparison $comparison = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $comparison = $element->attribute('Comparison');
        $classRefs = $element->texts(XmlNamespace::Assertion, 'AuthnContextClassRef');
        $declRefs = $element->texts(XmlNamespace::Assertion, 'AuthnContextDeclRef');

        $hasClassRefs = [] !== $classRefs;
        $hasDeclRefs = [] !== $declRefs;

        if ($hasClassRefs === $hasDeclRefs) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold either class references or declaration references.',
                $element->node->nodeName,
            ));
        }

        return new self(
            array_map(
                static fn(string $uri): AuthnContextClass|string => AuthnContextClass::tryFrom($uri) ?? $uri,
                $classRefs,
            ),
            $declRefs,
            null === $comparison
                ? null
                : AuthnContextComparison::tryFrom($comparison) ?? throw new XmlException(
                    \sprintf('Comparison "%s" is not defined by SAML 2.0.', $comparison),
                ),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Protocol->element($document, 'RequestedAuthnContext')))
            ->attribute('Comparison', $this->comparison)
            ->texts(XmlNamespace::Assertion, 'AuthnContextClassRef', ...$this->classRefs)
            ->texts(XmlNamespace::Assertion, 'AuthnContextDeclRef', ...$this->declRefs)
            ->node
        ;
    }
}
