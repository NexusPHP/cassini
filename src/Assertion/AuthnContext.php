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

namespace Nexus\Cassini\Assertion;

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Context in which the subject was authenticated.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.7.2.2
 */
final readonly class AuthnContext
{
    /**
     * @param list<string> $authenticatingAuthorities
     */
    public function __construct(
        public null|AuthnContextClass|string $classRef = null,
        public ?string $declRef = null,
        public array $authenticatingAuthorities = [],
        public ?Element $declaration = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $classRef = $element->singleChild(XmlNamespace::Assertion, 'AuthnContextClassRef')?->requireText();
        $declRef = $element->singleChild(XmlNamespace::Assertion, 'AuthnContextDeclRef')?->requireText();
        $declaration = $element->singleChild(XmlNamespace::Assertion, 'AuthnContextDecl');

        if (null !== $declaration) {
            $element->forbidChild(
                XmlNamespace::Assertion,
                'AuthnContextDeclRef',
                'must not accompany a <saml:AuthnContextDecl>',
            );
        }

        if (null === $classRef && null === $declRef && null === $declaration) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold a class reference, a declaration or a declaration reference.',
                $element->node->nodeName,
            ));
        }

        return new self(
            null === $classRef ? null : AuthnContextClass::tryFrom($classRef) ?? $classRef,
            $declRef,
            $element->texts(XmlNamespace::Assertion, 'AuthenticatingAuthority'),
            $declaration,
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'AuthnContext')))
            ->texts(XmlNamespace::Assertion, 'AuthnContextClassRef', $this->classRef)
            ->import($this->declaration)
            ->texts(XmlNamespace::Assertion, 'AuthnContextDeclRef', $this->declRef)
            ->texts(XmlNamespace::Assertion, 'AuthenticatingAuthority', ...$this->authenticatingAuthorities)
            ->node
        ;
    }
}
