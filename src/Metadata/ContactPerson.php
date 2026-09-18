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

namespace Nexus\Cassini\Metadata;

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Person to contact about an entity.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.3.2.2
 */
final readonly class ContactPerson
{
    /**
     * @param list<string>          $emailAddresses
     * @param list<string>          $telephoneNumbers
     * @param list<Element>         $extensions       Children of `<md:Extensions>`
     * @param array<string, string> $otherAttributes  Values keyed by `{namespace}localName`
     */
    public function __construct(
        public ContactType $type,
        public ?string $company = null,
        public ?string $givenName = null,
        public ?string $surName = null,
        public array $emailAddresses = [],
        public array $telephoneNumbers = [],
        public array $extensions = [],
        public array $otherAttributes = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $type = $element->requireAttribute('contactType');

        return new self(
            ContactType::tryFrom($type) ?? throw new XmlException(
                \sprintf('Contact type "%s" is not defined by SAML 2.0.', $type),
            ),
            $element->singleChild(XmlNamespace::Metadata, 'Company')?->text(),
            $element->singleChild(XmlNamespace::Metadata, 'GivenName')?->text(),
            $element->singleChild(XmlNamespace::Metadata, 'SurName')?->text(),
            array_map(
                static fn(Element $address): string => $address->text(),
                $element->children(XmlNamespace::Metadata, 'EmailAddress'),
            ),
            array_map(
                static fn(Element $number): string => $number->text(),
                $element->children(XmlNamespace::Metadata, 'TelephoneNumber'),
            ),
            $element->singleChild(XmlNamespace::Metadata, 'Extensions')?->childElements() ?? [],
            $element->otherAttributes(),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Metadata->element($document, 'ContactPerson')))
            ->attribute('contactType', $this->type)
            ->otherAttributes($this->otherAttributes)
            ->wrap(XmlNamespace::Metadata, 'Extensions', ...$this->extensions)
            ->texts(XmlNamespace::Metadata, 'Company', $this->company)
            ->texts(XmlNamespace::Metadata, 'GivenName', $this->givenName)
            ->texts(XmlNamespace::Metadata, 'SurName', $this->surName)
            ->texts(XmlNamespace::Metadata, 'EmailAddress', ...$this->emailAddresses)
            ->texts(XmlNamespace::Metadata, 'TelephoneNumber', ...$this->telephoneNumbers)
            ->node
        ;
    }
}
