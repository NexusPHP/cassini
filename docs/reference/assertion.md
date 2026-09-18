# Assertion models reference

Namespace: `Nexus\Cassini\Assertion`

The models agree with SAML 2.0 core section 2. Each model is `final readonly`. The constructor parameters are the public properties, in the sequence of the tables.

Each model has these methods:

| Method | Description |
|---|---|
| `fromXml(Element $element): self` | Static. Throws `XmlException`. |
| `toXml(DOMDocument $document): DOMElement` | Makes an element that is not attached. |

A type such as `NameIdFormat\|string` contains the enum case if SAML defines the URI. If not, it contains the string.

Some properties hold content that the schema leaves open:

| Type | Content |
|---|---|
| `Element` | An element that an extension defines with `xsi:type`, such as `<saml:BaseID>`. |
| `list<Element>` | The elements of other namespaces that the schema permits at that position. |
| `array<string, string>` | The attributes of other namespaces. Each key has the form `{namespace}localName`. |

`toXml()` copies each `Element` into the new document. It gives a prefix such as `ns0` to an attribute of a namespace that has no prefix in scope.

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
| `advice` | `?Advice` | `null` |
| `authzDecisionStatements` | `list<AuthzDecisionStatement>` | `[]` |
| `otherStatements` | `list<Element>` | `[]` |

`otherStatements` contains the `<saml:Statement>` elements. An extension defines the type of each one with `xsi:type`.

`fromXml()` throws for these conditions:

- The element is not `<saml:Assertion>`.
- `Version` is not `2.0`.
- `ID` is absent or is not an ASCII `NCName`.

`toXml()` writes the statements in this sequence: `otherStatements`, `authnStatements`, `authzDecisionStatements`, `attributeStatements`. `Assertion::VERSION` is `2.0`.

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
| `baseId` | `?Element` | `null` |

`baseId` is the `<saml:BaseID>` element.

`fromXml()` throws if the element has a `<saml:EncryptedID>` child. It throws if the element has a `<saml:NameID>` and a `<saml:BaseID>`.

## SubjectConfirmation

`<saml:SubjectConfirmation>`, core section 2.4.1.1.

| Property | Type | Default |
|---|---|---|
| `method` | `ConfirmationMethod\|string` | |
| `data` | `?SubjectConfirmationData` | `null` |
| `nameId` | `?NameId` | `null` |
| `baseId` | `?Element` | `null` |

`fromXml()` throws if the element has a `<saml:EncryptedID>` child. It throws if the element has a `<saml:NameID>` and a `<saml:BaseID>`.

## SubjectConfirmationData

`<saml:SubjectConfirmationData>`, core section 2.4.1.2.

| Property | Type | Default |
|---|---|---|
| `notBefore` | `?DateTimeImmutable` | `null` |
| `notOnOrAfter` | `?DateTimeImmutable` | `null` |
| `recipient` | `?string` | `null` |
| `inResponseTo` | `?string` | `null` |
| `address` | `?string` | `null` |
| `content` | `list<Element>` | `[]` |
| `otherAttributes` | `array<string, string>` | `[]` |

`content` contains the child elements, such as each `<ds:KeyInfo>` of a holder-of-key confirmation. The model does not examine the keys. It does not keep the `xsi:type` attribute of the element.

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
| `declaration` | `?Element` | `null` |

`declaration` is the `<saml:AuthnContextDecl>` element.

`fromXml()` throws if the element has no class reference, no declaration and no declaration reference. It throws if the element has a declaration and a declaration reference.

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
| `otherAttributes` | `array<string, string>` | `[]` |

| Value type | Meaning |
|---|---|
| `string` | The text of `<saml:AttributeValue>` |
| `null` | `xsi:nil` is `true` or `1` |
| `Element` | The `<saml:AttributeValue>` element, when it contains child elements |

The model does not keep the `xsi:type` of a text value. For an `Element` value, `toXml()` declares the namespace prefixes that the `xsi:type` values in the element use.

## AuthzDecisionStatement

`<saml:AuthzDecisionStatement>`, core section 2.7.4.

| Property | Type | Default |
|---|---|---|
| `resource` | `string` | |
| `decision` | `Decision` | |
| `actions` | `non-empty-list<Action>` | |
| `evidence` | `?Evidence` | `null` |

`resource` can be an empty string. Core section 2.7.4 defines the empty string as a reference to the current document.

`fromXml()` throws for these conditions:

- `Resource` or `Decision` is absent.
- `Decision` is not `Permit`, `Deny` or `Indeterminate`.
- The element has no `<saml:Action>` child.

## Action

`<saml:Action>`, core section 2.7.4.2.

| Property | Type |
|---|---|
| `value` | `string` |
| `namespace` | `ActionNamespace\|string` |

## Evidence

`<saml:Evidence>`, core section 2.7.4.3.

| Property | Type | Default |
|---|---|---|
| `assertionIdRefs` | `list<string>` | `[]` |
| `assertionUriRefs` | `list<string>` | `[]` |
| `assertions` | `list<Assertion>` | `[]` |
| `encryptedAssertions` | `list<Element>` | `[]` |

`encryptedAssertions` contains the `<saml:EncryptedAssertion>` elements. `toXml()` writes the members in the sequence of the table.

## Advice

`<saml:Advice>`, core section 2.6.1.

| Property | Type | Default |
|---|---|---|
| `assertionIdRefs` | `list<string>` | `[]` |
| `assertionUriRefs` | `list<string>` | `[]` |
| `assertions` | `list<Assertion>` | `[]` |
| `encryptedAssertions` | `list<Element>` | `[]` |
| `others` | `list<Element>` | `[]` |

`others` contains the elements of other namespaces. `toXml()` writes the members in the sequence of the table.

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

### Decision

Core section 2.7.4.1.

| Case | Value |
|---|---|
| `Permit` | `Permit` |
| `Deny` | `Deny` |
| `Indeterminate` | `Indeterminate` |

### ActionNamespace

Core section 8.1.

| Case | URI |
|---|---|
| `ReadWriteExecuteDeleteControl` | `urn:oasis:names:tc:SAML:1.0:action:rwedc` |
| `ReadWriteExecuteDeleteControlWithNegation` | `urn:oasis:names:tc:SAML:1.0:action:rwedc-negation` |
| `GetHeadPutPost` | `urn:oasis:names:tc:SAML:1.0:action:ghpp` |
| `UnixFilePermissions` | `urn:oasis:names:tc:SAML:1.0:action:unix` |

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
