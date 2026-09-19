# Metadata models reference

Namespace: `Nexus\Cassini\Metadata`

The models agree with the SAML 2.0 metadata specification. Each concrete model is `final readonly`. The constructor parameters are the public properties, in the sequence of the tables.

Each concrete model has these methods:

| Method | Description |
|---|---|
| `fromXml(Element $element): self` | Static. Throws `XmlException`. |
| `toXml(DOMNode $parent): DOMElement` | Appends the element to `$parent` as its last child, and returns the element. `$parent` is a `DOMDocument` that has no root element, or a `DOMElement`. |

`fromXml()` of `EntitiesDescriptor`, `EntityDescriptor`, `AffiliationDescriptor` and the five role models throws if the element has a different name. The other models do not examine the name of the element.

`fromXml()` ignores the parts of a metadata document that have no model. Refer to [Parts that have no model](#parts-that-have-no-model).

The texts of one element name that has an `xml:lang` attribute are an `array<string, string>`. The key is the language and the value is the text. The key is the empty string for a text that has no valid language tag. `fromXml()` permits an empty text.

Some properties hold content that the schema leaves open:

| Property | Type | Content |
|---|---|---|
| `extensions` | `list<Element>` | The children of `<md:Extensions>`. `toXml()` writes the element only if the list is not empty. |
| `otherAttributes` | `array<string, string>` | The attributes of other namespaces. Each key has the form `{namespace}localName`. |

`toXml()` copies each `Element` into the new document with its names, its prefixes and its namespace declarations. Refer to the [assertion models reference](assertion.md) for the rules of `otherAttributes`.

## EntitiesDescriptor

`<md:EntitiesDescriptor>`, metadata section 2.3.1.

| Property | Type | Default |
|---|---|---|
| `entities` | `list<EntityDescriptor>` | `[]` |
| `groups` | `list<EntitiesDescriptor>` | `[]` |
| `name` | `?string` | `null` |
| `id` | `?string` | `null` |
| `validUntil` | `?DateTimeImmutable` | `null` |
| `cacheDuration` | `?DateInterval` | `null` |
| `extensions` | `list<Element>` | `[]` |

| Method | Description |
|---|---|
| `entity(string $entityId): ?EntityDescriptor` | Finds the entity in this group and in the nested groups. Throws `XmlException` if more than one entity has the identifier. |

## EntityDescriptor

`<md:EntityDescriptor>`, metadata section 2.3.2.

| Property | Type | Default |
|---|---|---|
| `entityId` | `string` | |
| `idpSsoDescriptors` | `list<IdpSsoDescriptor>` | `[]` |
| `spSsoDescriptors` | `list<SpSsoDescriptor>` | `[]` |
| `authnAuthorityDescriptors` | `list<AuthnAuthorityDescriptor>` | `[]` |
| `attributeAuthorityDescriptors` | `list<AttributeAuthorityDescriptor>` | `[]` |
| `pdpDescriptors` | `list<PdpDescriptor>` | `[]` |
| `otherRoleDescriptors` | `list<Element>` | `[]` |
| `affiliationDescriptor` | `?AffiliationDescriptor` | `null` |
| `organization` | `?Organization` | `null` |
| `contactPersons` | `list<ContactPerson>` | `[]` |
| `additionalMetadataLocations` | `list<AdditionalMetadataLocation>` | `[]` |
| `id` | `?string` | `null` |
| `validUntil` | `?DateTimeImmutable` | `null` |
| `cacheDuration` | `?DateInterval` | `null` |
| `extensions` | `list<Element>` | `[]` |
| `otherAttributes` | `array<string, string>` | `[]` |

`otherRoleDescriptors` contains only the `<md:RoleDescriptor>` elements. An extension defines the type of each one with `xsi:type`. The five role lists contain the other roles.

The schema permits roles or one affiliation, but not the two together. `fromXml()` does not examine this rule.

`toXml()` writes the roles in this sequence: `otherRoleDescriptors`, `idpSsoDescriptors`, `spSsoDescriptors`, `authnAuthorityDescriptors`, `attributeAuthorityDescriptors`, `pdpDescriptors`.

## AbstractRoleDescriptor

The abstract base of the five role models. Metadata section 2.4.1.

| Property | Type | Default |
|---|---|---|
| `keyDescriptors` | `list<KeyDescriptor>` | `[]` |
| `protocolSupportEnumeration` | `non-empty-list<string>` | The SAML 2.0 protocol namespace |
| `id` | `?string` | `null` |
| `validUntil` | `?DateTimeImmutable` | `null` |
| `cacheDuration` | `?DateInterval` | `null` |
| `errorUrl` | `?string` | `null` |
| `extensions` | `list<Element>` | `[]` |
| `organization` | `?Organization` | `null` |
| `contactPersons` | `list<ContactPerson>` | `[]` |
| `otherAttributes` | `array<string, string>` | `[]` |

| Method | Description |
|---|---|
| `certificates(KeyUse $use): list<Certificate>` | The certificates of each key descriptor that is for `$use`, or that has no use. |
| `supportsProtocol(string $protocol = ...): bool` | `true` if `protocolSupportEnumeration` contains the protocol. The default is the SAML 2.0 protocol namespace. |

`certificates()` gives no certificate for a key descriptor that has no certificate that the library can load.

`fromXml()` throws if `protocolSupportEnumeration` is absent or names no protocol.

## AbstractSsoDescriptor

The abstract base of the two single sign-on role models. It extends `AbstractRoleDescriptor`. Metadata section 2.4.2.

The constructor parameters have this sequence:

| Property | Type | Default |
|---|---|---|
| `keyDescriptors` | `list<KeyDescriptor>` | `[]` |
| `artifactResolutionServices` | `list<IndexedEndpoint>` | `[]` |
| `singleLogoutServices` | `list<Endpoint>` | `[]` |
| `manageNameIdServices` | `list<Endpoint>` | `[]` |
| `nameIdFormats` | `list<NameIdFormat\|string>` | `[]` |
| `protocolSupportEnumeration` | `non-empty-list<string>` | The SAML 2.0 protocol namespace |
| `id` | `?string` | `null` |
| `validUntil` | `?DateTimeImmutable` | `null` |
| `cacheDuration` | `?DateInterval` | `null` |
| `errorUrl` | `?string` | `null` |
| `extensions` | `list<Element>` | `[]` |
| `organization` | `?Organization` | `null` |
| `contactPersons` | `list<ContactPerson>` | `[]` |
| `otherAttributes` | `array<string, string>` | `[]` |

## IdpSsoDescriptor

`<md:IDPSSODescriptor>`, metadata section 2.4.3. It extends `AbstractSsoDescriptor`.

`singleSignOnServices` is the first constructor parameter. The other properties follow the properties of `AbstractSsoDescriptor`.

| Property | Type | Default |
|---|---|---|
| `singleSignOnServices` | `non-empty-list<Endpoint>` | |
| `wantAuthnRequestsSigned` | `?bool` | `null` |
| `nameIdMappingServices` | `list<Endpoint>` | `[]` |
| `assertionIdRequestServices` | `list<Endpoint>` | `[]` |
| `attributeProfiles` | `list<string>` | `[]` |
| `attributes` | `list<Attribute>` | `[]` |

`fromXml()` throws if the element has no `<md:SingleSignOnService>` child.

## SpSsoDescriptor

`<md:SPSSODescriptor>`, metadata section 2.4.4. It extends `AbstractSsoDescriptor`.

`assertionConsumerServices` is the first constructor parameter. The other properties follow the properties of `AbstractSsoDescriptor`.

| Property | Type | Default |
|---|---|---|
| `assertionConsumerServices` | `non-empty-list<IndexedEndpoint>` | |
| `authnRequestsSigned` | `?bool` | `null` |
| `wantAssertionsSigned` | `?bool` | `null` |
| `attributeConsumingServices` | `list<AttributeConsumingService>` | `[]` |

| Method | Description |
|---|---|
| `assertionConsumerService(?int $index = null): ?IndexedEndpoint` | The first service that has the index, or `null` if there is none. If `$index` is `null`, the default service. |

The default service agrees with metadata section 2.2.3: the first service with `isDefault` set to `true`. If there is none, the first service that has no `isDefault`. If there is none, the first service.

`fromXml()` throws if the element has no `<md:AssertionConsumerService>` child.

## AuthnAuthorityDescriptor

`<md:AuthnAuthorityDescriptor>`, metadata section 2.4.5. It extends `AbstractRoleDescriptor`.

`authnQueryServices` is the first constructor parameter. The other properties follow the properties of `AbstractRoleDescriptor`.

| Property | Type | Default |
|---|---|---|
| `authnQueryServices` | `non-empty-list<Endpoint>` | |
| `assertionIdRequestServices` | `list<Endpoint>` | `[]` |
| `nameIdFormats` | `list<NameIdFormat\|string>` | `[]` |

`fromXml()` throws if the element has no `<md:AuthnQueryService>` child.

## PdpDescriptor

`<md:PDPDescriptor>`, metadata section 2.4.6. It extends `AbstractRoleDescriptor`.

`authzServices` is the first constructor parameter. The other properties follow the properties of `AbstractRoleDescriptor`.

| Property | Type | Default |
|---|---|---|
| `authzServices` | `non-empty-list<Endpoint>` | |
| `assertionIdRequestServices` | `list<Endpoint>` | `[]` |
| `nameIdFormats` | `list<NameIdFormat\|string>` | `[]` |

`fromXml()` throws if the element has no `<md:AuthzService>` child.

## AttributeAuthorityDescriptor

`<md:AttributeAuthorityDescriptor>`, metadata section 2.4.7. It extends `AbstractRoleDescriptor`.

`attributeServices` is the first constructor parameter. The other properties follow the properties of `AbstractRoleDescriptor`.

| Property | Type | Default |
|---|---|---|
| `attributeServices` | `non-empty-list<Endpoint>` | |
| `assertionIdRequestServices` | `list<Endpoint>` | `[]` |
| `nameIdFormats` | `list<NameIdFormat\|string>` | `[]` |
| `attributeProfiles` | `list<string>` | `[]` |
| `attributes` | `list<Attribute>` | `[]` |

`fromXml()` throws if the element has no `<md:AttributeService>` child.

## AffiliationDescriptor

`<md:AffiliationDescriptor>`, metadata section 2.5.

| Property | Type | Default |
|---|---|---|
| `affiliationOwnerId` | `string` | |
| `affiliateMembers` | `non-empty-list<string>` | |
| `keyDescriptors` | `list<KeyDescriptor>` | `[]` |
| `id` | `?string` | `null` |
| `validUntil` | `?DateTimeImmutable` | `null` |
| `cacheDuration` | `?DateInterval` | `null` |
| `extensions` | `list<Element>` | `[]` |
| `otherAttributes` | `array<string, string>` | `[]` |

`fromXml()` throws if `affiliationOwnerID` is absent, or if the element has no `<md:AffiliateMember>` child.

## AdditionalMetadataLocation

`<md:AdditionalMetadataLocation>`, metadata section 2.3.2.3.

| Property | Type |
|---|---|
| `location` | `string` |
| `namespace` | `string` |

`location` is the text of the element. `namespace` is the namespace of the root element of the document at that location.

`fromXml()` throws if `namespace` is absent, or if the element has only white space.

## Endpoint

Metadata section 2.2.2. Elements such as `<md:SingleSignOnService>` and `<md:SingleLogoutService>` use this type. The class is `readonly` but not `final`, because `IndexedEndpoint` extends it.

| Property | Type | Default |
|---|---|---|
| `binding` | `Binding\|string` | |
| `location` | `string` | |
| `responseLocation` | `?string` | `null` |
| `content` | `list<Element>` | `[]` |
| `otherAttributes` | `array<string, string>` | `[]` |

`content` contains the child elements.

`toXml(DOMNode $parent, string $localName)` has a second parameter, the local name of the element.

## IndexedEndpoint

Metadata section 2.2.3. Elements such as `<md:AssertionConsumerService>` and `<md:ArtifactResolutionService>` use this type.

It extends `Endpoint`, as `IndexedEndpointType` extends `EndpointType` in the schema. Thus a method that accepts an `Endpoint` accepts an assertion consumer service.

| Property | Type | Default |
|---|---|---|
| `index` | `int` | |
| `binding` | `Binding\|string` | |
| `location` | `string` | |
| `isDefault` | `?bool` | `null` |
| `responseLocation` | `?string` | `null` |
| `content` | `list<Element>` | `[]` |
| `otherAttributes` | `array<string, string>` | `[]` |

`toXml(DOMNode $parent, string $localName)` has a second parameter, the local name of the element.

## KeyDescriptor

`<md:KeyDescriptor>`, metadata section 2.4.1.1.

| Property | Type | Default |
|---|---|---|
| `certificates` | `list<Certificate>` | |
| `use` | `?KeyUse` | `null` |
| `encryptionMethods` | `list<EncryptionMethod>` | `[]` |
| `keyInfo` | `?Element` | `null` |

| Method | Description |
|---|---|
| `isFor(KeyUse $use): bool` | `true` if `use` is `null` or is `$use`. |

`certificates` contains the keys that you can trust. `fromXml()` reads the first `<ds:X509Certificate>` of each `<ds:X509Data>`. An `<ds:X509Data>` can contain a certificate chain, and only the first certificate is the key of the entity.

`certificates` does not contain a certificate that OpenSSL cannot load, for example a certificate with a key type that the library does not support. A key that is not in `certificates` is a key that you do not trust.

`keyInfo` is the `<ds:KeyInfo>` element that `fromXml()` read, with all its content, such as `<ds:KeyName>`, `<ds:KeyValue>` and the certificate chains. The library does not examine that content.

`fromXml()` throws for these conditions:

- The element has no `<ds:KeyInfo>` child, or more than one.
- A `<ds:X509Certificate>` is not base64.
- `use` is not a case of `KeyUse`.

If `keyInfo` is not `null`, `toXml()` writes a copy of it. If not, `toXml()` writes one `<ds:X509Data>` for each certificate.

## EncryptionMethod

`<md:EncryptionMethod>`, metadata section 2.4.1.1 and XML Encryption section 3.2.

| Property | Type | Default |
|---|---|---|
| `algorithm` | `string` | |
| `keySize` | `?int` | `null` |
| `oaepParams` | `?string` | `null` |
| `others` | `list<Element>` | `[]` |

`keySize` is a number of bits. `oaepParams` is base64 text. `others` contains the elements of other namespaces, such as `<ds:DigestMethod>`.

`fromXml()` throws for these conditions:

- `Algorithm` is absent.
- `<xenc:KeySize>` is not an integer of one to nine digits. White space around the integer is permitted.
- `<xenc:OAEPparams>` is empty.
- `<xenc:KeySize>` or `<xenc:OAEPparams>` occurs more than one time.

## Organization

`<md:Organization>`, metadata section 2.3.2.1.

| Property | Type | Default |
|---|---|---|
| `names` | `array<string, string>` | |
| `displayNames` | `array<string, string>` | |
| `urls` | `array<string, string>` | |
| `extensions` | `list<Element>` | `[]` |
| `otherAttributes` | `array<string, string>` | `[]` |

## ContactPerson

`<md:ContactPerson>`, metadata section 2.3.2.2.

| Property | Type | Default |
|---|---|---|
| `type` | `ContactType` | |
| `company` | `?string` | `null` |
| `givenName` | `?string` | `null` |
| `surName` | `?string` | `null` |
| `emailAddresses` | `list<string>` | `[]` |
| `telephoneNumbers` | `list<string>` | `[]` |
| `extensions` | `list<Element>` | `[]` |
| `otherAttributes` | `array<string, string>` | `[]` |

`fromXml()` throws if `contactType` is not a case of `ContactType`.

## AttributeConsumingService

`<md:AttributeConsumingService>`, metadata section 2.4.4.1.

| Property | Type | Default |
|---|---|---|
| `index` | `int` | |
| `names` | `array<string, string>` | |
| `requestedAttributes` | `list<RequestedAttribute>` | |
| `isDefault` | `?bool` | `null` |
| `descriptions` | `array<string, string>` | `[]` |

## RequestedAttribute

`<md:RequestedAttribute>`, metadata section 2.4.4.2.

| Property | Type | Default |
|---|---|---|
| `attribute` | `Attribute` | |
| `isRequired` | `?bool` | `null` |

`attribute` is an `Assertion\Attribute`. Its values are the only values that the service provider wants.

## Enums

### KeyUse

Cases: `Signing`, `Encryption`. The values are the lowercase names.

### ContactType

Cases: `Technical`, `Support`, `Administrative`, `Billing`, `Other`. The values are the lowercase names.

## Parts that have no model

`fromXml()` ignores these parts, and `toXml()` does not write them:

- `<ds:Signature>`. Verify the signature on the document before you read the metadata, and sign the element that `toXml()` makes.
- Elements that the metadata schema does not define.
