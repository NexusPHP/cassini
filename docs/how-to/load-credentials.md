# Load keys and certificates

## Load a private key

Use `PrivateKey::fromFile()` for a PEM file:

```php
use Nexus\Cassini\Credential\PrivateKey;

$key = PrivateKey::fromFile('/etc/saml/sp.key');
```

If the key has a passphrase, give the passphrase as the second argument:

```php
$key = PrivateKey::fromFile('/etc/saml/sp.key', $passphrase);
```

If the PEM text is in a variable, use `PrivateKey::fromPem($pem, $passphrase)`.

## Load a certificate

Use the method that agrees with the format of the data:

```php
use Nexus\Cassini\Credential\Certificate;

$certificate = Certificate::fromFile('/etc/saml/idp.crt');
$certificate = Certificate::fromPem($pem);
$certificate = Certificate::fromDer($der);
```

Metadata documents contain certificates as base64 text. Decode the text, then use `fromDer()`:

```php
$certificate = Certificate::fromDer(base64_decode($base64, true));
```

## Load a public key without a certificate

```php
use Nexus\Cassini\Credential\PublicKey;

$publicKey = PublicKey::fromPem($pem);
```

## Examine a certificate

```php
$certificate->fingerprint();            // SHA-256, lowercase hexadecimal
$certificate->fingerprint('sha1');
$certificate->isValidAt(new DateTimeImmutable());
$certificate->equals($other);
$certificate->publicKey->type;          // KeyType::Rsa or KeyType::Ec
```

## Errors

Each method throws `CredentialException`.

| Condition | Message |
|---|---|
| `fromFile()` cannot read the file | Contains the path |
| OpenSSL cannot read the data | Contains the OpenSSL error text |

Refer to the [credentials reference](../reference/credentials.md).
