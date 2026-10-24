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
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * SAML requester of the SOAP binding.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.2
 */
final readonly class SoapRequester extends AbstractRequester
{
    private const string SOAP_ACTION = '"http://www.oasis-open.org/committees/security"';

    public function __construct(
        ClientInterface $client,
        RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        DocumentLoader $loader = new DocumentLoader(self::DEFAULT_MAX_BYTES),
    ) {
        parent::__construct($client, $requestFactory, $loader);
    }

    /**
     * Sends the request to the endpoint and returns the response of the responder, not yet verified.
     *
     * @param \DOMElement $request Document element of a finished request
     *
     * @throws ClientExceptionInterface
     * @throws ExceptionInterface
     */
    public function send(\DOMElement $request, string $endpoint, Element ...$headers): InboundMessage
    {
        if (MessageParameter::fromMessage($request) !== MessageParameter::Request) {
            throw new BindingException(\sprintf('Element <%s> is not a SAML request.', $request->nodeName));
        }

        if ($request->ownerDocument?->documentElement !== $request) {
            throw new BindingException(\sprintf('Message <%s> must be the document element.', $request->nodeName));
        }

        $this->assertEndpoint($endpoint);
        $document = new \DOMDocument('1.0', 'UTF-8');
        (new SoapEnvelope(new Element($request), array_values($headers)))->toXml($document);

        $httpResponse = $this->client->sendRequest(
            $this->requestFactory->createRequest('POST', $endpoint)
                ->withHeader('Content-Type', 'text/xml; charset=UTF-8')
                ->withHeader('SOAPAction', self::SOAP_ACTION)
                ->withHeader('Cache-Control', 'no-cache, no-store')
                ->withHeader('Pragma', 'no-cache')
                ->withBody($this->streamFactory->createStream((string) $document->saveXML())),
        );
        $status = $httpResponse->getStatusCode();

        // SAML bindings §3.2.3.3: a SAML response arrives with 200 and a SOAP fault with 500.
        if (200 !== $status && 500 !== $status) {
            throw new BindingException(\sprintf('The SOAP responder answered with the status %d.', $status));
        }

        try {
            $envelope = SoapEnvelope::fromXml($this->load($httpResponse));
        } catch (XmlException $exception) {
            if (500 === $status) {
                throw new BindingException(
                    'The SOAP responder answered with the status 500 and no fault.',
                    previous: $exception,
                );
            }

            throw $exception;
        }

        if ($envelope->body->is(XmlNamespace::Soap, 'Fault')) {
            throw new BindingException(\sprintf(
                'The SOAP responder returned the fault %s',
                SoapFault::fromXml($envelope->body)->summary(),
            ));
        }

        if (500 === $status) {
            throw new BindingException('The SOAP responder answered with the status 500 and no fault.');
        }

        $mandatory = $envelope->mandatoryHeaders()[0] ?? null;

        if ($mandatory instanceof Element) {
            throw new BindingException(\sprintf(
                'Mandatory SOAP header <%s> is not supported.',
                $mandatory->node->nodeName,
            ));
        }

        if (MessageParameter::fromMessage($envelope->body->node) !== MessageParameter::Response) {
            throw new BindingException(\sprintf(
                'Element <%s> is not a SAML response.',
                $envelope->body->node->nodeName,
            ));
        }

        return new InboundMessage(Binding::Soap, $envelope->body);
    }
}
