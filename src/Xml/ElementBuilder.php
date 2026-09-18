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
 * Fluent writer of attributes and children onto a `\DOMElement`.
 */
final readonly class ElementBuilder
{
    public function __construct(public \DOMElement $node)
    {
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

    public function append(?\DOMElement ...$children): self
    {
        foreach ($children as $child) {
            if (null !== $child) {
                $this->node->appendChild($child);
            }
        }

        return $this;
    }

    public function texts(XmlNamespace $namespace, string $localName, null|\BackedEnum|string ...$values): self
    {
        $document = $this->node->ownerDocument;
        \assert(null !== $document);

        foreach ($values as $value) {
            if (null !== $value) {
                $text = $value instanceof \BackedEnum ? (string) $value->value : $value;
                $this->node->appendChild($namespace->element($document, $localName, $text));
            }
        }

        return $this;
    }

    /**
     * @param array<string, string> $texts Text keyed by `xml:lang`
     */
    public function localizedTexts(XmlNamespace $namespace, string $localName, array $texts): self
    {
        $document = $this->node->ownerDocument;
        \assert(null !== $document);

        foreach ($texts as $language => $text) {
            $element = $namespace->element($document, $localName, $text);
            $element->setAttributeNS(XmlNamespace::Xml->value, XmlNamespace::Xml->qualify('lang'), (string) $language);
            $this->node->appendChild($element);
        }

        return $this;
    }

    /**
     * Sets attributes of other namespaces, skipping a key that is not in the `{namespace}localName` form.
     *
     * @param array<string, string> $attributes
     */
    public function otherAttributes(array $attributes): self
    {
        $index = 0;

        foreach ($attributes as $name => $value) {
            if (preg_match('/\A\{(?<namespace>[^}]+)\}(?<localName>[^{}]+)\z/', $name, $matches) !== 1) {
                continue;
            }

            $prefix = $this->node->lookupPrefix($matches['namespace']) ?? \sprintf('ns%d', $index++);
            $this->node->setAttributeNS(
                $matches['namespace'],
                \sprintf('%s:%s', $prefix, $matches['localName']),
                $value,
            );
        }

        return $this;
    }

    /**
     * Appends a deep copy of each element, declaring the prefixes that `xsi:type` values inside it rely on.
     */
    public function import(?Element ...$elements): self
    {
        $document = $this->node->ownerDocument;
        \assert(null !== $document);

        foreach ($elements as $element) {
            if (null === $element) {
                continue;
            }

            $imported = $document->importNode($element->node, true);
            \assert($imported instanceof \DOMElement);

            foreach ([$element->node, ...$element->node->getElementsByTagName('*')] as $typed) {
                $prefix = strstr($typed->getAttributeNS(XmlNamespace::SchemaInstance->value, 'type'), ':', true);

                if (false === $prefix) {
                    continue;
                }

                $namespace = $typed->lookupNamespaceURI($prefix);

                if (null !== $namespace) {
                    $imported->setAttributeNS(
                        XmlNamespace::Xmlns->value,
                        XmlNamespace::Xmlns->qualify($prefix),
                        $namespace,
                    );
                }
            }

            $this->node->appendChild($imported);
        }

        return $this;
    }

    /**
     * Appends the elements inside one wrapper element such as `<md:Extensions>`, or nothing when there are none.
     */
    public function wrap(XmlNamespace $namespace, string $localName, Element ...$elements): self
    {
        if ([] === $elements) {
            return $this;
        }

        $document = $this->node->ownerDocument;
        \assert(null !== $document);

        $wrapper = (new self($namespace->element($document, $localName)))->import(...$elements);
        $this->node->appendChild($wrapper->node);

        return $this;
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
