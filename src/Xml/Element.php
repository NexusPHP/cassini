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
 * Namespace-aware view over a `\DOMElement`.
 *
 * @immutable
 */
final readonly class Element
{
    private const string NCNAME_PATTERN = '/^[A-Za-z_][A-Za-z0-9._-]*$/D';

    public function __construct(public \DOMElement $node)
    {
    }

    public function is(XmlNamespace $namespace, string $localName): bool
    {
        return $this->node->namespaceURI === $namespace->value && $this->node->localName === $localName;
    }

    /**
     * @return list<self>
     */
    public function children(XmlNamespace $namespace, string $localName): array
    {
        $children = [];

        foreach ($this->node->childNodes as $child) {
            if ($child instanceof \DOMElement && $this->matches($child, $namespace, $localName)) {
                $children[] = new self($child);
            }
        }

        return $children;
    }

    public function child(XmlNamespace $namespace, string $localName): ?self
    {
        foreach ($this->node->childNodes as $child) {
            if ($child instanceof \DOMElement && $this->matches($child, $namespace, $localName)) {
                return new self($child);
            }
        }

        return null;
    }

    /**
     * @throws XmlException
     */
    public function requireChild(XmlNamespace $namespace, string $localName): self
    {
        return $this->child($namespace, $localName)
            ?? throw new XmlException(\sprintf('Element <%s> is missing the required <%s> child.', $this->node->nodeName, $namespace->qualify($localName)));
    }

    public function attribute(string $name): ?string
    {
        return $this->node->hasAttribute($name) ? $this->node->getAttribute($name) : null;
    }

    /**
     * @throws XmlException
     */
    public function requireAttribute(string $name): string
    {
        return $this->attribute($name)
            ?? throw new XmlException(\sprintf('Element <%s> is missing the required "%s" attribute.', $this->node->nodeName, $name));
    }

    /**
     * Returns the `xs:ID` attribute value after checking it is an ASCII `NCName` carried by no other element of the document.
     *
     * @throws XmlException
     */
    public function requireIdentifier(string $name = 'ID'): string
    {
        $id = $this->attribute($name) ?? '';

        if (preg_match(self::NCNAME_PATTERN, $id) !== 1) {
            throw new XmlException(\sprintf('Element <%s> lacks a valid "%s" identifier attribute.', $this->node->nodeName, $name));
        }

        $occurrences = 0;

        foreach ($this->document()->getElementsByTagName('*') as $candidate) {
            if ($candidate->getAttribute($name) === $id) {
                ++$occurrences;
            }
        }

        if (0 === $occurrences) {
            throw new XmlException(\sprintf('Element <%s> is not attached to a document.', $this->node->nodeName));
        }

        if ($occurrences > 1) {
            throw new XmlException(\sprintf('Identifier "%s" is not unique within the document.', $id));
        }

        return $id;
    }

    /**
     * Decodes the text content, which must not contain child elements.
     *
     * @throws XmlException
     */
    public function base64(): string
    {
        $parts = [];

        foreach ($this->node->childNodes as $child) {
            if ($child instanceof \DOMComment) {
                continue;
            }

            if (! $child instanceof \DOMText) {
                throw new XmlException(\sprintf('Element <%s> must contain only text.', $this->node->nodeName));
            }

            $parts[] = $child->data;
        }

        $decoded = base64_decode(preg_replace('/\s+/', '', implode('', $parts)) ?? '', true);

        if (false === $decoded || '' === $decoded) {
            throw new XmlException(\sprintf('Element <%s> does not contain valid base64 content.', $this->node->nodeName));
        }

        return $decoded;
    }

    /**
     * @throws XmlException
     */
    public function document(): \DOMDocument
    {
        return $this->node->ownerDocument ?? throw new XmlException(\sprintf('Element <%s> is not attached to a document.', $this->node->nodeName));
    }

    private function matches(\DOMElement $node, XmlNamespace $namespace, string $localName): bool
    {
        return $node->namespaceURI === $namespace->value && $node->localName === $localName;
    }
}
