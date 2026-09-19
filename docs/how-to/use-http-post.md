# Send and receive a message with HTTP-POST

The HTTP-POST binding puts a message into a hidden control of an HTML form. The user agent submits the form to the destination.

The binding uses PSR-7 messages. The examples use `nyholm/psr7`. You can use other PSR-17 response and stream factories.

## Send a message

1. Build the message.
2. Write the message into an empty `DOMDocument`.
3. Call `encode()` with the element, the URL of the destination, and the relay state.
4. Send the response of `encode()` to the user agent.

```php
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Binding\HttpPostBinding;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Protocol\Status;
use Nyholm\Psr7\Factory\Psr17Factory;

$destination = 'https://sp.example.com/acs';

$message = new Response(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    status: new Status(),
    issuer: new NameId('https://idp.example.com'),
    destination: $destination,
);

$element = $message->toXml(new DOMDocument());

$factory = new Psr17Factory();
$binding = new HttpPostBinding($factory, $factory);
$response = $binding->encode($element, $destination, 'return-to-inbox');
```

The response has the status `200`. The body is a page with a form, and a script submits the form.

Warning: Get the destination from the metadata of the receiver. `encode()` examines the form of the URL, not the receiver. If a request gives an `AssertionConsumerServiceURL`, compare it with the metadata before you use it.

Note: [Build a message](build-a-message.md) shows how to build each message.

Note: The relay state goes through the user agent without protection. Do not put data in it that the user must not see or change. The relay state must be text without control characters and line breaks.

## Sign the message

Sign the element before you call `encode()`. The binding does not sign the message.

```php
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Xml\Signature\Signer;

$element = $message->toXml(new DOMDocument());
(new Signer())->sign($element, PrivateKey::fromFile('idp.key'));

$response = $binding->encode($element, $destination, 'return-to-inbox');
```

The `destination` of a signed message must be equal to the URL that you give to `encode()`.

Note: [Sign an element](sign-an-element.md) shows the signature options.

## Permit the script of the page in your content security policy

The script is in the page, because the binding returns one response and cannot supply a script file.

The response has a `Content-Security-Policy` header that permits only that script. If your application sends no policy of its own, this step is not necessary.

If your application adds its own `Content-Security-Policy` header, the user agent applies the two policies, and the script runs only if the two policies permit it. Add `HttpPostBinding::SCRIPT_HASH` to the `script-src` of your policy:

```php
$policy = sprintf("default-src 'self'; script-src 'self' '%s'", HttpPostBinding::SCRIPT_HASH);
```

If the user agent does not run the script, the user selects the `Continue` button of the page.

## Receive a message

1. Get the PSR-7 server request from your framework.
2. Call `decode()` with the server request.
3. Get the certificates that you trust for the sender.
4. Verify the XML signature of the message.
5. Read the message with its model.

```php
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;

$inbound = $binding->decode($serverRequest);

(new SignatureVerifier())->verify($inbound->message->node, [Certificate::fromFile('idp.crt')]);

$received = Response::fromXml($inbound->message);
$relayState = $inbound->relayState;
```

Warning: `decode()` does not verify the signature. `verify()` throws `SignatureException` if the message has no signature.

Note: If only the assertion has a signature, refer to [Verify a signature](verify-a-signature.md).

Note: [Read metadata](read-metadata.md) shows how to get the certificates of the sender.

Note: No signature applies to the encoding of the form, and `decode()` uses the body that your framework parsed.

Caution: Set a limit for the size of the request body and for the time of the request in your server. The limit of the binding applies to the decoded message only.

If you refuse a request, send a response message that has the second-level status `StatusCode::RequestDenied`. Do not use an HTTP error status for a SAML failure (bindings section 3.5.6).

## Errors

Each exception of the library implements `ExceptionInterface`. Catch `ExceptionInterface` to handle each failure of `encode()`, `decode()` and `verify()`.

| Condition | Exception |
|---|---|
| The element is not a protocol message, or is not the document element | `BindingException` |
| The destination is not an absolute `http` or `https` URL, or has a fragment or a backslash | `BindingException` |
| A signed message does not have the destination in its `Destination` attribute | `BindingException` |
| The relay state has a control character, a line break, or text that is not UTF-8 | `BindingException` |
| The file of a key or a certificate does not load | `CredentialException` |
| The request is not a `POST` request | `BindingException` |
| A control of the binding has more than one value | `BindingException` |
| The message is absent, is too long, or is not valid base64 | `BindingException` |
| The message is too large, or is not safe XML | `XmlException` |
| The library does not support the signature algorithm, or the policy does not permit it | `UnsupportedAlgorithmException` |
| The signature is absent or is not valid | `SignatureException` |

Refer to the [binding reference](../reference/binding.md) and the [security model](../explanation/security-model.md).
