# Send and receive a message with HTTP-Redirect

The HTTP-Redirect binding puts a message into the query string of a URL. The user agent carries the message to the destination.

The binding uses PSR-7 messages. The examples use `nyholm/psr7`. You can use a different PSR-17 response factory.

## Send a message

1. Build the message.
2. Write the message into an empty `DOMDocument`.
3. Call `encode()` with the element, the URL of the destination, and the relay state.
4. Send the response of `encode()` to the user agent.

```php
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Binding\HttpRedirectBinding;
use Nexus\Cassini\Protocol\AuthnRequest;
use Nyholm\Psr7\Factory\Psr17Factory;

$destination = 'https://idp.example.com/sso';

$request = new AuthnRequest(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    issuer: new NameId('https://sp.example.com'),
    destination: $destination,
);

$binding = new HttpRedirectBinding(new Psr17Factory());
$response = $binding->encode($request->toXml(new DOMDocument()), $destination, 'return-to-inbox');
```

The response has the status `302`. The `Location` header contains the message.

The destination must be an absolute `http` or `https` URL with no fragment. It can have a query string.

Note: [Build a message](build-a-message.md) shows how to build each message.

Note: The relay state goes through the user agent without protection. Do not put data in it that the user must not see or change.

## Sign the message

Give a private key to the binding. The binding then signs the query string of each message that it sends.

```php
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;

$binding = new HttpRedirectBinding(new Psr17Factory(), PrivateKey::fromFile('sp.key'), SignatureAlgorithm::RsaSha256);
$response = $binding->encode($request->toXml(new DOMDocument()), $destination);
```

The `destination` of a signed message must be equal to the URL that you give to `encode()`.

For an elliptic curve key, give an ECDSA algorithm such as `SignatureAlgorithm::EcdsaSha256`.

If some peers want signed messages and some do not, make one binding for each peer.

`encode()` leaves a `<ds:Signature>` child of the message out of the query string. It signs the query string. The binding must have a private key for such a message. A signature deeper in the message stays in the query string.

## Receive a message

1. Get the PSR-7 server request from your framework.
2. Call `decode()` with the server request.
3. Get the certificates that you trust for the sender.
4. Verify the signature of the query string.
5. Read the message with its model.

```php
use Nexus\Cassini\Credential\Certificate;

$inbound = $binding->decode($serverRequest);

if (null === $inbound->querySignature) {
    throw new RuntimeException('The request has no signature.');
}

$inbound->querySignature->verify([Certificate::fromFile('sp.crt')]);

$request = AuthnRequest::fromXml($inbound->message);
$relayState = $inbound->relayState;
```

Warning: `decode()` does not verify the signature. A `null` value of `querySignature` shows that the sender did not sign the query string. Do not trust the content of such a message if your deployment requires signed messages.

Note: [Read metadata](read-metadata.md) shows how to get the certificates of the sender.

If a response follows the request, put the same `relayState` value into the response.

Note: `decode()` reads the `QUERY_STRING` server parameter first, because the signature applies to the encoded values. A PSR-7 URI can encode the query string again.

Caution: Do not read the binding parameters from the parsed query of the request. Use only the values that `decode()` returns.

## Errors

Each exception of the library implements `ExceptionInterface`. Catch `ExceptionInterface` to catch each failure of `encode()`, `decode()` and `verify()`.

| Condition | Exception |
|---|---|
| The element is not a protocol message, or is not the document element | `BindingException` |
| The destination is not an absolute `http` or `https` URL, has a fragment, or has a binding parameter | `BindingException` |
| A signed message does not have the destination in its `Destination` attribute | `BindingException` |
| The file of a key or a certificate does not load, or the key cannot use the algorithm | `CredentialException` |
| The request is not a `GET` request | `BindingException` |
| A binding parameter occurs more than one time, or its name has an ambiguous spelling | `BindingException` |
| The message is absent, is not valid base64, or is not DEFLATE data of a permitted size | `BindingException` |
| The message is not safe XML, or has a `<ds:Signature>` child | `XmlException` |
| The library does not support the `SigAlg` value, or the policy does not permit the algorithm | `UnsupportedAlgorithmException` |
| No trusted key made the signature | `SignatureException` |

Refer to the [binding reference](../reference/binding.md) and the [security model](../explanation/security-model.md).
