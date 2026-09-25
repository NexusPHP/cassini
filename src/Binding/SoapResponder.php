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

use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Exception\ExceptionInterface;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * SAML responder of the SOAP binding.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.2
 */
final readonly class SoapResponder
{
    public const int DEFAULT_MAX_BYTES = 256 * 1024;

    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        private DocumentLoader $loader = new DocumentLoader(self::DEFAULT_MAX_BYTES),
    ) {
    }

    /**
     * Reads the request from the SOAP envelope of the HTTP request, not yet verified.
     *
     * @throws ExceptionInterface
     */
    public function decode(ServerRequestInterface $request): InboundMessage
    {
        if ($request->getMethod() !== 'POST') {
            throw new BindingException('A SOAP message must arrive in a POST request.');
        }

        $root = $this->loader->load((string) $request->getBody())->documentElement;
        \assert($root instanceof \DOMElement);
        $envelope = SoapEnvelope::fromXml(new Element($root));
        $mandatory = $envelope->mandatoryHeaders()[0] ?? null;

        if ($mandatory instanceof Element) {
            throw new BindingException(\sprintf(
                'Mandatory SOAP header <%s> is not supported.',
                $mandatory->node->nodeName,
            ));
        }

        if (MessageParameter::fromMessage($envelope->body->node) !== MessageParameter::Request) {
            throw new BindingException(\sprintf(
                'Element <%s> is not a SAML request.',
                $envelope->body->node->nodeName,
            ));
        }

        return new InboundMessage(Binding::Soap, $envelope->body);
    }

    /**
     * Returns a 200 response with the SAML response in a SOAP envelope.
     *
     * @param \DOMElement $response Document element of a finished response
     *
     * @throws ExceptionInterface
     */
    public function respond(\DOMElement $response, Element ...$headers): ResponseInterface
    {
        if (MessageParameter::fromMessage($response) !== MessageParameter::Response) {
            throw new BindingException(\sprintf('Element <%s> is not a SAML response.', $response->nodeName));
        }

        if ($response->ownerDocument?->documentElement !== $response) {
            throw new BindingException(\sprintf('Message <%s> must be the document element.', $response->nodeName));
        }

        return $this->response(200, new SoapEnvelope(new Element($response), array_values($headers)));
    }

    /**
     * Returns a 500 response with a SOAP fault (SAML bindings §3.2.3.3).
     *
     * @throws BindingException
     */
    public function fault(SoapFaultCode $code, string $reason): ResponseInterface
    {
        if (preg_match('/\A[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F]*\z/u', $reason) !== 1) {
            throw new BindingException('The reason of a fault must be UTF-8 text without control characters.');
        }

        $fault = (new SoapFault($code, $reason))->toXml(new \DOMDocument('1.0', 'UTF-8'));

        return $this->response(500, new SoapEnvelope(new Element($fault)));
    }

    private function response(int $status, SoapEnvelope $envelope): ResponseInterface
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $envelope->toXml($document);

        return $this->responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'text/xml; charset=UTF-8')
            ->withHeader('Cache-Control', 'no-cache, no-store, must-revalidate, private')
            ->withHeader('Pragma', 'no-cache')
            ->withBody($this->streamFactory->createStream((string) $document->saveXML()))
        ;
    }
}
