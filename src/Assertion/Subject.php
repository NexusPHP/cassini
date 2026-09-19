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
 * Principal that the statements of an assertion are about.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.4.1
 */
final readonly class Subject
{
    /**
     * @param list<SubjectConfirmation> $confirmations
     */
    public function __construct(
        public ?NameId $nameId = null,
        public ?Element $baseId = null,
        public array $confirmations = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $element->forbidChild(XmlNamespace::Assertion, 'EncryptedID', 'must be decrypted first');

        $nameId = $element->singleChild(XmlNamespace::Assertion, 'NameID');

        if (null !== $nameId) {
            $element->forbidChild(XmlNamespace::Assertion, 'BaseID', 'must not accompany a <saml:NameID>');
        }

        $baseId = $element->singleChild(XmlNamespace::Assertion, 'BaseID');
        $confirmations = $element->children(XmlNamespace::Assertion, 'SubjectConfirmation');

        if (null === $nameId && null === $baseId && [] === $confirmations) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold an identifier or a <saml:SubjectConfirmation>.',
                $element->node->nodeName,
            ));
        }

        return new self(
            null === $nameId ? null : NameId::fromXml($nameId),
            $baseId,
            array_map(SubjectConfirmation::fromXml(...), $confirmations),
        );
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $subject = ElementBuilder::appendTo($parent, XmlNamespace::Assertion, 'Subject')->import($this->baseId)->node;
        $this->nameId?->toXml($subject);

        foreach ($this->confirmations as $confirmation) {
            $confirmation->toXml($subject);
        }

        return $subject;
    }
}
