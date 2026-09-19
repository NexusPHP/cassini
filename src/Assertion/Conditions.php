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
 * Validity window and usage conditions of an assertion.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.5.1
 */
final readonly class Conditions
{
    /**
     * @param list<AudienceRestriction> $audienceRestrictions
     * @param list<Element>             $otherConditions      `<saml:Condition>` elements of an extension type
     */
    public function __construct(
        public ?\DateTimeImmutable $notBefore = null,
        public ?\DateTimeImmutable $notOnOrAfter = null,
        public array $audienceRestrictions = [],
        public bool $oneTimeUse = false,
        public ?ProxyRestriction $proxyRestriction = null,
        public array $otherConditions = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        foreach ($element->childElements() as $condition) {
            $understood = $condition->is(XmlNamespace::Assertion, 'AudienceRestriction')
                || $condition->is(XmlNamespace::Assertion, 'OneTimeUse')
                || $condition->is(XmlNamespace::Assertion, 'ProxyRestriction');

            // §2.5.1.1: an assertion carrying a condition that is not understood is of indeterminate validity
            if (! $understood) {
                throw new XmlException(\sprintf('Condition <%s> is not supported.', $condition->node->nodeName));
            }
        }

        $proxyRestriction = $element->singleChild(XmlNamespace::Assertion, 'ProxyRestriction');

        return new self(
            $element->dateTimeAttribute('NotBefore'),
            $element->dateTimeAttribute('NotOnOrAfter'),
            array_map(
                AudienceRestriction::fromXml(...),
                $element->children(XmlNamespace::Assertion, 'AudienceRestriction'),
            ),
            $element->singleChild(XmlNamespace::Assertion, 'OneTimeUse') instanceof Element,
            null === $proxyRestriction ? null : ProxyRestriction::fromXml($proxyRestriction),
        );
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $conditions = ElementBuilder::appendTo($parent, XmlNamespace::Assertion, 'Conditions')
            ->attribute('NotBefore', $this->notBefore)
            ->attribute('NotOnOrAfter', $this->notOnOrAfter)
            ->importAll(...$this->otherConditions)
            ->node
        ;

        foreach ($this->audienceRestrictions as $restriction) {
            $restriction->toXml($conditions);
        }

        if ($this->oneTimeUse) {
            ElementBuilder::appendTo($conditions, XmlNamespace::Assertion, 'OneTimeUse');
        }

        $this->proxyRestriction?->toXml($conditions);

        return $conditions;
    }
}
