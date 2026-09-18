# Sign and read your first message

This tutorial builds an authentication request, signs it, verifies the signature, and reads the request. An identity provider is not necessary.

## Before you start

You must have these items:

- PHP 8.3 or later with `ext-dom`, `ext-libxml` and `ext-openssl`
- Composer
- The `openssl` command

## 1. Install the library

1. Make an empty directory and go into it.
2. Run this command:

   ```
   composer require nexusphp/cassini
   ```

## 2. Make a key and a certificate

Run this command:

```
openssl req -x509 -newkey rsa:2048 -nodes -keyout sp.key -out sp.crt -days 365 -subj "/CN=sp.example.com"
```

The command writes the private key to `sp.key` and the certificate to `sp.crt`.

## 3. Build the request

1. Make a file with the name `tutorial.php`.
2. Put this code in the file:

   ```php
   <?php

   declare(strict_types=1);

   require __DIR__.'/vendor/autoload.php';

   use Nexus\Cassini\Assertion\NameId;
   use Nexus\Cassini\Assertion\NameIdFormat;
   use Nexus\Cassini\Credential\Certificate;
   use Nexus\Cassini\Credential\PrivateKey;
   use Nexus\Cassini\Protocol\AuthnRequest;
   use Nexus\Cassini\Protocol\NameIdPolicy;
   use Nexus\Cassini\Xml\DocumentLoader;
   use Nexus\Cassini\Xml\Element;
   use Nexus\Cassini\Xml\Signature\SignatureVerifier;
   use Nexus\Cassini\Xml\Signature\Signer;

   $request = new AuthnRequest(
       id: '_'.bin2hex(random_bytes(16)),
       issueInstant: new DateTimeImmutable(),
       issuer: new NameId('https://sp.example.com'),
       destination: 'https://idp.example.com/sso',
       assertionConsumerServiceUrl: 'https://sp.example.com/acs',
       nameIdPolicy: new NameIdPolicy(NameIdFormat::Persistent, allowCreate: true),
   );

   $document = new DOMDocument();
   $root = $request->toXml($document);
   $document->appendChild($root);

   echo $document->saveXML(), "\n";
   ```

3. Run this command:

   ```
   php tutorial.php
   ```

The output is a `<samlp:AuthnRequest>` element. The element contains a `<saml:Issuer>` element and a `<samlp:NameIDPolicy>` element.

## 4. Sign the request

1. Remove the `echo` line from `tutorial.php`.
2. Add this code at the end of the file:

   ```php
   (new Signer())->sign($root, PrivateKey::fromFile(__DIR__.'/sp.key'), Certificate::fromFile(__DIR__.'/sp.crt'));

   $xml = $document->saveXML();

   echo $xml, "\n";
   ```

3. Run `php tutorial.php` again.

The output now contains a `<ds:Signature>` element immediately after the `<saml:Issuer>` element. This is the position that the SAML schema specifies.

## 5. Verify the signature and read the request

The receiver has only the XML text and the certificate of the sender.

1. Add this code at the end of the file:

   ```php
   $received = (new DocumentLoader())->load($xml)->documentElement;

   $verified = (new SignatureVerifier())->verify($received, [Certificate::fromFile(__DIR__.'/sp.crt')]);

   echo $verified->signatureAlgorithm->name, "\n";

   $read = AuthnRequest::fromXml(new Element($received));

   echo $read->issuer?->value, "\n";
   var_dump(NameIdFormat::Persistent === $read->nameIdPolicy?->format);
   ```

2. Run `php tutorial.php` again.

The last three lines of the output are:

```
RsaSha256
https://sp.example.com
bool(true)
```

## 6. Change the message

1. In the code from step 5, replace `$xml` with `str_replace('sp.example.com/acs', 'evil.example.com/acs', $xml)`.
2. Run `php tutorial.php` again.

The library throws a `SignatureException`, because the content does not agree with the digest in the signature.

## Next steps

- [Verify a signature](../how-to/verify-a-signature.md)
- [Read a message](../how-to/read-a-message.md)
- [Security model](../explanation/security-model.md)
