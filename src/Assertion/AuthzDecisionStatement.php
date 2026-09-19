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
 * Statement that a request by the subject to act on a resource was decided.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.7.4
 */
final readonly class AuthzDecisionStatement
{
    /**
     * @param non-empty-list<Action> $actions
     */
    public function __construct(
        public string $resource,
        public Decision $decision,
        public array $actions,
        public ?Evidence $evidence = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $decision = $element->requireAttribute('Decision');
        $actions = array_map(Action::fromXml(...), $element->requireChildren(XmlNamespace::Assertion, 'Action'));
        $evidence = $element->singleChild(XmlNamespace::Assertion, 'Evidence');

        return new self(
            $element->requireAttribute('Resource'),
            Decision::tryFrom($decision) ?? throw new XmlException(
                \sprintf('Decision "%s" is not defined by SAML 2.0.', $decision),
            ),
            $actions,
            null === $evidence ? null : Evidence::fromXml($evidence),
        );
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $statement = ElementBuilder::appendTo($parent, XmlNamespace::Assertion, 'AuthzDecisionStatement')
            ->attribute('Resource', $this->resource)
            ->attribute('Decision', $this->decision)
            ->node
        ;

        foreach ($this->actions as $action) {
            $action->toXml($statement);
        }

        $this->evidence?->toXml($statement);

        return $statement;
    }
}
