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
 * Package of statements made by an issuer about a subject.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.3.3
 */
final readonly class Assertion
{
    public const string VERSION = '2.0';

    /**
     * @param list<AuthnStatement>     $authnStatements
     * @param list<AttributeStatement> $attributeStatements
     */
    public function __construct(
        public string $id,
        public \DateTimeImmutable $issueInstant,
        public NameId $issuer,
        public ?Subject $subject = null,
        public ?Conditions $conditions = null,
        public array $authnStatements = [],
        public array $attributeStatements = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $element->requireName(XmlNamespace::Assertion, 'Assertion');

        if ($element->requireAttribute('Version') !== self::VERSION) {
            throw new XmlException(\sprintf(
                'Element <%s> declares an unsupported SAML version.',
                $element->node->nodeName,
            ));
        }

        $subject = $element->singleChild(XmlNamespace::Assertion, 'Subject');
        $conditions = $element->singleChild(XmlNamespace::Assertion, 'Conditions');

        return new self(
            $element->requireNcNameAttribute('ID'),
            $element->requireDateTimeAttribute('IssueInstant'),
            NameId::fromXml($element->requireChild(XmlNamespace::Assertion, 'Issuer')),
            null === $subject ? null : Subject::fromXml($subject),
            null === $conditions ? null : Conditions::fromXml($conditions),
            array_map(AuthnStatement::fromXml(...), $element->children(XmlNamespace::Assertion, 'AuthnStatement')),
            array_map(
                AttributeStatement::fromXml(...),
                $element->children(XmlNamespace::Assertion, 'AttributeStatement'),
            ),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'Assertion')))
            ->attribute('ID', $this->id)
            ->attribute('Version', self::VERSION)
            ->attribute('IssueInstant', $this->issueInstant)
            ->append(
                $this->issuer->toXml($document, 'Issuer'),
                $this->subject?->toXml($document),
                $this->conditions?->toXml($document),
            )
            ->append(...array_map(
                static fn(AuthnStatement $statement): \DOMElement => $statement->toXml($document),
                $this->authnStatements,
            ))
            ->append(...array_map(
                static fn(AttributeStatement $statement): \DOMElement => $statement->toXml($document),
                $this->attributeStatements,
            ))
            ->node
        ;
    }
}
