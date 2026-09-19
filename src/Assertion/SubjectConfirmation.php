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
 * Means by which a relying party confirms the presenter of an assertion is its subject.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.4.1.1
 */
final readonly class SubjectConfirmation
{
    public function __construct(
        public ConfirmationMethod|string $method,
        public ?SubjectConfirmationData $data = null,
        public ?NameId $nameId = null,
        public ?Element $baseId = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $element->forbidChild(XmlNamespace::Assertion, 'EncryptedID', 'must be decrypted first');

        $data = $element->singleChild(XmlNamespace::Assertion, 'SubjectConfirmationData');
        $nameId = $element->singleChild(XmlNamespace::Assertion, 'NameID');

        if (null !== $nameId) {
            $element->forbidChild(XmlNamespace::Assertion, 'BaseID', 'must not accompany a <saml:NameID>');
        }

        return new self(
            $element->requireEnumAttribute('Method', ConfirmationMethod::class),
            null === $data ? null : SubjectConfirmationData::fromXml($data),
            null === $nameId ? null : NameId::fromXml($nameId),
            $element->singleChild(XmlNamespace::Assertion, 'BaseID'),
        );
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $confirmation = ElementBuilder::appendTo($parent, XmlNamespace::Assertion, 'SubjectConfirmation')
            ->attribute('Method', $this->method)
            ->import($this->baseId)
            ->node
        ;
        $this->nameId?->toXml($confirmation);
        $this->data?->toXml($confirmation);

        return $confirmation;
    }
}
