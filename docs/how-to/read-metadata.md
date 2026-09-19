# Read metadata

Metadata gives the endpoints and the certificates of an entity. You usually get the metadata of an identity provider as a file or from a URL.

Warning: `fromXml()` does not verify a signature and does not examine `validUntil`. If you get metadata from a URL, verify its signature before you read it.

## Read the metadata of one entity

1. Load the XML with `DocumentLoader`.
2. If the metadata has a signature, verify it with the certificate of the publisher. Refer to [Verify a signature](verify-a-signature.md).
3. Call `EntityDescriptor::fromXml()`.
4. Find the role that supports SAML 2.0. An entity can also have roles for older protocols.

```php
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Metadata\EntityDescriptor;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;

$root = (new DocumentLoader())->load($xml)->documentElement;

$entity = EntityDescriptor::fromXml(new Element($root));
$idp = null;

foreach ($entity->idpSsoDescriptors as $role) {
    if ($role->supportsProtocol()) {
        $idp = $role;

        break;
    }
}

if (null === $idp) {
    throw new XmlException('The entity has no SAML 2.0 identity provider role.');
}
```

## Read one entity from the metadata of a federation

A federation publishes an `<md:EntitiesDescriptor>` that contains many entities. The default size limit of `DocumentLoader` is 4 MiB. Give a larger limit for a large federation.

To read one entity, find its element and read only that element. This is fast, and an error in a different entity has no effect.

```php
use Nexus\Cassini\Xml\XmlNamespace;

$root = (new DocumentLoader(64 * 1024 * 1024))->load($xml)->documentElement;
$matches = [];

foreach ((new Element($root))->children(XmlNamespace::Metadata, 'EntityDescriptor') as $candidate) {
    if ($candidate->attribute('entityID') === $entityId) {
        $matches[] = $candidate;
    }
}

if (1 !== count($matches)) {
    throw new XmlException('The federation does not contain the entity one time.');
}

$entity = EntityDescriptor::fromXml($matches[0]);
```

This sample examines only the direct children of the root. A federation can also contain nested `<md:EntitiesDescriptor>` elements.

## Read all the entities of a federation

`EntitiesDescriptor::fromXml()` reads each entity, in the nested groups also. If one entity is not valid, it throws and you get no entity.

```php
use Nexus\Cassini\Metadata\EntitiesDescriptor;

$federation = EntitiesDescriptor::fromXml(new Element($root));
$entity = $federation->entity('https://idp.example.com');
```

`entity()` returns `null` if no entity has the identifier. It throws `XmlException` if more than one entity has the identifier, because you cannot know which entity is the correct one.

## Get the certificates that you trust

`certificates()` gives the certificates for one use. It includes the certificates of key descriptors that have no `use` attribute.

```php
use Nexus\Cassini\Metadata\KeyUse;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;

$trustedKeys = $idp->certificates(KeyUse::Signing);

(new SignatureVerifier())->verify($response, $trustedKeys);
```

An entity can publish a certificate chain in one `<ds:X509Data>`. The library keeps only the first certificate, which is the certificate of the entity. It does not keep the certificates of the certificate authorities, because a certificate authority must not sign SAML messages for the entity.

To encrypt for a service provider, use `KeyUse::Encryption` and find an RSA key. The library encrypts the content key only with RSA.

```php
use Nexus\Cassini\Credential\KeyType;
use Nexus\Cassini\Xml\Encryption\Encryptor;

$recipient = null;

foreach ($sp->certificates(KeyUse::Encryption) as $certificate) {
    if (KeyType::Rsa === $certificate->publicKey->type) {
        $recipient = $certificate;

        break;
    }
}

if (null === $recipient) {
    throw new XmlException('The service provider has no RSA encryption key.');
}

$encryptedData = (new Encryptor())->encrypt($assertion, $recipient);
```

## Find an endpoint

Use the first endpoint that has the binding that you want.

