# Cassini

[![PHP](http://poser.pugx.org/nexusphp/cassini/require/php)](https://packagist.org/packages/nexusphp/cassini)
[![Latest Stable Version](http://poser.pugx.org/nexusphp/cassini/v)](https://packagist.org/packages/nexusphp/cassini)
[![license MIT](https://img.shields.io/github/license/nexusphp/cassini)](LICENSE)
[![Total Downloads](https://poser.pugx.org/nexusphp/cassini/downloads)](//packagist.org/packages/nexusphp/cassini)
[![Unit Tests](https://github.com/NexusPHP/cassini/actions/workflows/unit-tests.yml/badge.svg)](https://github.com/NexusPHP/cassini/actions/workflows/unit-tests.yml)
[![Code Style](https://github.com/NexusPHP/cassini/actions/workflows/code-style.yml/badge.svg)](https://github.com/NexusPHP/cassini/actions/workflows/code-style.yml)
[![Static Analysis](https://github.com/NexusPHP/cassini/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/NexusPHP/cassini/actions/workflows/static-analysis.yml)
[![Mutation Tests](https://github.com/NexusPHP/cassini/actions/workflows/mutation.yml/badge.svg)](https://github.com/NexusPHP/cassini/actions/workflows/mutation.yml)

Cassini is a SAML 2.0 library for service providers and identity providers.

## Requirements

- PHP 8.3+ with `ext-dom`, `ext-libxml` and `ext-openssl`
- Composer

## Installation

```
composer require nexusphp/cassini
```

## Usage

### Signing and verifying

```php
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use Nexus\Cassini\Xml\Signature\Signer;

$response = (new DocumentLoader())->load($xml)->documentElement;
$issuer = $response->firstElementChild;

(new Signer())->sign($response, PrivateKey::fromFile('sp.key'), Certificate::fromFile('sp.crt'), $issuer->nextSibling);

$verified = (new SignatureVerifier())->verify($response, [Certificate::fromFile('idp.crt')]);
```

Verification trusts only the keys you pass in. `<ds:KeyInfo>` inside the signature is never used as a trust anchor, and signatures that reference anything other than the element being verified are rejected.

### Encrypting and decrypting

```php
use Nexus\Cassini\Xml\Encryption\Decryptor;
use Nexus\Cassini\Xml\Encryption\Encryptor;

$encryptedData = (new Encryptor())->encrypt($assertion, Certificate::fromFile('sp.crt'));
$assertion->parentNode->replaceChild($encryptedData, $assertion);

$assertion = (new Decryptor())->decrypt($encryptedData, [PrivateKey::fromFile('sp.key')]);
```

Decryption accepts AES-GCM only by default. Identity providers that still send AES-CBC, such as Microsoft Entra ID, need an explicit policy:

```php
use Nexus\Cassini\Xml\Encryption\DataEncryptionAlgorithm;
use Nexus\Cassini\Xml\Encryption\EncryptionPolicy;

$decryptor = new Decryptor(new EncryptionPolicy(DataEncryptionAlgorithm::cases()));
```

Every failure after the content key is unwrapped, including unparseable plaintext, surfaces as the same `EncryptionException` message so that the service provider cannot be used as a padding oracle.

## License

This library is licensed under the [MIT License](LICENSE).
