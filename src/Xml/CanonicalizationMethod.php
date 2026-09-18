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

namespace Nexus\Cassini\Xml;

use Nexus\Cassini\Exception\XmlException;

/**
 * XML canonicalization algorithm.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §5.4.3
 * @see https://www.w3.org/TR/xml-c14n/
 * @see https://www.w3.org/TR/xml-exc-c14n/
 */
enum CanonicalizationMethod: string
{
    case Exclusive = 'http://www.w3.org/2001/10/xml-exc-c14n#';
    case ExclusiveWithComments = 'http://www.w3.org/2001/10/xml-exc-c14n#WithComments';
    case Inclusive = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';
    case InclusiveWithComments = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315#WithComments';

    public function isExclusive(): bool
    {
        return match ($this) {
            self::Exclusive, self::ExclusiveWithComments => true,
            self::Inclusive, self::InclusiveWithComments => false,
        };
    }

    public function withComments(): bool
    {
        return match ($this) {
            self::ExclusiveWithComments, self::InclusiveWithComments => true,
            self::Exclusive, self::Inclusive => false,
        };
    }

    /**
     * @param list<string> $inclusivePrefixes
     *
     * @throws XmlException
     */
    public function canonicalize(\DOMNode $node, array $inclusivePrefixes = []): string
    {
        if (! $node->getRootNode() instanceof \DOMDocument) {
            throw new XmlException(\sprintf('Node <%s> is not attached to a document.', $node->nodeName));
        }

        $canonical = @$node->C14N(
            $this->isExclusive(),
            $this->withComments(),
            null,
            $this->isExclusive() ? $inclusivePrefixes : null,
        );

        if (false === $canonical) {
            throw new XmlException(\sprintf('Canonicalization of <%s> failed.', $node->nodeName));
        }

        return $canonical;
    }
}
