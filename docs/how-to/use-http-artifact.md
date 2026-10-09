# Send and receive a message with HTTP-Artifact

The HTTP-Artifact binding sends a short reference to the message, the artifact, through the user agent. The receiver exchanges the artifact for the message with the artifact resolution protocol, over SOAP.

The binding uses PSR-7 messages. The examples use `nyholm/psr7`. You can use other PSR-17 response and stream factories.

## Send an artifact

1. Build the message.
2. Make an artifact with `Artifact::fromIssuer()`, with your entity ID and the `index` of your artifact resolution service in your metadata.
3. Store the message under the message handle of the artifact.
4. Call `encode()` with the artifact, the URL of the destination, and the relay state.
5. Send the response of `encode()` to the user agent.

```php
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Binding\Artifact;
use Nexus\Cassini\Binding\HttpArtifactBinding;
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

$artifact = Artifact::fromIssuer('https://idp.example.com', endpointIndex: 1);
$store->put($artifact->messageHandle, $message, expiresAfterSeconds: 60);

$factory = new Psr17Factory();
$binding = new HttpArtifactBinding($factory, $factory);
$response = $binding->encode($artifact, $destination, 'return-to-inbox');
```

`$store` is your storage. A load balancer can send the resolution request to a different server, so the storage must be shared by your servers.

The response has the status `302`, and the `Location` header has the artifact in the `SAMLart` parameter. To send the artifact in a form, call `encodeForm()` with the same arguments. The response then has the status `200`, and the body is a page with a form that a script submits. If your application has its own content security policy, add `HttpArtifactBinding::SCRIPT_HASH` to it.

Warning: Get the destination from the metadata of the receiver. `encode()` and `encodeForm()` examine the form of the URL, not the receiver.

Note: The relay state goes through the user agent without protection. Do not put data in it that the user must not see or change. An attacker can also swap the relay states of two artifacts. For a form, the relay state must be text without control characters and line breaks.

## Receive an artifact

1. Get the PSR-7 server request from your framework.
2. Call `decode()` with the server request.
3. Find the issuer of the artifact with `isIssuedBy()`, and the endpoint of its artifact resolution service with `endpointIndex`.
4. Record the artifact as used.
5. Build an `ArtifactResolve` message with the text of the artifact.
6. Send it with `SoapRequester`, as in [Send and answer a message with SOAP](use-soap.md).
7. Verify the signature of the `ArtifactResponse`, then read it.
8. Verify the signature of the message in the `ArtifactResponse`, then read it.

```php
use Nexus\Cassini\Binding\SoapRequester;
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Protocol\ArtifactResolve;
use Nexus\Cassini\Protocol\ArtifactResponse;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use Nexus\Cassini\Xml\Signature\Signer;

$inbound = $binding->decode($serverRequest);

if (! $inbound->artifact->isIssuedBy('https://idp.example.com')) {
    throw new RuntimeException('The artifact is from an unknown issuer.');
}

$endpoint = null;

foreach ($idpMetadata->idpSsoDescriptors[0]->artifactResolutionServices as $service) {
    if ($service->index === $inbound->artifact->endpointIndex && $service->binding === Binding::Soap) {
        $endpoint = $service->location;
    }
}

if (null === $endpoint) {
    throw new RuntimeException('The issuer has no SOAP artifact resolution service with this index.');
}

if (! $usedArtifacts->add($inbound->artifact->toBase64(), expiresAfterSeconds: 600)) {
    throw new RuntimeException('The artifact was already received.');
}

$resolve = new ArtifactResolve(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    artifact: $inbound->artifact->toBase64(),
    issuer: new NameId('https://sp.example.com'),
);

$element = $resolve->toXml(new DOMDocument());
(new Signer())->sign($element, PrivateKey::fromFile('sp.key'));

$requester = new SoapRequester($client, $factory, $factory);
$resolved = $requester->send($element, $endpoint);

$trusted = [Certificate::fromFile('idp.crt')];
(new SignatureVerifier())->verify($resolved->message->node, $trusted);
$artifactResponse = ArtifactResponse::fromXml($resolved->message);

if ($artifactResponse->inResponseTo !== $resolve->id || null === $artifactResponse->message) {
    throw new RuntimeException('The issuer did not return the message.');
}

(new SignatureVerifier())->verify($artifactResponse->message->node, $trusted);
$response = Response::fromXml($artifactResponse->message);
$relayState = $inbound->relayState;
```

`$client` is your PSR-18 client, and `$idpMetadata` is the `EntityDescriptor` of the issuer. The `index` of each `ArtifactResolutionService` in the metadata is the `endpointIndex` of the artifact. Refer to [Read metadata](read-metadata.md).

