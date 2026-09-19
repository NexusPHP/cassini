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
 * Statement that the subject was authenticated by a particular means at a particular time.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.7.2
 */
final readonly class AuthnStatement
{
    public function __construct(
        public \DateTimeImmutable $authnInstant,
        public AuthnContext $context,
        public ?string $sessionIndex = null,
        public ?\DateTimeImmutable $sessionNotOnOrAfter = null,
        public ?SubjectLocality $subjectLocality = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $subjectLocality = $element->singleChild(XmlNamespace::Assertion, 'SubjectLocality');

        return new self(
            $element->requireDateTimeAttribute('AuthnInstant'),
            AuthnContext::fromXml($element->requireChild(XmlNamespace::Assertion, 'AuthnContext')),
            $element->attribute('SessionIndex'),
            $element->dateTimeAttribute('SessionNotOnOrAfter'),
            null === $subjectLocality ? null : SubjectLocality::fromXml($subjectLocality),
        );
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $statement = ElementBuilder::appendTo($parent, XmlNamespace::Assertion, 'AuthnStatement')
            ->attribute('AuthnInstant', $this->authnInstant)
            ->attribute('SessionIndex', $this->sessionIndex)
            ->attribute('SessionNotOnOrAfter', $this->sessionNotOnOrAfter)
            ->node
        ;
        $this->subjectLocality?->toXml($statement);
        $this->context->toXml($statement);

        return $statement;
    }
}
