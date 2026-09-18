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
    public function attribute(string $name, null|\BackedEnum|bool|\DateTimeImmutable|int|string $value): self
    {
        if (null === $value) {
            return $this;
        }

        $this->node->setAttribute($name, match (true) {
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeImmutable => $this->formatDateTime($value),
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

    private function formatDateTime(\DateTimeImmutable $value): string
    {
        $utc = $value->setTimezone(new \DateTimeZone('UTC'));
        $fraction = rtrim($utc->format('u'), '0');

        return \sprintf('%s%sZ', $utc->format('Y-m-d\TH:i:s'), '' === $fraction ? '' : \sprintf('.%s', $fraction));
    }
}
