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

/**
 * Fluent writer of attributes and children onto a `\DOMElement` that is already attached to its parent.
 */
final readonly class ElementBuilder
{
    private const string OTHER_ATTRIBUTE_PATTERN = <<<'REGEX'
        /\A
        \{ (?<namespace> [^{}\s]+ ) \}
        (?<localName> [A-Za-z_][A-Za-z0-9._-]* )
        \z/x
        REGEX;

    public function __construct(public \DOMElement $node)
    {
    }

    /**
     * Creates the element as the last child of the parent.
     */
    public static function appendTo(
        \DOMNode $parent,
        XmlNamespace $namespace,
        string $localName,
        string $text = '',
    ): self {
        $document = $parent instanceof \DOMDocument ? $parent : $parent->ownerDocument;
        \assert(null !== $document);

        $node = $namespace->element($document, $localName, $text);
        $parent->appendChild($node);

        return new self($node);
    }

    /**
     * Sets the attribute in its XML Schema lexical form, skipping `null`.
     */
    public function attribute(
        string $name,
        null|\BackedEnum|bool|\DateInterval|\DateTimeImmutable|int|string $value,
    ): self {
        if (null === $value) {
            return $this;
        }

        $this->node->setAttribute($name, match (true) {
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeImmutable => $this->formatDateTime($value),
            $value instanceof \DateInterval => $this->formatDuration($value),
            \is_bool($value) => $value ? 'true' : 'false',
            default => (string) $value,
        });

        return $this;
    }

    public function text(XmlNamespace $namespace, string $localName, null|\BackedEnum|string $value): self
    {
        if (null !== $value) {
            self::appendTo(
                $this->node,
                $namespace,
                $localName,
                $value instanceof \BackedEnum ? (string) $value->value : $value,
            );
        }

        return $this;
    }

    public function texts(XmlNamespace $namespace, string $localName, \BackedEnum|string ...$values): self
    {
        foreach ($values as $value) {
            $this->text($namespace, $localName, $value);
        }

        return $this;
    }

    /**
     * @param array<string, string> $texts Text keyed by `xml:lang`
     */
    public function localizedTexts(XmlNamespace $namespace, string $localName, array $texts): self
    {
        foreach ($texts as $language => $text) {
            self::appendTo($this->node, $namespace, $localName, $text)->node->setAttributeNS(
                XmlNamespace::Xml->value,
                XmlNamespace::Xml->qualify('lang'),
                (string) $language,
            );
        }

        return $this;
    }

    /**
     * Sets attributes of other namespaces, skipping a key that is not a `{namespace}localName` of such a namespace.
     *
     * @param array<string, string> $attributes
     */
    public function otherAttributes(array $attributes): self
    {
        foreach ($attributes as $name => $value) {
            if (preg_match(self::OTHER_ATTRIBUTE_PATTERN, $name, $matches) !== 1) {
                continue;
            }

            $namespace = $matches['namespace'];

            if (
                $namespace === $this->node->namespaceURI
                || \in_array($namespace, Element::RESERVED_ATTRIBUTE_NAMESPACES, true)
            ) {
                continue;
            }

            $prefix = $this->node->lookupPrefix($namespace) ?? \sprintf('ns%s', hash('crc32b', $namespace));
            $this->node->setAttributeNS($namespace, \sprintf('%s:%s', $prefix, $matches['localName']), $value);
        }

        return $this;
    }

    /**
     * Appends a copy of the element, declaring the prefix that an `xsi:type` value inside it relies on.
     */
    public function import(?Element $element): self
    {
        if (null !== $element) {
            $this->copyInto($this->node, $element->node);
        }

        return $this;
    }

    public function importAll(Element ...$elements): self
    {
        foreach ($elements as $element) {
            $this->import($element);
        }

        return $this;
    }

    /**
     * Appends copies of the elements inside one wrapper element such as `<md:Extensions>`, or nothing
     * when there are none.
     */
    public function wrap(XmlNamespace $namespace, string $localName, Element ...$elements): self
    {
        if ([] !== $elements) {
            self::appendTo($this->node, $namespace, $localName)->importAll(...$elements);
        }

        return $this;
    }

    private function copyInto(\DOMElement $parent, \DOMNode $source): void
    {
        $document = $parent->ownerDocument;
        \assert(null !== $document);

        // libxml corrupts a prefix that means two namespaces when it adopts a deep subtree, so copy node by node.
        $copy = $parent->appendChild($document->importNode($source, false));

        if (! $source instanceof \DOMElement || ! $copy instanceof \DOMElement) {
            return;
        }

        // libxml rebinds an unprefixed element to a prefix that an ancestor declares for the same namespace.
        if ('' === $source->prefix && null !== $source->namespaceURI && '' !== $copy->prefix) {
            $copy->setAttributeNS(XmlNamespace::Xmlns->value, 'xmlns', $source->namespaceURI);
        }

        $type = $source->getAttributeNS(XmlNamespace::SchemaInstance->value, 'type');
        $prefix = strstr($type, ':', true);
        $namespace = '' === $type ? null : $source->lookupNamespaceURI(false === $prefix ? null : $prefix);

        if (null !== $namespace && $copy->lookupNamespaceURI(false === $prefix ? null : $prefix) !== $namespace) {
            $copy->setAttributeNS(
                XmlNamespace::Xmlns->value,
                false === $prefix ? 'xmlns' : XmlNamespace::Xmlns->qualify($prefix),
                $namespace,
            );
        }

        foreach ($source->childNodes as $child) {
            $this->copyInto($copy, $child);
        }
    }

    private function formatDuration(\DateInterval $value): string
    {
        $seconds = rtrim(rtrim(\sprintf('%.6F', abs($value->s) + abs($value->f)), '0'), '.');
        $components = preg_replace('/(?<!\d)0[YMDHS]/', '', \sprintf(
            'P%dY%dM%dDT%dH%dM%sS',
            abs($value->y),
            abs($value->m),
            abs($value->d),
            abs($value->h),
            abs($value->i),
            $seconds,
        ));
        \assert(\is_string($components));

        $duration = rtrim($components, 'T');
        $hasNegativeComponent = min($value->y, $value->m, $value->d, $value->h, $value->i, $value->s, $value->f) < 0;
        $inverted = 1 === $value->invert;

        return \sprintf('%s%s', $hasNegativeComponent !== $inverted ? '-' : '', 'P' === $duration ? 'PT0S' : $duration);
    }

    private function formatDateTime(\DateTimeImmutable $value): string
    {
        $utc = $value->setTimezone(new \DateTimeZone('UTC'));
        $fraction = rtrim($utc->format('u'), '0');

        return \sprintf('%s%sZ', $utc->format('Y-m-d\TH:i:s'), '' === $fraction ? '' : \sprintf('.%s', $fraction));
    }
}
