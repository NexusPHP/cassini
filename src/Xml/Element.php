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
 */
final readonly class Element
{
    public const array RESERVED_ATTRIBUTE_NAMESPACES = [
        XmlNamespace::Xml->value,
        XmlNamespace::Xmlns->value,
        XmlNamespace::SchemaInstance->value,
    ];

    /**
     * Pattern of an ASCII `xs:NCName`.
     */
    public const string NCNAME_PATTERN = '/\A[A-Za-z_][A-Za-z0-9._-]*\z/';

    private const string UTC_DATE_TIME_PATTERN = <<<'REGEX'
        /\A
            \d{4} - (?:0[1-9]|1[0-2]) - (?:0[1-9]|[12]\d|3[01])
            T
            (?:[01]\d|2[0-3]) : [0-5]\d : [0-5]\d (?:\.\d+)?
            Z
        \z/x
        REGEX;
    private const string NON_NEGATIVE_INTEGER_PATTERN = '/\A\d{1,9}\z/';
    private const string DURATION_PATTERN = <<<'REGEX'
        /\A
            (?<sign>-)?
            (?<period>
                P (?=\d|T\d)
                (?:\d{1,9}Y)? (?:\d{1,9}M)? (?:\d{1,9}D)?
                (?:
                    T (?=\d)
                    (?:\d{1,9}H)? (?:\d{1,9}M)? (?:\d{1,9}(?<fraction>\.\d+)?S)?
                )?
            )
        \z/x
        REGEX;
    private const string LANGUAGE_PATTERN = '/\A[A-Za-z]{1,8}(?:-[A-Za-z0-9]{1,8})*\z/';

    public function __construct(public \DOMElement $node)
    {
    }

    public function is(XmlNamespace $namespace, string $localName): bool
    {
        return $this->matches($this->node, $namespace, $localName);
    }

    /**
     * @throws XmlException
     */
    public function requireName(XmlNamespace $namespace, string $localName): void
    {
        if (! $this->is($namespace, $localName)) {
            throw new XmlException(\sprintf(
                'Expected a <%s> element, got <%s>.',
                $namespace->qualify($localName),
                $this->node->nodeName,
            ));
        }
    }

    /**
     * @throws XmlException
     */
    public function forbidChild(XmlNamespace $namespace, string $localName, string $reason): void
    {
        if ($this->child($namespace, $localName) instanceof self) {
            throw new XmlException(\sprintf(
                'Child <%s> of <%s> %s.',
                $namespace->qualify($localName),
                $this->node->nodeName,
                $reason,
            ));
        }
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

    /**
     * @return non-empty-list<self>
     *
     * @throws XmlException
     */
    public function requireChildren(XmlNamespace $namespace, string $localName): array
    {
        $children = $this->children($namespace, $localName);

        if ([] === $children) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold at least one <%s>.',
                $this->node->nodeName,
                $namespace->qualify($localName),
            ));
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
     * Returns the only matching child, or null when there is none.
     *
     * @throws XmlException
     */
    public function singleChild(XmlNamespace $namespace, string $localName): ?self
    {
        $children = $this->children($namespace, $localName);

        if (\count($children) > 1) {
            throw new XmlException(\sprintf(
                'Element <%s> has more than one <%s> child.',
                $this->node->nodeName,
                $namespace->qualify($localName),
            ));
        }

        return $children[0] ?? null;
    }

    /**
     * @throws XmlException
     */
    public function requireChild(XmlNamespace $namespace, string $localName): self
    {
        return $this->singleChild($namespace, $localName) ?? throw new XmlException(\sprintf(
            'Element <%s> is missing the required <%s> child.',
            $this->node->nodeName,
            $namespace->qualify($localName),
        ));
    }

    /**
     * @return list<self>
     */
    public function childElements(): array
    {
        $children = [];

        foreach ($this->node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $children[] = new self($child);
            }
        }

        return $children;
    }

    public function attribute(string $name): ?string
    {
        return $this->node->hasAttribute($name) ? $this->node->getAttribute($name) : null;
    }

    /**
     * Returns the attributes of other namespaces, keyed by `{namespace}localName`.
     *
     * @return array<string, string>
     */
    public function otherAttributes(): array
    {
        $attributes = [];

        foreach ($this->node->attributes as $attribute) {
            $namespace = $attribute->namespaceURI;

            if (
                null !== $namespace
                && $namespace !== $this->node->namespaceURI
                && ! \in_array($namespace, self::RESERVED_ATTRIBUTE_NAMESPACES, true)
            ) {
                $attributes[\sprintf('{%s}%s', $namespace, $attribute->localName)] = (string) $attribute->nodeValue;
            }
        }

        return $attributes;
    }

    /**
     * @throws XmlException
     */
    public function requireAttribute(string $name): string
    {
        return $this->attribute($name) ?? throw new XmlException(\sprintf(
            'Element <%s> is missing the required "%s" attribute.',
            $this->node->nodeName,
            $name,
        ));
    }

    /**
     * Returns the enum case the attribute value names, or the value itself when the enum does not define it.
     *
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return null|string|T
     */
    public function enumAttribute(string $name, string $enum): null|\BackedEnum|string
    {
        $value = $this->attribute($name);

        return null === $value ? null : $enum::tryFrom($value) ?? $value;
    }

    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return string|T
     *
     * @throws XmlException
     */
    public function requireEnumAttribute(string $name, string $enum): \BackedEnum|string
    {
        $value = $this->requireAttribute($name);

        return $enum::tryFrom($value) ?? $value;
    }

    /**
     * Returns the attribute value after checking it is an ASCII `NCName`.
     *
     * @throws XmlException
     */
    public function requireNcNameAttribute(string $name): string
    {
        $value = $this->attribute($name) ?? '';

        if (preg_match(self::NCNAME_PATTERN, $value) !== 1) {
            throw new XmlException(\sprintf(
                'Element <%s> lacks a valid "%s" identifier attribute.',
                $this->node->nodeName,
                $name,
            ));
        }

        return $value;
    }

    /**
     * Returns the `xs:ID` attribute value after checking it is an ASCII `NCName`
     * carried by no other element of the document.
     *
     * @throws XmlException
     */
    public function requireIdentifier(string $name = 'ID'): string
    {
        $id = $this->requireNcNameAttribute($name);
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
     * @throws XmlException
     */
    public function dateTimeAttribute(string $name): ?\DateTimeImmutable
    {
        $value = $this->attribute($name);

        return null === $value ? null : $this->parseUtcDateTime($name, $value);
    }

    /**
     * @throws XmlException
     */
    public function requireDateTimeAttribute(string $name): \DateTimeImmutable
    {
        return $this->parseUtcDateTime($name, $this->requireAttribute($name));
    }

    /**
     * @throws XmlException
     */
    public function booleanAttribute(string $name): ?bool
    {
        return match ($this->attribute($name)) {
            null => null,
            'true', '1' => true,
            'false', '0' => false,
            default => throw new XmlException(\sprintf(
                'Attribute "%s" of <%s> is not a valid boolean.',
                $name,
                $this->node->nodeName,
            )),
        };
    }

    /**
     * @return ?int<0, max>
     *
     * @throws XmlException
     */
    public function integerAttribute(string $name): ?int
    {
        $value = $this->attribute($name);

        return null === $value ? null : $this->parseNonNegativeInteger($name, $value);
    }

    /**
     * @return int<0, max>
     *
     * @throws XmlException
     */
    public function requireIntegerAttribute(string $name): int
    {
        return $this->parseNonNegativeInteger($name, $this->requireAttribute($name));
    }

    /**
     * Returns the white space separated items of an `xs:list` attribute, or none when it is absent.
     *
     * @return list<string>
     */
    public function listAttribute(string $name): array
    {
        $items = preg_split('/\s+/', $this->attribute($name) ?? '', -1, \PREG_SPLIT_NO_EMPTY);
        \assert(\is_array($items));

        return $items;
    }

    /**
     * Returns the `xs:duration` attribute, with a negative value inverted and the fraction of a second in `f`.
     *
     * @throws XmlException
     */
    public function durationAttribute(string $name): ?\DateInterval
    {
        $value = $this->attribute($name);

        if (null === $value) {
            return null;
        }

        if (preg_match(self::DURATION_PATTERN, $value, $matches, \PREG_UNMATCHED_AS_NULL) !== 1) {
            throw new XmlException(\sprintf(
                'Attribute "%s" of <%s> is not a valid duration.',
                $name,
                $this->node->nodeName,
            ));
        }

        $interval = new \DateInterval(str_replace($matches['fraction'] ?? '', '', $matches['period']));
        $interval->invert = null === $matches['sign'] ? 0 : 1;
        $interval->f = (float) \sprintf('0%s', $matches['fraction'] ?? '');

        return $interval;
    }

    /**
     * Returns the text content, which must not contain child elements.
     *
     * @throws XmlException
     */
    public function text(): string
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

        return implode('', $parts);
    }

    /**
     * Returns the text content after checking it holds a character other than white space.
     *
     * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §1.3.1
     *
     * @throws XmlException
     */
    public function requireText(): string
    {
        $text = $this->text();

        if (trim($text) === '') {
            throw new XmlException(\sprintf('Element <%s> must not be empty.', $this->node->nodeName));
        }

        return $text;
    }

    /**
     * @return list<string>
     *
     * @throws XmlException
     */
    public function texts(XmlNamespace $namespace, string $localName): array
    {
        return array_map(
            static fn(self $child): string => $child->requireText(),
            $this->children($namespace, $localName),
        );
    }

    /**
     * Returns the text of each matching child as the enum case it names, or as itself when the enum does not define it.
     *
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return list<string|T>
     *
     * @throws XmlException
     */
    public function enumTexts(XmlNamespace $namespace, string $localName, string $enum): array
    {
        return array_map(
            static fn(string $text): \BackedEnum|string => $enum::tryFrom($text) ?? $text,
            $this->texts($namespace, $localName),
        );
    }

    /**
     * @return non-empty-list<string>
     *
     * @throws XmlException
     */
    public function requireTexts(XmlNamespace $namespace, string $localName): array
    {
        return array_map(
            static fn(self $child): string => $child->requireText(),
            $this->requireChildren($namespace, $localName),
        );
    }

    /**
     * Returns the text of each matching child keyed by its `xml:lang`, where a later child replaces an earlier one
     * and a child without a valid language tag is keyed by the empty string.
     *
     * @return array<string, string>
     *
     * @throws XmlException
     */
    public function localizedTexts(XmlNamespace $namespace, string $localName): array
    {
        $texts = [];

        foreach ($this->children($namespace, $localName) as $child) {
            $language = $child->node->getAttributeNS(XmlNamespace::Xml->value, 'lang');
            $texts[preg_match(self::LANGUAGE_PATTERN, $language) === 1 ? $language : ''] = $child->text();
        }

        return $texts;
    }

    /**
     * Returns the text as a non-negative integer, where the white space around it is not significant.
     *
     * @throws XmlException
     */
    public function integer(): int
    {
        $text = trim($this->text(), " \t\r\n");

        if (preg_match(self::NON_NEGATIVE_INTEGER_PATTERN, $text) !== 1) {
            throw new XmlException(\sprintf(
                'Element <%s> does not contain a valid non-negative integer.',
                $this->node->nodeName,
            ));
        }

        return (int) $text;
    }

    /**
     * @throws XmlException
     */
    public function base64(): string
    {
        $decoded = base64_decode(preg_replace('/\s+/', '', $this->text()) ?? '', true);

        if (false === $decoded || '' === $decoded) {
            throw new XmlException(\sprintf(
                'Element <%s> does not contain valid base64 content.',
                $this->node->nodeName,
            ));
        }

        return $decoded;
    }

    /**
     * @throws XmlException
     */
    public function document(): \DOMDocument
    {
        return $this->node->ownerDocument ?? throw new XmlException(\sprintf(
            'Element <%s> is not attached to a document.',
            $this->node->nodeName,
        ));
    }

    /**
     * @return int<0, max>
     *
     * @throws XmlException
     */
    private function parseNonNegativeInteger(string $name, string $value): int
    {
        if (preg_match(self::NON_NEGATIVE_INTEGER_PATTERN, $value) !== 1) {
            throw new XmlException(\sprintf(
                'Attribute "%s" of <%s> is not a valid non-negative integer.',
                $name,
                $this->node->nodeName,
            ));
        }

        $integer = (int) $value;
        \assert($integer >= 0);

        return $integer;
    }

    /**
     * @throws XmlException
     */
    private function parseUtcDateTime(string $name, string $value): \DateTimeImmutable
    {
        if (preg_match(self::UTC_DATE_TIME_PATTERN, $value) === 1) {
            $instant = new \DateTimeImmutable($value);

            if ($instant->format('Y-m-d\TH:i:s') === substr($value, 0, 19)) {
                return $instant;
            }
        }

        throw new XmlException(\sprintf(
            'Attribute "%s" of <%s> is not a valid UTC dateTime.',
            $name,
            $this->node->nodeName,
        ));
    }

    private function matches(\DOMElement $node, XmlNamespace $namespace, string $localName): bool
    {
        return $node->namespaceURI === $namespace->value && $node->localName === $localName;
    }
}
