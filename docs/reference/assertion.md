# Assertion models reference

Namespace: `Nexus\Cassini\Assertion`

The models agree with SAML 2.0 core section 2. Each model is `final readonly`. The constructor parameters are the public properties, in the sequence of the tables.

Each model has these methods:

| Method | Description |
|---|---|
| `fromXml(Element $element): self` | Static. Throws `XmlException`. |
| `toXml(DOMDocument $document): DOMElement` | Makes an element that is not attached. |

A type such as `NameIdFormat\|string` contains the enum case if SAML defines the URI. If not, it contains the string.

`fromXml()` throws if a child that the schema permits only one time occurs more than one time. It throws if an element that holds a string or a URI has only white space. It keeps the white space of text values.

## Assertion

`<saml:Assertion>`, core section 2.3.3.

| Property | Type | Default |
|---|---|---|
| `id` | `string` | |
| `issueInstant` | `DateTimeImmutable` | |
| `issuer` | `NameId` | |
| `subject` | `?Subject` | `null` |
| `conditions` | `?Conditions` | `null` |
| `authnStatements` | `list<AuthnStatement>` | `[]` |
| `attributeStatements` | `list<AttributeStatement>` | `[]` |

`fromXml()` throws for these conditions:

- The element is not `<saml:Assertion>`.
- `Version` is not `2.0`.
- `ID` is absent or is not an ASCII `NCName`.

`toXml()` writes the authentication statements before the attribute statements. `Assertion::VERSION` is `2.0`.

## NameId

`<saml:NameID>` and `<saml:Issuer>`, core section 2.2.3.

| Property | Type | Default |
|---|---|---|
| `value` | `string` | |
| `format` | `NameIdFormat\|string\|null` | `null` |
| `nameQualifier` | `?string` | `null` |
| `spNameQualifier` | `?string` | `null` |
| `spProvidedId` | `?string` | `null` |

`toXml(DOMDocument $document, string $localName = 'NameID')` has a second parameter. Use `'Issuer'` to write an issuer.

## Subject

`<saml:Subject>`, core section 2.4.1.

| Property | Type | Default |
|---|---|---|
| `nameId` | `?NameId` | `null` |
| `confirmations` | `list<SubjectConfirmation>` | `[]` |

`fromXml()` throws if the element has a `<saml:EncryptedID>` child.

## SubjectConfirmation

`<saml:SubjectConfirmation>`, core section 2.4.1.1.

| Property | Type | Default |
|---|---|---|
| `method` | `ConfirmationMethod\|string` | |
| `data` | `?SubjectConfirmationData` | `null` |
| `nameId` | `?NameId` | `null` |

`fromXml()` throws if the element has a `<saml:EncryptedID>` child.

## SubjectConfirmationData

`<saml:SubjectConfirmationData>`, core section 2.4.1.2.

| Property | Type | Default |
|---|---|---|
| `notBefore` | `?DateTimeImmutable` | `null` |
| `notOnOrAfter` | `?DateTimeImmutable` | `null` |
| `recipient` | `?string` | `null` |
| `inResponseTo` | `?string` | `null` |
| `address` | `?string` | `null` |

`fromXml()` throws if the element has child elements, such as the `<ds:KeyInfo>` of a holder-of-key confirmation. The library cannot examine that content.

## Conditions

`<saml:Conditions>`, core section 2.5.1.

| Property | Type | Default |
|---|---|---|
| `notBefore` | `?DateTimeImmutable` | `null` |
| `notOnOrAfter` | `?DateTimeImmutable` | `null` |
| `audienceRestrictions` | `list<AudienceRestriction>` | `[]` |
| `oneTimeUse` | `bool` | `false` |
| `proxyRestriction` | `?ProxyRestriction` | `null` |

`fromXml()` throws if the element has a child that is not `<saml:AudienceRestriction>`, `<saml:OneTimeUse>` or `<saml:ProxyRestriction>`. Core section 2.5.1.1 makes an assertion not valid if it has a condition that the relying party does not understand.

## AudienceRestriction

`<saml:AudienceRestriction>`, core section 2.5.1.4.

| Property | Type |
|---|---|
| `audiences` | `non-empty-list<string>` |

## ProxyRestriction

`<saml:ProxyRestriction>`, core section 2.5.1.6.

| Property | Type | Default |
|---|---|---|
| `count` | `?int` | `null` |
| `audiences` | `list<string>` | `[]` |

## AuthnStatement

`<saml:AuthnStatement>`, core section 2.7.2.

| Property | Type | Default |
|---|---|---|
| `authnInstant` | `DateTimeImmutable` | |
| `context` | `AuthnContext` | |
| `sessionIndex` | `?string` | `null` |
| `sessionNotOnOrAfter` | `?DateTimeImmutable` | `null` |
| `subjectLocality` | `?SubjectLocality` | `null` |

## AuthnContext

`<saml:AuthnContext>`, core section 2.7.2.2.

