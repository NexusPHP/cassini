# Protocol models reference

Namespace: `Nexus\Cassini\Protocol`

The models agree with SAML 2.0 core section 3. Each concrete model is `final readonly`. The constructor parameters are the public properties, in the sequence of the tables.

Each concrete model has these methods. The three abstract classes declare only `toXml()`.

| Method | Description |
|---|---|
| `fromXml(Element $element): self` | Static. Throws `XmlException`. |
| `toXml(DOMNode $parent): DOMElement` | Appends the element to `$parent` as its last child, and returns the element. `$parent` is a `DOMDocument` that has no root element, or a `DOMElement` such as a SOAP body. |

`fromXml()` of a message throws for these conditions:

- The element has a different name.
- `Version` is not `2.0`.
- `ID` is absent or is not an ASCII `NCName`.
- The element has more than one `<saml:Issuer>` child, or more than one `<samlp:Extensions>` child.

`toXml()` of a message declares the `samlp` and `saml` prefixes on the root element.

A property of the type `Element` or `list<Element>` holds content that the schema leaves open. Refer to the [assertion models reference](assertion.md).

## AbstractMessage

The abstract base of all the messages. Core section 3.2.1.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `extensions` | `list<Element>` | `[]` |

`extensions` contains the children of `<samlp:Extensions>`. `toXml()` writes the element only if the list is not empty.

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
| `extensions` | `list<Element>` | `[]` |

## AuthnRequest

`<samlp:AuthnRequest>`, core section 3.4.1. It extends `AbstractMessage`. These properties follow the properties of `AbstractMessage`:

| Property | Type | Default |
|---|---|---|
| `forceAuthn` | `?bool` | `null` |
| `isPassive` | `?bool` | `null` |
| `protocolBinding` | `Binding\|string\|null` | `null` |
| `assertionConsumerServiceIndex` | `?int` | `null` |
| `assertionConsumerServiceUrl` | `?string` | `null` |
| `attributeConsumingServiceIndex` | `?int` | `null` |
| `providerName` | `?string` | `null` |
| `subject` | `?Subject` | `null` |
| `nameIdPolicy` | `?NameIdPolicy` | `null` |
| `conditions` | `?Conditions` | `null` |
| `requestedAuthnContext` | `?RequestedAuthnContext` | `null` |
| `scoping` | `?Scoping` | `null` |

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
| `nameId` | `?NameId` | |
| `baseId` | `?Element` | `null` |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `extensions` | `list<Element>` | `[]` |
| `sessionIndexes` | `list<string>` | `[]` |
| `notOnOrAfter` | `?DateTimeImmutable` | `null` |
| `reason` | `?string` | `null` |

`baseId` is the `<saml:BaseID>` element. A request identifies the principal with `nameId` or with `baseId`.

`fromXml()` throws if the element has a `<saml:EncryptedID>` child. It throws if the element does not have exactly one of `<saml:NameID>` and `<saml:BaseID>`.

## LogoutResponse

`<samlp:LogoutResponse>`, core section 3.7.2. It extends `AbstractStatusResponse` and adds no properties.

## AssertionIdRequest

`<samlp:AssertionIDRequest>`, core section 3.3.1. It extends `AbstractMessage`.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `assertionIdRefs` | `non-empty-list<string>` | |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `extensions` | `list<Element>` | `[]` |

`fromXml()` throws if the element has no `<saml:AssertionIDRef>` child.

## AbstractSubjectQuery

The abstract base of the three queries. It extends `AbstractMessage`. Core section 3.3.2.1.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `subject` | `Subject` | |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `extensions` | `list<Element>` | `[]` |

`fromXml()` of a query throws if the element has no `<saml:Subject>` child.

## AuthnQuery

`<samlp:AuthnQuery>`, core section 3.3.2.2. It extends `AbstractSubjectQuery`. These properties follow the properties of `AbstractSubjectQuery`:

| Property | Type | Default |
|---|---|---|
| `sessionIndex` | `?string` | `null` |
| `requestedAuthnContext` | `?RequestedAuthnContext` | `null` |

## AttributeQuery

`<samlp:AttributeQuery>`, core section 3.3.2.3. It extends `AbstractSubjectQuery`. This property follows the properties of `AbstractSubjectQuery`:

| Property | Type | Default |
|---|---|---|
| `attributes` | `list<Attribute>` | `[]` |

An empty list asks for all the attributes that the authority can give.

## AuthzDecisionQuery

`<samlp:AuthzDecisionQuery>`, core section 3.3.2.4. It extends `AbstractSubjectQuery`.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `subject` | `Subject` | |
| `resource` | `string` | |
| `actions` | `non-empty-list<Action>` | |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `extensions` | `list<Element>` | `[]` |
| `evidence` | `?Evidence` | `null` |

`fromXml()` throws if `Resource` is absent, or if the element has no `<saml:Action>` child.

## ArtifactResolve

