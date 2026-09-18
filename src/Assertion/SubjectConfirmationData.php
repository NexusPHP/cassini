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
 * Constraints under which a subject confirmation holds.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.4.1.2
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.4.1.3
 */
final readonly class SubjectConfirmationData
{
    /**
     * @param list<Element>         $content
     * @param array<string, string> $otherAttributes Values keyed by `{namespace}localName`
     */
    public function __construct(
        public ?\DateTimeImmutable $notBefore = null,
        public ?\DateTimeImmutable $notOnOrAfter = null,
        public ?string $recipient = null,
        public ?string $inResponseTo = null,
        public ?string $address = null,
        public array $content = [],
        public array $otherAttributes = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->dateTimeAttribute('NotBefore'),
            $element->dateTimeAttribute('NotOnOrAfter'),
            $element->attribute('Recipient'),
            $element->attribute('InResponseTo'),
            $element->attribute('Address'),
            $element->childElements(),
            $element->otherAttributes(),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'SubjectConfirmationData')))
            ->attribute('NotBefore', $this->notBefore)
            ->attribute('NotOnOrAfter', $this->notOnOrAfter)
            ->attribute('Recipient', $this->recipient)
            ->attribute('InResponseTo', $this->inResponseTo)
            ->attribute('Address', $this->address)
            ->otherAttributes($this->otherAttributes)
            ->import(...$this->content)
            ->node
        ;
    }
}
