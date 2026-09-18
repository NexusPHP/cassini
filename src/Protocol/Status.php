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
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Outcome of a request.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.2.2.1
 */
final readonly class Status
{
    /**
     * @param list<StatusCode|string> $subCodes
     * @param list<Element>           $details  Children of `<samlp:StatusDetail>`
     */
    public function __construct(
        public StatusCode $code = StatusCode::Success,
        public array $subCodes = [],
        public ?string $message = null,
        public array $details = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $codeElement = $element->requireChild(XmlNamespace::Protocol, 'StatusCode');
        $value = $codeElement->requireAttribute('Value');
        $code = StatusCode::tryFrom($value);

        if (true !== $code?->isTopLevel()) {
            throw new XmlException(\sprintf('Status code "%s" is not a top-level code defined by SAML 2.0.', $value));
        }

        $subCodes = [];
        $nested = $codeElement->singleChild(XmlNamespace::Protocol, 'StatusCode');

        while (null !== $nested) {
            $subCodes[] = $nested->requireEnumAttribute('Value', StatusCode::class);
            $nested = $nested->singleChild(XmlNamespace::Protocol, 'StatusCode');
        }

        return new self(
            $code,
            $subCodes,
            $element->singleChild(XmlNamespace::Protocol, 'StatusMessage')?->text(),
            $element->singleChild(XmlNamespace::Protocol, 'StatusDetail')?->childElements() ?? [],
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        $nested = null;

        foreach (array_reverse($this->subCodes) as $subCode) {
            $nested = (new ElementBuilder(XmlNamespace::Protocol->element($document, 'StatusCode')))
                ->attribute('Value', $subCode)
                ->append($nested)
                ->node
            ;
        }

        $code = (new ElementBuilder(XmlNamespace::Protocol->element($document, 'StatusCode')))
            ->attribute('Value', $this->code)
            ->append($nested)
        ;

        return (new ElementBuilder(XmlNamespace::Protocol->element($document, 'Status')))
            ->append($code->node)
            ->texts(XmlNamespace::Protocol, 'StatusMessage', $this->message)
            ->wrap(XmlNamespace::Protocol, 'StatusDetail', ...$this->details)
            ->node
        ;
    }
}
