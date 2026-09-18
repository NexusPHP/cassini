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

use Nexus\Cassini\Assertion\Assertion;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Attributes and issuer common to every SAML protocol message.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.2.1
 */
abstract readonly class AbstractMessage
{
    /**
     * @param list<Element> $extensions Children of `<samlp:Extensions>`
     */
    public function __construct(
        public string $id,
        public \DateTimeImmutable $issueInstant,
        public ?NameId $issuer = null,
        public ?string $destination = null,
        public null|Consent|string $consent = null,
        public array $extensions = [],
    ) {
    }

    abstract public function toXml(\DOMDocument $document): \DOMElement;

    /**
     * @return array{
     *     id: string,
     *     issueInstant: \DateTimeImmutable,
     *     issuer: ?NameId,
     *     destination: ?string,
     *     consent: null|Consent|string,
     *     extensions: list<Element>,
     * }
     *
     * @throws XmlException
     */
    protected static function readHeader(Element $element, string $localName): array
    {
        $element->requireName(XmlNamespace::Protocol, $localName);

        if ($element->requireAttribute('Version') !== Assertion::VERSION) {
            throw new XmlException(\sprintf(
                'Element <%s> declares an unsupported SAML version.',
                $element->node->nodeName,
            ));
        }

        $issuer = $element->singleChild(XmlNamespace::Assertion, 'Issuer');

        return [
            'id' => $element->requireNcNameAttribute('ID'),
            'issueInstant' => $element->requireDateTimeAttribute('IssueInstant'),
            'issuer' => null === $issuer ? null : NameId::fromXml($issuer),
            'destination' => $element->attribute('Destination'),
            'consent' => $element->enumAttribute('Consent', Consent::class),
            'extensions' => $element->singleChild(XmlNamespace::Protocol, 'Extensions')?->childElements() ?? [],
        ];
    }

    protected function buildHeader(\DOMDocument $document, string $localName): ElementBuilder
    {
        $node = XmlNamespace::Protocol->element($document, $localName);
        $node->setAttributeNS(
            XmlNamespace::Xmlns->value,
            XmlNamespace::Xmlns->qualify(XmlNamespace::Assertion->prefix()),
            XmlNamespace::Assertion->value,
        );

        return (new ElementBuilder($node))
            ->attribute('ID', $this->id)
            ->attribute('Version', Assertion::VERSION)
            ->attribute('IssueInstant', $this->issueInstant)
            ->attribute('Destination', $this->destination)
            ->attribute('Consent', $this->consent)
            ->append($this->issuer?->toXml($document, 'Issuer'))
            ->wrap(XmlNamespace::Protocol, 'Extensions', ...$this->extensions)
        ;
    }
}
