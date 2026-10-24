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

- PHP 8.3+ with `ext-dom`, `ext-libxml`, `ext-openssl` and `ext-zlib`
- A PSR-7 and PSR-17 implementation, such as `nyholm/psr7`, to use the bindings
- A PSR-18 client to send a request over SOAP or to get an assertion with the SAML URI binding
- Composer

## Installation

```
composer require nexusphp/cassini
```

## Example

```php
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;

$root = (new DocumentLoader())->load($xml)->documentElement;

(new SignatureVerifier())->verify($root, [Certificate::fromFile('idp.crt')]);

$response = Response::fromXml(new Element($root));
$nameId = $response->assertions[0]->subject?->nameId;
```

## Documentation

The documentation is in [`docs/`](docs/index.md).

- [Tutorial: sign and read your first message](docs/tutorials/first-signed-message.md)
- [How-to guides](docs/index.md#how-to-guides)
- [Reference](docs/index.md#reference)
- [Explanation: security model](docs/explanation/security-model.md)

## License

This library is licensed under the [MIT License](LICENSE).
