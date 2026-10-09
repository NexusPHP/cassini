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
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.5
 */
final readonly class HttpPostBinding extends AbstractUserAgentBinding implements MessageDecoderInterface, MessageEncoderInterface
{
    public const int DEFAULT_MAX_BYTES = 256 * 1024;
    private const array CONTROL_NAMES = [
        MessageParameter::Request->value,
        MessageParameter::Response->value,
        self::RELAY_STATE,
    ];

    public function __construct(
        ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        private DocumentLoader $loader = new DocumentLoader(self::DEFAULT_MAX_BYTES),
    ) {
        parent::__construct($responseFactory);
    }

    /**
     * Returns a 200 response with a form that submits itself, under a content security policy of its own.
     */
    #[\Override]
    public function encode(\DOMElement $message, string $destination, string $relayState = ''): ResponseInterface
    {
        $parameter = $this->outboundParameter($message);
        $this->assertDestination($destination);

        if ((new Element($message))->child(XmlNamespace::Signature, 'Signature') instanceof Element) {
            $this->assertDestinationAttribute($message, $destination);
        }

        $xml = (string) $message->ownerDocument?->saveXML($message);

        return $this->formResponse(
            $this->streamFactory,
            $destination,
            [$parameter->value => base64_encode($xml)],
            $relayState,
        );
    }

    #[\Override]
    public function decode(ServerRequestInterface $request): InboundMessage
    {
        if ($request->getMethod() !== 'POST') {
            throw new BindingException('An HTTP-POST message must arrive in a POST request.');
        }

        $controls = $this->formControls($request, self::CONTROL_NAMES);
        $isRequest = \array_key_exists(MessageParameter::Request->value, $controls);
        $isResponse = \array_key_exists(MessageParameter::Response->value, $controls);

        if ($isRequest === $isResponse) {
            throw new BindingException('The form must hold one SAMLRequest or one SAMLResponse control.');
        }

        $parameter = $isRequest ? MessageParameter::Request : MessageParameter::Response;
        $encoded = $controls[$parameter->value];

        // Base64 text is a third longer than the message, and senders may wrap its lines.
        if (\strlen($encoded) > 2 * $this->loader->maxBytes) {
            throw new BindingException(\sprintf(
                'Form control %s does not hold a message of at most %d bytes.',
                $parameter->value,
                $this->loader->maxBytes,
            ));
        }

        $xml = base64_decode($encoded, true);

        if (false === $xml || '' === $xml) {
            throw new BindingException(\sprintf('Form control %s is not valid base64.', $parameter->value));
        }

        return new InboundMessage(
            Binding::HttpPost,
            $this->message($parameter, $this->loader->load($xml)),
            $controls[self::RELAY_STATE] ?? null,
        );
    }
}
