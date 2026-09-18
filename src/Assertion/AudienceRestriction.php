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
 * Condition addressing an assertion to one or more audiences.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.5.1.4
 */
final readonly class AudienceRestriction
{
    /**
     * @param non-empty-list<string> $audiences
     */
    public function __construct(public array $audiences)
    {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $audiences = $element->texts(XmlNamespace::Assertion, 'Audience');

        if ([] === $audiences) {
            throw new XmlException(\sprintf('Element <%s> must name at least one audience.', $element->node->nodeName));
        }

        return new self($audiences);
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'AudienceRestriction')))
            ->texts(XmlNamespace::Assertion, 'Audience', ...$this->audiences)
            ->node
        ;
    }
}
