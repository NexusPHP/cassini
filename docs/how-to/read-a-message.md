# Read a message

Each model has a static `fromXml()` method. The method reads an `Element` and returns the model.

Warning: `fromXml()` does not verify signatures and does not examine validity periods or audiences. Verify the signature first.

## Read a response

1. Load the XML with `DocumentLoader`.
2. Verify the signature. Refer to [Verify a signature](verify-a-signature.md).
3. Decrypt each encrypted element and replace its container. Refer to [Decrypt an element](decrypt-an-element.md).
4. Call `fromXml()`.

```php
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Protocol\StatusCode;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;

$root = (new DocumentLoader())->load($xml)->documentElement;

// Verify and decrypt here.

$response = Response::fromXml(new Element($root));

if (StatusCode::Success !== $response->status->code) {
    // The identity provider refused the request.
}

$assertion = $response->assertions[0];
$nameId = $assertion->subject?->nameId;
```

If an encrypted element stays in the message, `fromXml()` throws `XmlException`.

## Read the attributes

```php
foreach ($assertion->attributeStatements as $statement) {
    foreach ($statement->attributes as $attribute) {
        $attribute->name;
        $attribute->values;
    }
}
```

Each value is one of these types:

| Type | Meaning |
|---|---|
| `string` | The text of the value |
| `null` | The value has `xsi:nil="true"` |
| `Element` | The `<saml:AttributeValue>` element, when the value contains child elements |

## Compare an identifier

A property that holds a URI contains an enum case when SAML defines the URI. If SAML does not define the URI, the property contains the string.

```php
use Nexus\Cassini\Assertion\NameIdFormat;

if (NameIdFormat::Persistent === $nameId->format) {
    // ...
}

if ('urn:example:nameid-format:employee-number' === $nameId->format) {
    // ...
}
```

## Read other messages

```php
use Nexus\Cassini\Protocol\AuthnRequest;
use Nexus\Cassini\Protocol\LogoutRequest;
use Nexus\Cassini\Protocol\LogoutResponse;

$request = AuthnRequest::fromXml($element);
$logoutRequest = LogoutRequest::fromXml($element);
$logoutResponse = LogoutResponse::fromXml($element);
```

Each method throws `XmlException` if the element is a different message.

To find the type of a message before you read it, use `Element::is()`:

```php
use Nexus\Cassini\Xml\XmlNamespace;

if ($element->is(XmlNamespace::Protocol, 'LogoutRequest')) {
    $logoutRequest = LogoutRequest::fromXml($element);
}
```

## Errors

`fromXml()` throws `XmlException` for these conditions:

- The element has a different name.
- The `Version` attribute is not `2.0`.
- The `ID` attribute is absent or is not an ASCII `NCName`.
- A necessary attribute or child is absent.
- A child that the schema permits only one time occurs more than one time, for example two `<saml:Conditions>` elements.
- A date is not a UTC `xs:dateTime` value, such as `2026-09-15T12:00:00Z`.
- A boolean or integer attribute is not valid.
- An element that must contain only text contains child elements.
- A name identifier, an audience or a different string value has only white space.
- The top-level status code is not one of the four top-level codes.
- `<saml:Conditions>` contains a condition that the library does not understand.
- `<saml:SubjectConfirmationData>` contains child elements, such as `<ds:KeyInfo>`.
- `<saml:AuthnContext>` contains an inline `<saml:AuthnContextDecl>`, or no reference.
- `<samlp:RequestedAuthnContext>` contains class references and declaration references together, or no reference.

`fromXml()` keeps the white space of text values. It does not remove the white space at the start or the end of a name identifier or an attribute value.

Refer to the [assertion reference](../reference/assertion.md) and the [protocol reference](../reference/protocol.md).
