# XML reference

Namespace: `Nexus\Cassini\Xml`

## DocumentLoader

Parses XML that is not trusted.

| Member | Description |
|---|---|
| `__construct(int $maxBytes = 4194304)` | Sets the maximum input size in bytes. |
| `load(string $xml): DOMDocument` | Parses the XML. Throws `XmlException`. |

`load()` rejects these inputs:

- Input that is empty or larger than `$maxBytes`
- XML that is not well-formed
- XML that has a namespace error
- A document that has a document type declaration

The parser does not use the network. It changes CDATA sections into text nodes.

## Element

A `final readonly` view of a `DOMElement`. The `node` property is the `DOMElement`.

| Method | Returns | Description |
|---|---|---|
| `is(XmlNamespace $namespace, string $localName)` | `bool` | Compares the namespace and the local name. |
| `requireName(XmlNamespace $namespace, string $localName)` | `void` | Throws if `is()` is `false`. |
| `children(XmlNamespace $namespace, string $localName)` | `list<Element>` | The direct children that agree. |
| `requireChildren(XmlNamespace $namespace, string $localName)` | `non-empty-list<Element>` | The direct children that agree. Throws if there is none. |
| `child(XmlNamespace $namespace, string $localName)` | `?Element` | The first direct child that agrees. |
| `singleChild(XmlNamespace $namespace, string $localName)` | `?Element` | The only direct child that agrees. Throws if there is more than one. |
| `requireChild(XmlNamespace $namespace, string $localName)` | `Element` | The only direct child that agrees. Throws if there is none, or more than one. |
| `childElements()` | `list<Element>` | All the direct child elements. |
| `forbidChild(XmlNamespace $namespace, string $localName, string $reason)` | `void` | Throws if a direct child agrees. The message contains `$reason`. |
| `attribute(string $name)` | `?string` | `null` if the attribute is absent. |
| `otherAttributes()` | `array<string, string>` | The attributes of other namespaces, with `{namespace}localName` as the key. It does not include the attributes of the namespace of the element, or of the `xml`, `xmlns` and `xsi` namespaces. |
| `requireAttribute(string $name)` | `string` | Throws if the attribute is absent. |
| `enumAttribute(string $name, string $enum)` | `BackedEnum\|string\|null` | The case of `$enum` that has the attribute value. If no case has the value, the value. |
| `requireEnumAttribute(string $name, string $enum)` | `BackedEnum\|string` | The same as `enumAttribute()`. Throws if the attribute is absent. |
| `requireNcNameAttribute(string $name)` | `string` | Throws if the attribute is absent or is not an ASCII `NCName`. |
| `requireIdentifier(string $name = 'ID')` | `string` | The identifier. Throws if it is not an ASCII `NCName`, or if it is not unique in the document. |
| `dateTimeAttribute(string $name)` | `?DateTimeImmutable` | Accepts only UTC values that end with `Z`. Throws for other values. |
| `requireDateTimeAttribute(string $name)` | `DateTimeImmutable` | Throws if the attribute is absent. |
| `booleanAttribute(string $name)` | `?bool` | Accepts `true`, `false`, `1` and `0`. |
| `integerAttribute(string $name)` | `?int` | Accepts one to nine decimal digits. |
| `requireIntegerAttribute(string $name)` | `int` | Throws if the attribute is absent. |
| `durationAttribute(string $name)` | `?DateInterval` | Accepts an `xs:duration` value. A negative value sets `invert`. A fraction of a second goes into `f`. Each component has a maximum of nine digits. |
| `listAttribute(string $name)` | `list<string>` | The items of an `xs:list` value, which white space separates. Empty if the attribute is absent. |
| `text()` | `string` | The text, with its white space. Ignores comments. Throws if the element has child elements. |
| `requireText()` | `string` | `text()`. Throws if the text has only white space (core section 1.3.1). |
| `texts(XmlNamespace $namespace, string $localName)` | `list<string>` | `requireText()` of each child that agrees. |
| `requireTexts(XmlNamespace $namespace, string $localName)` | `non-empty-list<string>` | The same as `texts()`. Throws if no child agrees. |
| `enumTexts(XmlNamespace $namespace, string $localName, string $enum)` | `list<BackedEnum\|string>` | The same as `texts()`, with each text as the case of `$enum` that has that value. If no case has the value, the text. |
| `integer()` | `int` | The text as an integer of one to nine digits. Ignores the white space around the digits. Throws for other text. |
| `localizedTexts(XmlNamespace $namespace, string $localName)` | `array<string, string>` | `text()` of each child that agrees, with its `xml:lang` as the key. The key is the empty string if `xml:lang` is absent or is not a valid language tag. A later child replaces an earlier child that has the same key. |
| `base64()` | `string` | The decoded text. Throws if the text is empty or not base64. |
| `document()` | `DOMDocument` | Throws if the element has no document. |

All the exceptions are `XmlException`.

## ElementBuilder

A `final readonly` writer for a `DOMElement`. The `node` property is the `DOMElement`. Each method returns the builder.

