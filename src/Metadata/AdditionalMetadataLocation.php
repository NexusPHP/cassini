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

namespace Nexus\Cassini\Metadata;

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Location of more metadata about an entity.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.3.2.3
 */
final readonly class AdditionalMetadataLocation
{
    public function __construct(
        public string $location,
        public string $namespace,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self($element->requireText(), $element->requireAttribute('namespace'));
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        $element = XmlNamespace::Metadata->element($document, 'AdditionalMetadataLocation', $this->location);

        return (new ElementBuilder($element))->attribute('namespace', $this->namespace)->node;
    }
}
