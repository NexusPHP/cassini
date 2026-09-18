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
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $element->forbidChild(XmlNamespace::Assertion, 'EncryptedID', 'must be decrypted first');

        $method = $element->requireAttribute('Method');
        $data = $element->singleChild(XmlNamespace::Assertion, 'SubjectConfirmationData');
        $nameId = $element->singleChild(XmlNamespace::Assertion, 'NameID');

        return new self(
            ConfirmationMethod::tryFrom($method) ?? $method,
            null === $data ? null : SubjectConfirmationData::fromXml($data),
            null === $nameId ? null : NameId::fromXml($nameId),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'SubjectConfirmation')))
            ->attribute('Method', $this->method)
            ->append($this->nameId?->toXml($document), $this->data?->toXml($document))
            ->node
        ;
    }
}