The builder writes into an element that is attached to its parent. Make the parent first, then its children. Refer to [Why the models write from the top down](../explanation/message-models.md#why-the-models-write-from-the-top-down).

| Method | Description |
|---|---|
| `appendTo(DOMNode $parent, XmlNamespace $namespace, string $localName, string $text = '')` | Static. Makes the element as the last child of `$parent` and returns a builder for it. `$parent` is a `DOMDocument` or a `DOMElement`. |
| `attribute(string $name, $value)` | Sets the attribute. Does nothing if the value is `null`. |
| `text(XmlNamespace $namespace, string $localName, BackedEnum\|string\|null $value)` | Appends one text element. Does nothing if the value is `null`. For a `BackedEnum`, the text is the value of the case. |
| `texts(XmlNamespace $namespace, string $localName, BackedEnum\|string ...$values)` | Appends one text element for each value. |
| `localizedTexts(XmlNamespace $namespace, string $localName, array $texts)` | Appends one text element for each entry. The key is the `xml:lang` value. |
| `otherAttributes(array $attributes)` | Sets one attribute for each entry. The key has the form `{namespace}localName`. Uses the prefix that is in scope for the namespace. If there is none, it makes a prefix from the namespace, such as `ns8cf3cb13`. Ignores a key that has a different form, a local name that is not an `NCName`, the namespace of the element, and the `xml`, `xmlns` and `xsi` namespaces. |
| `import(?Element $element)` | Appends a copy of the element and of all its content. Does nothing if the element is `null`. The element can be from a different document. The copy keeps its names, its prefixes and its namespace declarations. If the copy cannot resolve the prefix of an `xsi:type` value, `import()` declares that prefix on the element that has the `xsi:type`. |
| `importAll(Element ...$elements)` | Appends a copy of each element, as `import()` does. |
| `wrap(XmlNamespace $namespace, string $localName, Element ...$elements)` | Appends one element that contains a copy of each element. Does nothing if there is no element. |

`attribute()` writes each type as follows:

| Type | Output |
|---|---|
| `string` | The string |
| `int` | Decimal digits |
| `bool` | `true` or `false` |
| `BackedEnum` | The value of the case |
| `DateTimeImmutable` | UTC, in the form `2026-09-15T12:00:00Z`. The output has a fraction of a second only if the fraction is not zero, without zeros at the end: `12:00:00.25Z`. |
| `DateInterval` | An `xs:duration` value without the components that are zero, such as `PT6H`. An empty interval is `PT0S`. An inverted interval starts with `-`. The output has the fraction of a second to the microsecond, such as `PT1.5S`. |

## XmlNamespace

An enum of namespace URIs.

| Case | Prefix | URI |
|---|---|---|
| `Assertion` | `saml` | `urn:oasis:names:tc:SAML:2.0:assertion` |
| `Protocol` | `samlp` | `urn:oasis:names:tc:SAML:2.0:protocol` |
| `Metadata` | `md` | `urn:oasis:names:tc:SAML:2.0:metadata` |
| `Signature` | `ds` | `http://www.w3.org/2000/09/xmldsig#` |
| `Encryption` | `xenc` | `http://www.w3.org/2001/04/xmlenc#` |
| `Encryption11` | `xenc11` | `http://www.w3.org/2009/xmlenc11#` |
| `ExclusiveCanonicalization` | `ec` | `http://www.w3.org/2001/10/xml-exc-c14n#` |
| `Schema` | `xs` | `http://www.w3.org/2001/XMLSchema` |
| `SchemaInstance` | `xsi` | `http://www.w3.org/2001/XMLSchema-instance` |
| `Xml` | `xml` | `http://www.w3.org/XML/1998/namespace` |
| `Xmlns` | `xmlns` | `http://www.w3.org/2000/xmlns/` |
| `Soap` | `SOAP-ENV` | `http://schemas.xmlsoap.org/soap/envelope/` |

| Method | Description |
|---|---|
| `prefix(): string` | The prefix from the table. |
| `qualify(string $localName): string` | The prefix, a colon, and the local name. |
| `element(DOMDocument $document, string $localName, string $text = ''): DOMElement` | Makes an element with the prefix. The element is not attached. |

## CanonicalizationMethod

An enum of canonicalization algorithms.

| Case | URI |
|---|---|
| `Exclusive` | `http://www.w3.org/2001/10/xml-exc-c14n#` |
| `ExclusiveWithComments` | `http://www.w3.org/2001/10/xml-exc-c14n#WithComments` |
| `Inclusive` | `http://www.w3.org/TR/2001/REC-xml-c14n-20010315` |
| `InclusiveWithComments` | `http://www.w3.org/TR/2001/REC-xml-c14n-20010315#WithComments` |

| Method | Description |
|---|---|
| `isExclusive(): bool` | |
| `withComments(): bool` | |
| `canonicalize(DOMNode $node, array $inclusivePrefixes = []): string` | Throws `XmlException` if the node is not in a document. |
