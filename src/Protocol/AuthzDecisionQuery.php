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

use Nexus\Cassini\Assertion\Action;
use Nexus\Cassini\Assertion\Evidence;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Query asking whether a subject may act on a resource.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.3.2.4
 */
final readonly class AuthzDecisionQuery extends AbstractSubjectQuery
{
    /**
     * @param non-empty-list<Action> $actions
     * @param list<Element>          $extensions Children of `<samlp:Extensions>`
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        Subject $subject,
        public string $resource,
        public array $actions,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        array $extensions = [],
        public ?Evidence $evidence = null,
    ) {
        parent::__construct($id, $issueInstant, $subject, $issuer, $destination, $consent, $extensions);
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $header = self::readQueryHeader($element, 'AuthzDecisionQuery');
        $actions = array_map(Action::fromXml(...), $element->requireChildren(XmlNamespace::Assertion, 'Action'));
        $evidence = $element->singleChild(XmlNamespace::Assertion, 'Evidence');

        return new self(
            ...$header,
            resource: $element->requireAttribute('Resource'),
            actions: $actions,
            evidence: null === $evidence ? null : Evidence::fromXml($evidence),
        );
    }

    #[\Override]
    public function toXml(\DOMNode $parent): \DOMElement
    {
        $query = $this->buildQueryHeader($parent, 'AuthzDecisionQuery')->attribute('Resource', $this->resource)->node;

        foreach ($this->actions as $action) {
            $action->toXml($query);
        }

        $this->evidence?->toXml($query);

        return $query;
    }
}
