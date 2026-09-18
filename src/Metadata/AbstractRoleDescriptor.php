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

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Base of every role of an entity.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.1
 */
abstract readonly class AbstractRoleDescriptor
{
    /**
     * @param list<KeyDescriptor>    $keyDescriptors
     * @param non-empty-list<string> $protocolSupportEnumeration
     * @param list<Element>          $extensions                 Children of `<md:Extensions>`
     * @param list<ContactPerson>    $contactPersons
     * @param array<string, string>  $otherAttributes            Values keyed by `{namespace}localName`
     */
    public function __construct(
        public array $keyDescriptors = [],
        public array $protocolSupportEnumeration = [XmlNamespace::Protocol->value],
        public ?string $id = null,
        public ?\DateTimeImmutable $validUntil = null,
        public ?\DateInterval $cacheDuration = null,
        public ?string $errorUrl = null,
        public array $extensions = [],
        public ?Organization $organization = null,
        public array $contactPersons = [],
        public array $otherAttributes = [],
    ) {
    }

    abstract public function toXml(\DOMDocument $document): \DOMElement;

    public function supportsProtocol(string $protocol = XmlNamespace::Protocol->value): bool
    {
        return \in_array($protocol, $this->protocolSupportEnumeration, true);
    }

    /**
     * @return list<Certificate>
     */
    public function certificates(KeyUse $use): array
    {
        $certificates = [];

        foreach ($this->keyDescriptors as $keyDescriptor) {
            if ($keyDescriptor->isFor($use)) {
                $certificates = [...$certificates, ...$keyDescriptor->certificates];
            }
        }

        return $certificates;
    }

    /**
     * @return array{
     *     keyDescriptors: list<KeyDescriptor>,
     *     protocolSupportEnumeration: non-empty-list<string>,
     *     id: ?string,
     *     validUntil: ?\DateTimeImmutable,
     *     cacheDuration: ?\DateInterval,
     *     errorUrl: ?string,
     *     extensions: list<Element>,
     *     organization: ?Organization,
     *     contactPersons: list<ContactPerson>,
     *     otherAttributes: array<string, string>,
     * }
     *
     * @throws XmlException
     */
    protected static function readRole(Element $element, string $localName): array
    {
        $element->requireName(XmlNamespace::Metadata, $localName);

        $element->requireAttribute('protocolSupportEnumeration');
        $protocols = $element->listAttribute('protocolSupportEnumeration');

        if ([] === $protocols) {
            throw new XmlException(\sprintf(
                'Attribute "protocolSupportEnumeration" of <%s> must name at least one protocol.',
                $element->node->nodeName,
            ));
        }

        $organization = $element->singleChild(XmlNamespace::Metadata, 'Organization');

        return [
            'keyDescriptors' => array_values(array_filter(
                array_map(KeyDescriptor::fromXml(...), $element->children(XmlNamespace::Metadata, 'KeyDescriptor')),
                static fn(KeyDescriptor $keyDescriptor): bool => [] !== $keyDescriptor->certificates,
            )),
            'protocolSupportEnumeration' => $protocols,
            'id' => $element->attribute('ID'),
            'validUntil' => $element->dateTimeAttribute('validUntil'),
            'cacheDuration' => $element->durationAttribute('cacheDuration'),
            'errorUrl' => $element->attribute('errorURL'),
            'extensions' => $element->singleChild(XmlNamespace::Metadata, 'Extensions')?->childElements() ?? [],
            'organization' => null === $organization ? null : Organization::fromXml($organization),
            'contactPersons' => array_map(
                ContactPerson::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'ContactPerson'),
            ),
            'otherAttributes' => $element->otherAttributes(),
        ];
    }

    protected function buildRole(\DOMDocument $document, string $localName): ElementBuilder
    {
        return (new ElementBuilder(XmlNamespace::Metadata->element($document, $localName)))
            ->attribute('ID', $this->id)
            ->attribute('validUntil', $this->validUntil)
            ->attribute('cacheDuration', $this->cacheDuration)
            ->attribute('protocolSupportEnumeration', implode(' ', $this->protocolSupportEnumeration))
            ->attribute('errorURL', $this->errorUrl)
            ->otherAttributes($this->otherAttributes)
            ->wrap(XmlNamespace::Metadata, 'Extensions', ...$this->extensions)
            ->append(...array_map(
                static fn(KeyDescriptor $keyDescriptor): ?\DOMElement => [] === $keyDescriptor->certificates
                    ? null
                    : $keyDescriptor->toXml($document),
                $this->keyDescriptors,
            ))
            ->append($this->organization?->toXml($document))
            ->append(...array_map(
                static fn(ContactPerson $person): \DOMElement => $person->toXml($document),
                $this->contactPersons,
            ))
        ;
    }
}
