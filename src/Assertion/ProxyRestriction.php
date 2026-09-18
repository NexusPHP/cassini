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
 * Condition limiting how far an assertion may be relied on to issue further assertions.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.5.1.6
 */
final readonly class ProxyRestriction
{
    /**
     * @param list<string> $audiences
     */
    public function __construct(
        public ?int $count = null,
        public array $audiences = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self($element->integerAttribute('Count'), $element->texts(XmlNamespace::Assertion, 'Audience'));
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'ProxyRestriction')))
            ->attribute('Count', $this->count)
            ->texts(XmlNamespace::Assertion, 'Audience', ...$this->audiences)
            ->node
        ;
    }
}