| Property | Type | Default |
|---|---|---|
| `classRef` | `AuthnContextClass\|string\|null` | `null` |
| `declRef` | `?string` | `null` |
| `authenticatingAuthorities` | `list<string>` | `[]` |

`fromXml()` throws if the element has no class reference and no declaration reference. It throws if the element has an inline `<saml:AuthnContextDecl>` child.

## SubjectLocality

`<saml:SubjectLocality>`, core section 2.7.2.1.

| Property | Type | Default |
|---|---|---|
| `address` | `?string` | `null` |
| `dnsName` | `?string` | `null` |

## AttributeStatement

`<saml:AttributeStatement>`, core section 2.7.3.

| Property | Type |
|---|---|
| `attributes` | `list<Attribute>` |

`fromXml()` throws if the element has a `<saml:EncryptedAttribute>` child.

## Attribute

`<saml:Attribute>`, core section 2.7.3.1.

| Property | Type | Default |
|---|---|---|
| `name` | `string` | |
| `values` | `list<Element\|string\|null>` | `[]` |
| `nameFormat` | `AttributeNameFormat\|string\|null` | `null` |
| `friendlyName` | `?string` | `null` |

| Value type | Meaning |
|---|---|
| `string` | The text of `<saml:AttributeValue>` |
| `null` | `xsi:nil` is `true` or `1` |
| `Element` | The `<saml:AttributeValue>` element, when it contains child elements |

The model does not keep the `xsi:type` of a text value. For an `Element` value, `toXml()` declares the namespace prefixes that the `xsi:type` values in the element use.

## Enums

### NameIdFormat

Core section 8.3.

| Case | URI |
|---|---|
| `Unspecified` | `urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified` |
| `EmailAddress` | `urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress` |
| `X509SubjectName` | `urn:oasis:names:tc:SAML:1.1:nameid-format:X509SubjectName` |
| `WindowsDomainQualifiedName` | `urn:oasis:names:tc:SAML:1.1:nameid-format:WindowsDomainQualifiedName` |
| `Kerberos` | `urn:oasis:names:tc:SAML:2.0:nameid-format:kerberos` |
| `Entity` | `urn:oasis:names:tc:SAML:2.0:nameid-format:entity` |
| `Persistent` | `urn:oasis:names:tc:SAML:2.0:nameid-format:persistent` |
| `Transient` | `urn:oasis:names:tc:SAML:2.0:nameid-format:transient` |
| `Encrypted` | `urn:oasis:names:tc:SAML:2.0:nameid-format:encrypted` |

### ConfirmationMethod

Profiles section 3.

| Case | URI |
|---|---|
| `Bearer` | `urn:oasis:names:tc:SAML:2.0:cm:bearer` |
| `HolderOfKey` | `urn:oasis:names:tc:SAML:2.0:cm:holder-of-key` |
| `SenderVouches` | `urn:oasis:names:tc:SAML:2.0:cm:sender-vouches` |

### AttributeNameFormat

Core section 8.2.

| Case | URI |
|---|---|
| `Unspecified` | `urn:oasis:names:tc:SAML:2.0:attrname-format:unspecified` |
| `Uri` | `urn:oasis:names:tc:SAML:2.0:attrname-format:uri` |
| `Basic` | `urn:oasis:names:tc:SAML:2.0:attrname-format:basic` |

### AuthnContextClass

Authentication context section 3.4. Each URI starts with `urn:oasis:names:tc:SAML:2.0:ac:classes:`.

| Case | Last part of the URI |
|---|---|
| `InternetProtocol` | `InternetProtocol` |
| `InternetProtocolPassword` | `InternetProtocolPassword` |
| `Kerberos` | `Kerberos` |
| `MobileOneFactorUnregistered` | `MobileOneFactorUnregistered` |
| `MobileTwoFactorUnregistered` | `MobileTwoFactorUnregistered` |
| `MobileOneFactorContract` | `MobileOneFactorContract` |
| `MobileTwoFactorContract` | `MobileTwoFactorContract` |
| `Password` | `Password` |
| `PasswordProtectedTransport` | `PasswordProtectedTransport` |
| `PreviousSession` | `PreviousSession` |
| `X509` | `X509` |
| `Pgp` | `PGP` |
| `Spki` | `SPKI` |
| `XmlDsig` | `XMLDSig` |
| `Smartcard` | `Smartcard` |
| `SmartcardPki` | `SmartcardPKI` |
| `SoftwarePki` | `SoftwarePKI` |
| `Telephony` | `Telephony` |
| `NomadTelephony` | `NomadTelephony` |
| `PersonalTelephony` | `PersonalTelephony` |
| `AuthenticatedTelephony` | `AuthenticatedTelephony` |
| `SecureRemotePassword` | `SecureRemotePassword` |
| `TlsClient` | `TLSClient` |
| `TimeSyncToken` | `TimeSyncToken` |
| `Unspecified` | `unspecified` |
