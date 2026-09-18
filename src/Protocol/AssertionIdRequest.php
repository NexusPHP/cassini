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

use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Request message asking for assertions by their identifiers.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.3.1
 */
final readonly class AssertionIdRequest extends AbstractMessage
{
    /**
     * @param non-empty-list<string> $assertionIdRefs
     * @param list<Element>          $extensions      Children of `<samlp:Extensions>`
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        public array $assertionIdRefs,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        array $extensions = [],
    ) {
        parent::__construct($id, $issueInstant, $issuer, $destination, $consent, $extensions);
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $header = self::readHeader($element, 'AssertionIDRequest');
        $assertionIdRefs = $element->texts(XmlNamespace::Assertion, 'AssertionIDRef');

        if ([] === $assertionIdRefs) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold at least one <saml:AssertionIDRef>.',
                $element->node->nodeName,
            ));
        }

        return new self(...$header, assertionIdRefs: $assertionIdRefs);
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildHeader($document, 'AssertionIDRequest')
            ->texts(XmlNamespace::Assertion, 'AssertionIDRef', ...$this->assertionIdRefs)
            ->node
        ;
    }
}