```php
use Nexus\Cassini\Protocol\Binding;

$destination = null;

foreach ($idp->singleSignOnServices as $endpoint) {
    if (Binding::HttpRedirect === $endpoint->binding) {
        $destination = $endpoint->location;

        break;
    }
}
```

The `binding` property contains a `Binding` case if SAML defines the URI. If not, it contains the string.

## Find the assertion consumer service

An identity provider sends the response to an assertion consumer service of the service provider. If the request has an `AssertionConsumerServiceIndex`, give the index. If not, get the default service.

```php
$service = $sp->assertionConsumerService($request->assertionConsumerServiceIndex);

if (null === $service) {
    throw new XmlException('The service provider has no assertion consumer service with that index.');
}
```

## Read the content of an extension

Federations put their own elements in `<md:Extensions>`. The `extensions` property of a group, an entity, a role, an affiliation, an organization or a contact person contains them as `Element` objects.

```php
$scopes = [];

foreach ($idp->extensions as $extension) {
    if ('urn:mace:shibboleth:metadata:1.0' === $extension->node->namespaceURI && 'Scope' === $extension->node->localName) {
        $scopes[] = $extension->text();
    }
}
```

An attribute of a different namespace is an item of `otherAttributes`. The key has the form `{namespace}localName`.

## Read the other roles

An entity can have roles that are not single sign-on roles. `EntityDescriptor` has a list for each one:

| Property | Role |
|---|---|
| `authnAuthorityDescriptors` | Authentication authority |
| `attributeAuthorityDescriptors` | Attribute authority |
| `pdpDescriptors` | Policy decision point |
| `otherRoleDescriptors` | A role that an extension defines with `xsi:type`, as an `Element` |

`affiliationDescriptor` is not `null` if the entity owns an affiliation.

## Examine the validity

`validUntil` and `cacheDuration` can be on the group, on the entity, and on a role. The library gives the values but does not apply them.

```php
if (null !== $entity->validUntil && $entity->validUntil <= new DateTimeImmutable()) {
    // Do not use this metadata.
}
```

## Errors

`fromXml()` throws `XmlException` for these conditions:

- The element is not the group, entity, affiliation or role element that the model is for.
- `entityID`, `affiliationOwnerID`, `protocolSupportEnumeration`, `Binding`, `Location`, `index`, `contactType`, `namespace`, or the `Name` of an attribute is absent.
- `protocolSupportEnumeration` contains no protocol.
- A role does not have the endpoint that it must have, such as the `<md:SingleSignOnService>` of an identity provider role.
- An affiliation has no `<md:AffiliateMember>`.
- A key descriptor has no `<ds:KeyInfo>`.
- An `<md:EncryptionMethod>` has no `Algorithm`, an `<xenc:KeySize>` that is not an integer, or an empty `<xenc:OAEPparams>`.
- A `<ds:X509Certificate>` is not base64.
- `use` or `contactType` has a value that SAML does not define.
- `index` is not an integer of one to nine digits.
- A boolean attribute is not `true`, `false`, `1` or `0`.
- `validUntil` is not a UTC `xs:dateTime` value.
- `cacheDuration` is not an `xs:duration` value.
- A child that the schema permits only one time occurs more than one time, for example two `<md:Organization>` elements.
- A `<md:NameIDFormat>`, an `<md:AttributeProfile>`, an `<md:AffiliateMember>` or an `<md:AdditionalMetadataLocation>` has only white space.
- An element that must contain only text contains child elements.

`fromXml()` permits an empty text in the fields of a contact person and in each text that has an `xml:lang` attribute.

`fromXml()` ignores the elements that the metadata schema does not define. `certificates()` does not give a certificate that OpenSSL cannot load, and it does not give a key from `<ds:KeyName>` or `<ds:KeyValue>`. Refer to the [metadata reference](../reference/metadata.md#parts-that-have-no-model).