`<samlp:ArtifactResolve>`, core section 3.5.1. It extends `AbstractMessage`.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `artifact` | `string` | |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `extensions` | `list<Element>` | `[]` |

`artifact` is the base64 text of `<samlp:Artifact>`. The model does not decode it.

## ArtifactResponse

`<samlp:ArtifactResponse>`, core section 3.5.2. It extends `AbstractStatusResponse`. This property follows the properties of `AbstractStatusResponse`:

| Property | Type | Default |
|---|---|---|
| `message` | `?Element` | `null` |

`message` is the protocol message that the artifact refers to. It is the child that is not `<saml:Issuer>`, `<ds:Signature>`, `<samlp:Extensions>` or `<samlp:Status>`. Verify its signature if it has one, then read it with the `fromXml()` of its model. `toXml()` copies the message with its prefixes, thus its signature stays valid.

`fromXml()` throws if the element has more than one such child, or if that child does not follow `<samlp:Status>` directly.

## ManageNameIdRequest

`<samlp:ManageNameIDRequest>`, core section 3.6.1. It extends `AbstractMessage`.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `nameId` | `NameId` | |
| `newId` | `?string` | |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `extensions` | `list<Element>` | `[]` |

`newId` is the new identifier. If `newId` is `null`, the request terminates the use of the identifier, and `toXml()` writes `<samlp:Terminate>`. The parameter has no default value.

`fromXml()` throws for these conditions:

- The element has a `<saml:EncryptedID>` or a `<samlp:NewEncryptedID>` child.
- The element does not have exactly one of `<samlp:NewID>` and `<samlp:Terminate>`.

## ManageNameIdResponse

`<samlp:ManageNameIDResponse>`, core section 3.6.2. It extends `AbstractStatusResponse` and adds no properties.

## NameIdMappingRequest

`<samlp:NameIDMappingRequest>`, core section 3.8.1. It extends `AbstractMessage`.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `nameId` | `?NameId` | |
| `nameIdPolicy` | `NameIdPolicy` | |
| `baseId` | `?Element` | `null` |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `extensions` | `list<Element>` | `[]` |

`fromXml()` throws if the element has a `<saml:EncryptedID>` child. It throws if the element does not have exactly one of `<saml:NameID>` and `<saml:BaseID>`.

## NameIdMappingResponse

`<samlp:NameIDMappingResponse>`, core section 3.8.2. It extends `AbstractStatusResponse`.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `status` | `Status` | |
| `nameId` | `NameId` | |
| `inResponseTo` | `?string` | `null` |
| `issuer` | `?NameId` | `null` |
| `destination` | `?string` | `null` |
| `consent` | `Consent\|string\|null` | `null` |
| `extensions` | `list<Element>` | `[]` |

`fromXml()` throws if the element has a `<saml:EncryptedID>` child, or no `<saml:NameID>` child.

## Status

`<samlp:Status>`, core section 3.2.2.1.

| Property | Type | Default |
|---|---|---|
| `code` | `StatusCode` | `StatusCode::Success` |
| `subCodes` | `list<StatusCode\|string>` | `[]` |
| `message` | `?string` | `null` |
| `details` | `list<Element>` | `[]` |

`code` is the top-level `<samlp:StatusCode>`. `subCodes` contains the codes below it. Each item is the code inside the item before it, and the first item is the second-level code. `details` contains the children of `<samlp:StatusDetail>`.

`fromXml()` throws if the top-level value is not one of the four top-level codes. It permits an empty `<samlp:StatusMessage>`. It does not keep a `<samlp:StatusDetail>` that has no child element.

## Scoping

`<samlp:Scoping>`, core section 3.4.1.2.

| Property | Type | Default |
|---|---|---|
| `proxyCount` | `?int` | `null` |
| `idpList` | `?IdpList` | `null` |
| `requesterIds` | `list<string>` | `[]` |

## IdpList

`<samlp:IDPList>`, core section 3.4.1.3.

| Property | Type | Default |
|---|---|---|
| `entries` | `non-empty-list<IdpEntry>` | |
| `getComplete` | `?string` | `null` |

`fromXml()` throws if the element has no `<samlp:IDPEntry>` child.

## IdpEntry

`<samlp:IDPEntry>`, core section 3.4.1.3.1.

| Property | Type | Default |
|---|---|---|
| `providerId` | `string` | |
| `name` | `?string` | `null` |
| `location` | `?string` | `null` |

`location` is the `Loc` attribute.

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

### Binding

Bindings section 3. Each URI starts with `urn:oasis:names:tc:SAML:2.0:bindings:`.

| Case | Last part of the URI |
|---|---|
| `Soap` | `SOAP` |
| `Paos` | `PAOS` |
| `HttpRedirect` | `HTTP-Redirect` |
| `HttpPost` | `HTTP-POST` |
| `HttpArtifact` | `HTTP-Artifact` |
| `Uri` | `URI` |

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
