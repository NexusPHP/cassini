# Publish metadata

Other entities read your metadata to find your endpoints and your certificates.

## Build the metadata of a service provider

```php
use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Metadata\ContactPerson;
use Nexus\Cassini\Metadata\ContactType;
use Nexus\Cassini\Metadata\Endpoint;
use Nexus\Cassini\Metadata\EntityDescriptor;
use Nexus\Cassini\Metadata\IndexedEndpoint;
use Nexus\Cassini\Metadata\KeyDescriptor;
use Nexus\Cassini\Metadata\Organization;
use Nexus\Cassini\Metadata\SpSsoDescriptor;
use Nexus\Cassini\Protocol\Binding;

$certificate = Certificate::fromFile('sp.crt');

$entity = new EntityDescriptor(
    entityId: 'https://sp.example.com',
    spSsoDescriptors: [new SpSsoDescriptor(
        assertionConsumerServices: [
            new IndexedEndpoint(0, Binding::HttpPost, 'https://sp.example.com/acs', isDefault: true),
        ],
        keyDescriptors: [new KeyDescriptor([$certificate])],
        singleLogoutServices: [new Endpoint(Binding::HttpRedirect, 'https://sp.example.com/slo')],
        nameIdFormats: [NameIdFormat::Persistent],
        authnRequestsSigned: true,
        wantAssertionsSigned: true,
    )],
    organization: new Organization(
        names: ['en' => 'Example'],
        displayNames: ['en' => 'Example Inc.'],
        urls: ['en' => 'https://example.com'],
    ),
    contactPersons: [new ContactPerson(ContactType::Technical, emailAddresses: ['mailto:sso@example.com'])],
    id: '_'.bin2hex(random_bytes(16)),
    validUntil: new DateTimeImmutable('midnight +7 days'),
    cacheDuration: new DateInterval('PT6H'),
);

$document = new DOMDocument();
$root = $entity->toXml($document);
$document->appendChild($root);

$xml = $document->saveXML();
```

The metadata specification (section 2.3.2) requires `validUntil` or `cacheDuration` on the root element, and a minimum of one role.

A `KeyDescriptor` that has no `use` is for signing and for encryption. To publish different certificates, give a use:

```php
use Nexus\Cassini\Metadata\KeyUse;

$keyDescriptors = [
    new KeyDescriptor([$signingCertificate], KeyUse::Signing),
    new KeyDescriptor([$encryptionCertificate], KeyUse::Encryption),
];
```

## Build the metadata of an identity provider

```php
use Nexus\Cassini\Metadata\IdpSsoDescriptor;

$entity = new EntityDescriptor(
    entityId: 'https://idp.example.com',
    idpSsoDescriptors: [new IdpSsoDescriptor(
        singleSignOnServices: [
            new Endpoint(Binding::HttpRedirect, 'https://idp.example.com/sso'),
            new Endpoint(Binding::HttpPost, 'https://idp.example.com/sso'),
        ],
        keyDescriptors: [new KeyDescriptor([$certificate], KeyUse::Signing)],
        singleLogoutServices: [new Endpoint(Binding::HttpRedirect, 'https://idp.example.com/slo')],
        wantAuthnRequestsSigned: true,
    )],
    id: '_'.bin2hex(random_bytes(16)),
    validUntil: new DateTimeImmutable('midnight +7 days'),
);
```

## Add the content of an extension

The group, the entity, each role, the organization and the contact person have an `extensions` property for the children of `<md:Extensions>`. Each item is an `Element`. Refer to [Build a message](build-a-message.md#add-the-content-of-an-extension).

## Sign the metadata

1. Give the entity an `id`, because a signature refers to the `ID` attribute. The samples on this page do this.
2. Attach the element to the document.
3. Call `sign()`. The signer puts the signature before the first child, as the metadata schema specifies.

```php
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Xml\Signature\Signer;

$document = new DOMDocument();
$root = $entity->toXml($document);
$document->appendChild($root);

(new Signer())->sign($root, PrivateKey::fromFile('sp.key'), $certificate);

$xml = $document->saveXML();
```

## Roll over a certificate

1. Add a `KeyDescriptor` for the new certificate, and keep the descriptor for the old certificate.
2. Publish the metadata.
3. When the other entities have the new metadata, start to sign with the new key.
4. Remove the descriptor for the old certificate.

Refer to the [metadata reference](../reference/metadata.md).
