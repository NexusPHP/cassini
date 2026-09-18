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

use Nexus\Cassini\Assertion\Attribute;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Query for the attributes of a subject.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.3.2.3
 */
final readonly class AttributeQuery extends AbstractSubjectQuery
{
    /**
     * @param list<Element>   $extensions Children of `<samlp:Extensions>`
     * @param list<Attribute> $attributes
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        Subject $subject,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        array $extensions = [],
        public array $attributes = [],
    ) {
        parent::__construct($id, $issueInstant, $subject, $issuer, $destination, $consent, $extensions);
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            ...self::readQueryHeader($element, 'AttributeQuery'),
            attributes: array_map(Attribute::fromXml(...), $element->children(XmlNamespace::Assertion, 'Attribute')),
        );
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildQueryHeader($document, 'AttributeQuery')
            ->append(...array_map(
                static fn(Attribute $attribute): \DOMElement => $attribute->toXml($document),
                $this->attributes,
            ))
            ->node
        ;
    }
}
