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
final readonly class HttpRedirectBinding extends AbstractUserAgentBinding implements MessageDecoderInterface, MessageEncoderInterface
{
    public const string DEFLATE_ENCODING = 'urn:oasis:names:tc:SAML:2.0:bindings:URL-Encoding:DEFLATE';
    public const int DEFAULT_MAX_BYTES = 256 * 1024;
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
        ResponseFactoryInterface $responseFactory,
        #[\SensitiveParameter]
        private ?PrivateKey $signingKey = null,
        private SignatureAlgorithm $signatureAlgorithm = SignatureAlgorithm::RsaSha256,
        private DocumentLoader $loader = new DocumentLoader(self::DEFAULT_MAX_BYTES),
    ) {
        parent::__construct($responseFactory);
    }

    /**
     * Returns a 302 response, with any XML signature of the message left out of the query string.
     */
    #[\Override]
    public function encode(\DOMElement $message, string $destination, string $relayState = ''): ResponseInterface
    {
        $parameter = $this->outboundParameter($message);
        $this->assertDestination($destination, self::PARAMETER_NAMES);
        $copy = $message->ownerDocument?->cloneNode(true);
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

        if ('' !== $relayState) {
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

        return $this->redirectResponse($destination, $query);
    }

    #[\Override]
    public function decode(ServerRequestInterface $request): InboundMessage
    {
        if ($request->getMethod() !== 'GET') {
            throw new BindingException('An HTTP-Redirect message must arrive in a GET request.');
        }

        $parameters = $this->queryParameters($request, self::PARAMETER_NAMES);
        $isRequest = \array_key_exists(MessageParameter::Request->value, $parameters);
        $isResponse = \array_key_exists(MessageParameter::Response->value, $parameters);

        if ($isRequest === $isResponse) {
            throw new BindingException('The query string must hold one SAMLRequest or one SAMLResponse parameter.');
        }

        if (urldecode($parameters[self::ENCODING] ?? self::DEFLATE_ENCODING) !== self::DEFLATE_ENCODING) {
            throw new BindingException('The SAMLEncoding parameter names an encoding that is not supported.');
        }

        $parameter = $isRequest ? MessageParameter::Request : MessageParameter::Response;
        $xml = $this->inflate($parameter, $parameters[$parameter->value]);
        $message = $this->message($parameter, $this->loader->load($xml));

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
    private function sign(
        string $query,
        \DOMElement $message,
        string $destination,
        #[\SensitiveParameter]
        PrivateKey $key,
    ): string {
        $this->assertDestinationAttribute($message, $destination);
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
     * @throws BindingException
     */
    private function inflate(MessageParameter $parameter, string $value): string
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

        return $xml;
    }

    /**
     * @param array<string, string> $parameters
     *
     * @throws BindingException
     * @throws UnsupportedAlgorithmException
     */
    private function querySignature(MessageParameter $parameter, array $parameters): ?RedirectSignature
    {
        $isSigned = \array_key_exists(self::SIGNATURE, $parameters);
        $hasAlgorithm = \array_key_exists(self::SIGNATURE_ALGORITHM, $parameters);

        if ($isSigned !== $hasAlgorithm) {
            throw new BindingException('The Signature and SigAlg query parameters must arrive together.');
        }

        if (! $isSigned) {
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
            if (\array_key_exists($name, $parameters)) {
                $signed[] = \sprintf('%s=%s', $name, $parameters[$name]);
            }
        }

        return new RedirectSignature(implode('&', $signed), $value, $algorithm);
    }
}
