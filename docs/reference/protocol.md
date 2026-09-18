# Protocol models reference

Namespace: `Nexus\Cassini\Protocol`

The models agree with SAML 2.0 core section 3. Each concrete model is `final readonly`. The constructor parameters are the public properties, in the sequence of the tables.

Each concrete model has these methods. The two abstract classes declare only `toXml()`.

| Method | Description |
|---|---|
| `fromXml(Element $element): self` | Static. Throws `XmlException`. |
| `toXml(DOMDocument $document): DOMElement` | Makes an element that is not attached. |

`fromXml()` of a message throws for these conditions:

- The element has a different name.
- `Version` is not `2.0`.
- `ID` is absent or is not an ASCII `NCName`.
- The element has more than one `<saml:Issuer>` child.

`toXml()` of a message declares the `samlp` and `saml` prefixes on the root element.

## AbstractMessage

The abstract base of all the messages. Core section 3.2.1.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |

## AbstractStatusResponse

The abstract base of the response messages. It extends `AbstractMessage`. Core section 3.2.2.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `status` | `Status` | |
| `inResponseTo` | `?string` | `null` |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |

## AuthnRequest

`<samlp:AuthnRequest>`, core section 3.4.1. It extends `AbstractMessage`. These properties follow the properties of `AbstractMessage`:

| Property | Type | Default |
|---|---|---|
| `forceAuthn` | `?bool` | `null` |
| `isPassive` | `?bool` | `null` |
| `protocolBinding` | `?string` | `null` |
| `assertionConsumerServiceIndex` | `?int` | `null` |
| `assertionConsumerServiceUrl` | `?string` | `null` |
| `attributeConsumingServiceIndex` | `?int` | `null` |
| `providerName` | `?string` | `null` |
| `subject` | `?Subject` | `null` |
| `nameIdPolicy` | `?NameIdPolicy` | `null` |
| `conditions` | `?Conditions` | `null` |
| `requestedAuthnContext` | `?RequestedAuthnContext` | `null` |

## Response

`<samlp:Response>`, core section 3.3.3. It extends `AbstractStatusResponse`. This property follows the properties of `AbstractStatusResponse`:

| Property | Type | Default |
|---|---|---|
| `assertions` | `list<Assertion>` | `[]` |

`fromXml()` throws if the element has a `<saml:EncryptedAssertion>` child.

## LogoutRequest

`<samlp:LogoutRequest>`, core section 3.7.1. It extends `AbstractMessage`.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `nameId` | `NameId` | |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `sessionIndexes` | `list<string>` | `[]` |
| `notOnOrAfter` | `?DateTimeImmutable` | `null` |
| `reason` | `?string` | `null` |

`fromXml()` throws if the element has a `<saml:EncryptedID>` child.

## LogoutResponse

`<samlp:LogoutResponse>`, core section 3.7.2. It extends `AbstractStatusResponse` and adds no properties.

## Status

`<samlp:Status>`, core section 3.2.2.1.

| Property | Type | Default |
|---|---|---|
| `code` | `StatusCode` | `StatusCode::Success` |
| `subCode` | `StatusCode\|string\|null` | `null` |
| `message` | `?string` | `null` |

`code` is the top-level `<samlp:StatusCode>`. `subCode` is the `<samlp:StatusCode>` inside it. `fromXml()` throws if the top-level value is not one of the four top-level codes. The model does not keep `<samlp:StatusDetail>` or a third level of status codes.

## NameIdPolicy

`<samlp:NameIDPolicy>`, core section 3.4.1.1.

| Property | Type | Default |
|---|---|---|
| `format` | `NameIdFormat\|string\|null` | `null` |
| `spNameQualifier` | `?string` | `null` |
| `allowCreate` | `?bool` | `null` |

## RequestedAuthnContext

`<samlp:RequestedAuthnContext>`, core section 3.3.2.2.1.

| Property | Type | Default |
|---|---|---|
| `classRefs` | `list<AuthnContextClass\|string>` | `[]` |
| `declRefs` | `list<string>` | `[]` |
| `comparison` | `?AuthnContextComparison` | `null` |

The schema permits class references or declaration references, but not the two together. `fromXml()` throws if the element has the two kinds, or no reference. It throws if `Comparison` is not a case of `AuthnContextComparison`.

## Enums

### StatusCode

Core section 3.2.2.2. Each URI starts with `urn:oasis:names:tc:SAML:2.0:status:`. The case name is the last part of the URI, with these differences: `InvalidNameIdPolicy` is `InvalidNameIDPolicy`, `NoAvailableIdp` is `NoAvailableIDP`, and `NoSupportedIdp` is `NoSupportedIDP`.

Top-level cases: `Success`, `Requester`, `Responder`, `VersionMismatch`. `isTopLevel(): bool` is `true` for these cases only.

Second-level cases: `AuthnFailed`, `InvalidAttrNameOrValue`, `InvalidNameIdPolicy`, `NoAuthnContext`, `NoAvailableIdp`, `NoPassive`, `NoSupportedIdp`, `PartialLogout`, `ProxyCountExceeded`, `RequestDenied`, `RequestUnsupported`, `RequestVersionDeprecated`, `RequestVersionTooHigh`, `RequestVersionTooLow`, `ResourceNotRecognized`, `TooManyResponses`, `UnknownAttrProfile`, `UnknownPrincipal`, `UnsupportedBinding`.

### Consent

Core section 8.4. Each URI starts with `urn:oasis:names:tc:SAML:2.0:consent:`.

| Case | Last part of the URI |
|---|---|
| `Unspecified` | `unspecified` |
| `Obtained` | `obtained` |
| `Prior` | `prior` |
| `CurrentImplicit` | `current-implicit` |
| `CurrentExplicit` | `current-explicit` |
| `Unavailable` | `unavailable` |
| `Inapplicable` | `inapplicable` |

### AuthnContextComparison

Cases: `Exact`, `Minimum`, `Maximum`, `Better`. The values are the lowercase names.
