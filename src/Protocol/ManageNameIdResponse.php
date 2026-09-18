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

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;

/**
 * Response message reporting the outcome of a name identifier management request.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.6.2
 */
final readonly class ManageNameIdResponse extends AbstractStatusResponse
{
    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(...self::readResponseHeader($element, 'ManageNameIDResponse'));
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildResponseHeader($document, 'ManageNameIDResponse')->node;
    }
}
