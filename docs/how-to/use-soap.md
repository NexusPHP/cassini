# Send and answer a message with SOAP

The SOAP binding sends a request to the responder directly, in the body of a SOAP envelope. No user agent is between the two parties.

The binding uses PSR-7 messages, PSR-17 factories and a PSR-18 client. The examples use `nyholm/psr7`. You can use other implementations.

## Send a request

1. Build the request.
2. Write the request into an empty `DOMDocument`.
3. If the responder requires a signature, sign the element.
4. Call `send()` with the element and the URL of the endpoint.
5. Get the certificates that you trust for the responder.
6. Verify the XML signature of the response.
7. Read the response with its model.

```php
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Binding\SoapRequester;
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Protocol\AttributeQuery;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use Nexus\Cassini\Xml\Signature\Signer;
use Nyholm\Psr7\Factory\Psr17Factory;

$query = new AttributeQuery(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    subject: new Subject(new NameId('scott')),
    issuer: new NameId('https://sp.example.com'),
);

$element = $query->toXml(new DOMDocument());
(new Signer())->sign($element, PrivateKey::fromFile('sp.key'));

$factory = new Psr17Factory();
$requester = new SoapRequester($client, $factory, $factory);
$inbound = $requester->send($element, 'https://idp.example.com/attribute');

(new SignatureVerifier())->verify($inbound->message->node, [Certificate::fromFile('idp.crt')]);

$response = Response::fromXml($inbound->message);
```

`$client` is your PSR-18 client. Give it a time limit, because `send()` waits for the responder. `send()` reads the HTTP response in parts and stops at the size limit of the binding.

Warning: Get the endpoint from the metadata of the responder. `send()` examines the form of the URL, not the responder.

Caution: Configure the client so that it does not follow redirects. A client that follows a redirect sends the SAML request to the host of the redirect. For the Symfony client, use `new Psr18Client(HttpClient::create(['max_redirects' => 0]))`.

Caution: Sign with exclusive canonicalization, the default of `Signer`. A signature with inclusive canonicalization includes the namespace declaration of the envelope, and it does not verify.

Note: If the responder authenticates you with a TLS client certificate, it does not require a signature. Refer to the [security model](../explanation/security-model.md).

Note: `send()` throws `BindingException` if the responder returns a SOAP fault. The message of the exception contains the fault code and the fault text.

Note: [Build a message](build-a-message.md) shows how to build each message.

## Answer a request

1. Get the PSR-7 server request from your framework.
2. Call `decode()` with the server request.
3. If `decode()` throws, return a fault with `SoapFaultCode::Client`.
4. Get the certificates that you trust for the requester.
5. Verify the XML signature of the request.
6. Read the request with its model.
7. Build the response.
8. Write the response into an empty `DOMDocument`.
9. Sign the element.
10. Call `respond()` with the element.
11. Send the result of `respond()` to the requester.

```php
use Nexus\Cassini\Binding\SoapFaultCode;
use Nexus\Cassini\Binding\SoapResponder;
use Nexus\Cassini\Exception\ExceptionInterface;
use Nexus\Cassini\Protocol\Status;

$responder = new SoapResponder($factory, $factory);

try {
    $inbound = $responder->decode($serverRequest);
} catch (ExceptionInterface $exception) {
    return $responder->fault(SoapFaultCode::Client, 'The body is not a SAML request in a SOAP envelope.');
}

(new SignatureVerifier())->verify($inbound->message->node, [Certificate::fromFile('sp.crt')]);

$query = AttributeQuery::fromXml($inbound->message);

$response = new Response(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    status: new Status(),
    inResponseTo: $query->id,
    issuer: new NameId('https://idp.example.com'),
);

$element = $response->toXml(new DOMDocument());
(new Signer())->sign($element, PrivateKey::fromFile('idp.key'));

$http = $responder->respond($element);
```

A fault has the status `500`. The fault code `Client` is correct for a body that the responder cannot process (bindings section 3.2.3.3).

Caution: Do not put an exception message in the reason of a fault. Each client of the endpoint reads the fault.

If the SAML request is not acceptable, answer with a SAML response that has an error status. Do not answer with a fault.

```php
use Nexus\Cassini\Protocol\StatusCode;

$denied = new Response(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    status: new Status(StatusCode::Requester, [StatusCode::RequestDenied]),
    inResponseTo: $query->id,
    issuer: new NameId('https://idp.example.com'),
);

$http = $responder->respond($denied->toXml(new DOMDocument()));
```

To refuse a requester, return a `403` response. The body is not significant.

Note: If the requester authenticates with a TLS client certificate, your server gives you the certificate. Compare it with the metadata of the requester in place of the signature.

Caution: Set a limit for the size of the HTTP request body and for the time of the HTTP request in your server. The limit of the binding applies to the SOAP envelope only.

## Errors

Each exception of the library implements `ExceptionInterface`. The PSR-18 client throws its own `ClientExceptionInterface`.

| Condition | Exception |
|---|---|
| The element is not a SAML request, or is not the document element | `BindingException` |
| The endpoint is not an absolute `http` or `https` URL, or has a fragment or a backslash | `BindingException` |
| The client cannot connect, or the responder does not answer in time | `ClientExceptionInterface` |
| The status of the HTTP response is not `200` or `500`, or is `500` without a SOAP fault | `BindingException` |
| The responder returns a fault, or a header that must be understood | `BindingException` |
| The HTTP response has the status `200`, and its body is not a SOAP envelope with one element, or is too large | `XmlException` |
| The file of a key or a certificate does not load | `CredentialException` |
| The request is not a `POST` request, has a header that must be understood, or its envelope does not hold a SAML request | `BindingException` |
| The body of the request is not a SOAP envelope with one element, or is too large | `XmlException` |
| The reason of a fault has a control character or text that is not UTF-8 | `BindingException` |
| The library does not support the signature algorithm, or the policy does not permit it | `UnsupportedAlgorithmException` |
| The signature is absent or is not valid | `SignatureException` |

Refer to the [binding reference](../reference/binding.md) and the [security model](../explanation/security-model.md).