`$usedArtifacts` is your storage of the artifacts that you received. `add()` returns `false` if the artifact is in the storage. The operation must be atomic, so that two requests with the same artifact do not both continue. Keep each artifact for longer than the time that the issuer keeps its messages (bindings section 3.6.5.2). Record `toBase64()`, because `decode()` accepts more than one spelling of the same artifact.

Warning: `isIssuedBy()` compares the artifact with one entity ID. Call it for each issuer that you accept. An artifact from an unknown issuer has no endpoint that you can trust.

Caution: Resolve each artifact one time. If a step of the resolution fails, do not resolve the artifact again. The record in `$usedArtifacts` blocks it.

Note: The sample verifies two signatures: the signature of the `ArtifactResponse` and the signature of the message in it. Some issuers do not sign the `ArtifactResponse` and authenticate with a TLS server certificate on the resolution endpoint. If your PSR-18 client checks that certificate against the metadata of the issuer, remove the first `verify()` call. Keep the second one.

Note: `decode()` accepts a `GET` request with the artifact in the query string and a `POST` request with the artifact in a form. The specification requires both.

## Answer a resolution request

1. Get the PSR-7 server request from your framework.
2. Call `decode()` of `SoapResponder` with the server request.
3. Verify the signature of the request, or authenticate the requester with its TLS client certificate.
4. Read the request with `ArtifactResolve::fromXml()`, and the artifact with `Artifact::fromBase64()`.
5. Get the message from the storage, and remove it.
6. Build an `ArtifactResponse` with the status `Success`, with the message if the storage had it.
7. Write the response into an empty `DOMDocument`, sign it, and call `respond()`.

```php
use Nexus\Cassini\Binding\SoapResponder;
use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Xml\Element;

$responder = new SoapResponder($factory, $factory);
$inbound = $responder->decode($serverRequest);

(new SignatureVerifier())->verify($inbound->message->node, [Certificate::fromFile('sp.crt')]);
$resolve = ArtifactResolve::fromXml($inbound->message);

try {
    $artifact = Artifact::fromBase64($resolve->artifact);
    $stored = $artifact->isIssuedBy('https://idp.example.com') ? $store->take($artifact->messageHandle) : null;
} catch (BindingException) {
    $stored = null;
}

$message = null;

if (null !== $stored) {
    $message = new Element($stored->toXml(new DOMDocument()));
    (new Signer())->sign($message->node, PrivateKey::fromFile('idp.key'));
}

$artifactResponse = new ArtifactResponse(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    status: new Status(),
    inResponseTo: $resolve->id,
    issuer: new NameId('https://idp.example.com'),
    message: $message,
);

$element = $artifactResponse->toXml(new DOMDocument());
(new Signer())->sign($element, PrivateKey::fromFile('idp.key'));

$http = $responder->respond($element);
```

`$store->take()` returns the message one time and removes it. An artifact is for one use (bindings section 3.6.5.2).

Return the status `Success` with no message if the artifact is not valid, is unknown, is used, or is not for this requester (bindings section 3.6.6). `Artifact::fromBase64()` throws `BindingException` for an artifact that is not valid, and the sample catches it. The requester learns that it must not continue, and it does not learn which condition applies. Do not answer with an HTTP error status or a SOAP fault.

Warning: Compare the requester with the message. A message for one service provider must not go to a different one. Authenticate the requester with the signature of the `ArtifactResolve` or with its TLS client certificate before you return the message.

Note: The message in the `ArtifactResponse` is an `Element`. Sign the element before you put it into the `ArtifactResponse`. `toXml()` copies the element with its prefixes, and the signature stays valid.

## Errors

Each exception of the library implements `ExceptionInterface`. Catch `ExceptionInterface` to catch each failure of `encode()`, `encodeForm()` and `decode()`.

| Condition | Exception |
|---|---|
| The destination is not an absolute `http` or `https` URL, has a fragment, or has a binding parameter | `BindingException` |
| For a form, the relay state has a control character, a line break or text that is not UTF-8 | `BindingException` |
| The request is not a `GET` or a `POST` request | `BindingException` |
| A binding parameter occurs more than one time, its name has an ambiguous spelling, or a control has more than one value | `BindingException` |
| The request has no `SAMLart` value | `BindingException` |
| The artifact is not the base64 text of 44 bytes, or its type is not `0x0004` | `BindingException` |

The resolution step can also throw the exceptions of `SoapRequester`, `SoapResponder` and `SignatureVerifier`, and the `XmlException` of the `fromXml()` methods. Refer to [Send and answer a message with SOAP](use-soap.md#errors) and [Read a message](read-a-message.md).

Refer to the [binding reference](../reference/binding.md) and the [security model](../explanation/security-model.md).
