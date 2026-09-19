<?php

declare(strict_types=1);

/**
 * This file is part of Cassini.
 *
 * (c) 2026 John Paul E. Balandan, CPA <paulbalandan@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Nexus\Cassini\Binding;

use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\XmlNamespace;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HTTP Redirect binding with the DEFLATE encoding.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.4
 */
final readonly class HttpRedirectBinding implements MessageDecoderInterface, MessageEncoderInterface
{
    public const string DEFLATE_ENCODING = 'urn:oasis:names:tc:SAML:2.0:bindings:URL-Encoding:DEFLATE';
    public const int DEFAULT_MAX_BYTES = 256 * 1024;
    private const string RELAY_STATE = 'RelayState';
    private const string SIGNATURE_ALGORITHM = 'SigAlg';
    private const string SIGNATURE = 'Signature';
    private const string ENCODING = 'SAMLEncoding';
    private const array PARAMETER_NAMES = [
        MessageParameter::Request->value,
        MessageParameter::Response->value,
        self::RELAY_STATE,
        self::SIGNATURE_ALGORITHM,
        self::SIGNATURE,
        self::ENCODING,
    ];

    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        #[\SensitiveParameter]
        private ?PrivateKey $signingKey = null,
        private SignatureAlgorithm $signatureAlgorithm = SignatureAlgorithm::RsaSha256,
        private DocumentLoader $loader = new DocumentLoader(self::DEFAULT_MAX_BYTES),
    ) {
    }

    /**
     * Returns a 302 response, with any XML signature of the message left out of the query string.
     */
    #[\Override]
    public function encode(\DOMElement $message, string $destination, ?string $relayState = null): ResponseInterface
    {
        $parameter = MessageParameter::fromMessage($message);
        $document = $message->ownerDocument;

        if (! $document instanceof \DOMDocument || $document->documentElement !== $message) {
            throw new BindingException(\sprintf('Message <%s> must be the document element.', $message->nodeName));
        }

        $separator = $this->separator($destination);
        $copy = $document->cloneNode(true);
        \assert($copy instanceof \DOMDocument);
        $root = $copy->documentElement;
        \assert($root instanceof \DOMElement);
        $signatures = (new Element($root))->children(XmlNamespace::Signature, 'Signature');

        foreach ($signatures as $signature) {
            $root->removeChild($signature->node);
        }

        $deflated = gzdeflate((string) $copy->saveXML($root));
        \assert(\is_string($deflated));
        $query = \sprintf('%s=%s', $parameter->value, rawurlencode(base64_encode($deflated)));

        if (null !== $relayState && '' !== $relayState) {
            $query = \sprintf('%s&%s=%s', $query, self::RELAY_STATE, rawurlencode($relayState));
        }

        if ($this->signingKey instanceof PrivateKey) {
            $query = $this->sign($query, $message, $destination, $this->signingKey);
        } elseif ([] !== $signatures) {
            throw new BindingException(\sprintf(
                'Signed message <%s> needs a signing key for its query string.',
                $message->nodeName,
            ));
        }

        return $this->responseFactory->createResponse(302)
            ->withHeader('Location', \sprintf('%s%s%s', $destination, $separator, $query))
            ->withHeader('Cache-Control', 'no-cache, no-store')
            ->withHeader('Pragma', 'no-cache')
        ;
    }

    #[\Override]
    public function decode(ServerRequestInterface $request): InboundMessage
    {
        if ($request->getMethod() !== 'GET') {
            throw new BindingException('An HTTP-Redirect message must arrive in a GET request.');
        }

        // PSR-7 URIs may re-encode the query, and the signature covers it as the sender encoded it.
        $query = $request->getServerParams()['QUERY_STRING'] ?? '';
        $query = \is_string($query) && '' !== $query ? $query : $request->getUri()->getQuery();
        $parameters = $this->rawParameters($query);
        $isRequest = isset($parameters[MessageParameter::Request->value]);
        $isResponse = isset($parameters[MessageParameter::Response->value]);

        if ($isRequest === $isResponse) {
            throw new BindingException('The query string must hold one SAMLRequest or one SAMLResponse parameter.');
        }

        if (urldecode($parameters[self::ENCODING] ?? self::DEFLATE_ENCODING) !== self::DEFLATE_ENCODING) {
            throw new BindingException('The SAMLEncoding parameter names an encoding that is not supported.');
        }

        $parameter = $isRequest ? MessageParameter::Request : MessageParameter::Response;
        $message = $this->inflate($parameter, $parameters[$parameter->value]);

        if (MessageParameter::fromMessage($message->node) !== $parameter) {
            throw new BindingException(\sprintf(
                'Element <%s> must not arrive in the %s parameter.',
                $message->node->nodeName,
                $parameter->value,
            ));
        }

        // SAML bindings §3.4.4.1: the sender removes the XML signature of the message.
        $message->forbidChild(XmlNamespace::Signature, 'Signature', 'must not arrive over HTTP-Redirect');
        $relayState = urldecode($parameters[self::RELAY_STATE] ?? '');

        return new InboundMessage(
            Binding::HttpRedirect,
            $message,
            '' === $relayState ? null : $relayState,
            $this->querySignature($parameter, $parameters),
        );
    }

    /**
     * @throws BindingException
     */
    private function separator(string $destination): string
    {
        $parts = parse_url($destination);
        $isHttp = \is_array($parts)
            && isset($parts['host'])
            && \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true);

        if (! $isHttp || preg_match('/[\x00-\x20\x7F#]/', $destination) === 1) {
            throw new BindingException('The destination must be an absolute http or https URL without a fragment.');
        }

        $held = array_key_first($this->rawParameters($parts['query'] ?? ''));

        if (null !== $held) {
            throw new BindingException(\sprintf('The destination must not hold the %s parameter.', $held));
        }

        if (! str_contains($destination, '?')) {
            return '?';
        }

        return str_ends_with($destination, '?') || str_ends_with($destination, '&') ? '' : '&';
    }

    /**
     * @throws BindingException
     */
    private function sign(
        string $query,
        \DOMElement $message,
        string $destination,
        #[\SensitiveParameter]
        PrivateKey $key,
    ): string {
        // SAML bindings §3.4.5.2: a signed message names the URL it is sent to.
        if ($message->getAttribute('Destination') !== $destination) {
            throw new BindingException(\sprintf(
                'Signed message <%s> must have the Destination "%s".',
                $message->nodeName,
                $destination,
            ));
        }

        $query = \sprintf(
            '%s&%s=%s',
            $query,
            self::SIGNATURE_ALGORITHM,
            rawurlencode($this->signatureAlgorithm->value),
        );
        $signature = base64_encode($key->sign($query, $this->signatureAlgorithm));

        return \sprintf('%s&%s=%s', $query, self::SIGNATURE, rawurlencode($signature));
    }

    /**
     * @return array<string, string> Values as received, still URL-encoded
     *
     * @throws BindingException
     */
    private function rawParameters(string $query): array
    {
        $parameters = [];

        foreach (explode('&', $query) as $pair) {
            $parts = explode('=', $pair, 2);
            // PHP reads an encoded name, a leading space and an array suffix as the plain name.
            $name = explode('[', ltrim(urldecode($parts[0])))[0];

            if (! \in_array($name, self::PARAMETER_NAMES, true)) {
                continue;
            }

            if ($parts[0] !== $name) {
                throw new BindingException(\sprintf('Query parameter %s has an ambiguous spelling.', $name));
            }

            if (isset($parameters[$name])) {
                throw new BindingException(\sprintf('Query parameter %s is repeated.', $name));
            }

            $parameters[$name] = $parts[1] ?? '';
        }

        return $parameters;
    }

    /**
     * @throws BindingException
     */
    private function inflate(MessageParameter $parameter, string $value): Element
    {
        $deflated = base64_decode(rawurldecode($value), true);

        if (false === $deflated) {
            throw new BindingException(\sprintf('Query parameter %s is not valid base64.', $parameter->value));
        }

        $xml = @gzinflate($deflated, $this->loader->maxBytes);

        // zlib treats the length as a hint and can return more.
        if (false === $xml || \strlen($xml) > $this->loader->maxBytes) {
            throw new BindingException(\sprintf(
                'Query parameter %s does not inflate to a message of at most %d bytes.',
                $parameter->value,
                $this->loader->maxBytes,
            ));
        }

        $root = $this->loader->load($xml)->documentElement;
        \assert($root instanceof \DOMElement);

        return new Element($root);
    }

    /**
     * @param array<string, string> $parameters
     *
     * @throws BindingException
     * @throws UnsupportedAlgorithmException
     */
    private function querySignature(MessageParameter $parameter, array $parameters): ?RedirectSignature
    {
        if (isset($parameters[self::SIGNATURE]) !== isset($parameters[self::SIGNATURE_ALGORITHM])) {
            throw new BindingException('The Signature and SigAlg query parameters must arrive together.');
        }

        if (! isset($parameters[self::SIGNATURE])) {
            return null;
        }

        $algorithm = SignatureAlgorithm::tryFrom(urldecode($parameters[self::SIGNATURE_ALGORITHM]))
            ?? throw new UnsupportedAlgorithmException(
                'The SigAlg parameter names a signature algorithm that is not supported.',
            );
        $value = base64_decode(rawurldecode($parameters[self::SIGNATURE]), true);

        if (false === $value || '' === $value) {
            throw new BindingException('Query parameter Signature is not valid base64.');
        }

        $signed = [];

        foreach ([$parameter->value, self::RELAY_STATE, self::SIGNATURE_ALGORITHM] as $name) {
            if (isset($parameters[$name])) {
                $signed[] = \sprintf('%s=%s', $name, $parameters[$name]);
            }
        }

        return new RedirectSignature(implode('&', $signed), $value, $algorithm);
    }
}
