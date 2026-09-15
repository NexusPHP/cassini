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
 * Hardened parser of untrusted XML into `\DOMDocument`.
 *
 * @immutable
 */
final readonly class DocumentLoader
{
    public const int DEFAULT_MAX_BYTES = 4 * 1024 * 1024;

    /**
     * @param positive-int $maxBytes
     */
    public function __construct(public int $maxBytes = self::DEFAULT_MAX_BYTES)
    {
    }

    /**
     * Parses with network access refused, and rejects any document type declaration or namespace error.
     *
     * @throws XmlException
     */
    public function load(string $xml): \DOMDocument
    {
        if (\strlen($xml) > $this->maxBytes) {
            throw new XmlException(\sprintf('XML input exceeds the %d byte limit.', $this->maxBytes));
        }

        if (trim($xml) === '') {
            throw new XmlException('XML input is empty.');
        }

        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument('1.0', 'UTF-8');

        $loaded = $document->loadXML($xml, \LIBXML_NONET | \LIBXML_NOCDATA);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || [] !== $errors) {
            $messages = array_map(static fn(\LibXMLError $error): string => trim($error->message), $errors);

            throw new XmlException(\sprintf('XML input is malformed: %s', implode(' ', $messages)));
        }

        if ($document->doctype instanceof \DOMDocumentType) {
            throw new XmlException('XML input must not contain a document type declaration.');
        }

        return $document;
    }
}
