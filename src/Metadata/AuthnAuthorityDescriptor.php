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

use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Authentication authority role of an entity.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.5
 */
final readonly class AuthnAuthorityDescriptor extends AbstractRoleDescriptor
{
    /**
     * @param non-empty-list<Endpoint>  $authnQueryServices
     * @param list<KeyDescriptor>       $keyDescriptors
     * @param non-empty-list<string>    $protocolSupportEnumeration
     * @param list<Element>             $extensions                 Children of `<md:Extensions>`
     * @param list<ContactPerson>       $contactPersons
     * @param array<string, string>     $otherAttributes            Values keyed by `{namespace}localName`
     * @param list<Endpoint>            $assertionIdRequestServices
     * @param list<NameIdFormat|string> $nameIdFormats
     */
    public function __construct(
        public array $authnQueryServices,
        array $keyDescriptors = [],
        array $protocolSupportEnumeration = [XmlNamespace::Protocol->value],
        ?string $id = null,
        ?\DateTimeImmutable $validUntil = null,
        ?\DateInterval $cacheDuration = null,
        ?string $errorUrl = null,
        array $extensions = [],
        ?Organization $organization = null,
        array $contactPersons = [],
        array $otherAttributes = [],
        public array $assertionIdRequestServices = [],
        public array $nameIdFormats = [],
    ) {
        parent::__construct(
            $keyDescriptors,
            $protocolSupportEnumeration,
            $id,
            $validUntil,
            $cacheDuration,
            $errorUrl,
            $extensions,
            $organization,
            $contactPersons,
            $otherAttributes,
        );
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $role = self::readRole($element, 'AuthnAuthorityDescriptor');
        $authnQueryServices = array_map(
            Endpoint::fromXml(...),
            $element->children(XmlNamespace::Metadata, 'AuthnQueryService'),
        );

        if ([] === $authnQueryServices) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold at least one <md:AuthnQueryService>.',
                $element->node->nodeName,
            ));
        }

        return new self(
            $authnQueryServices,
            ...$role,
            assertionIdRequestServices: array_map(
                Endpoint::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'AssertionIDRequestService'),
            ),
            nameIdFormats: array_map(
                static fn(string $format): NameIdFormat|string => NameIdFormat::tryFrom($format) ?? $format,
                $element->texts(XmlNamespace::Metadata, 'NameIDFormat'),
            ),
        );
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildRole($document, 'AuthnAuthorityDescriptor')
            ->append(...array_map(
                static fn(Endpoint $endpoint): \DOMElement => $endpoint->toXml($document, 'AuthnQueryService'),
                $this->authnQueryServices,
            ))
            ->append(...array_map(
                static fn(Endpoint $endpoint): \DOMElement => $endpoint->toXml(
                    $document,
                    'AssertionIDRequestService',
                ),
                $this->assertionIdRequestServices,
            ))
            ->texts(XmlNamespace::Metadata, 'NameIDFormat', ...$this->nameIdFormats)
            ->node
        ;
    }
}
