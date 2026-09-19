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

    /**
     * Content security policy source of the script that submits the form.
     */
    public const string SCRIPT_HASH = 'sha256-8lDeP0UDwCO6/RhblgeH/ctdBzjVpJxrXizsnIk3cEQ=';

    private const string SCRIPT = 'document.forms[0].submit();';
    private const string CONTROL = '<input type="hidden" name="%s" value="%s"/>';
    private const string PAGE = <<<'HTML'
        <!DOCTYPE html>
        <html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en">
        <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>
        <title>Continue</title>
        </head>
        <body>
        <form method="post" action="%s">
        <div>
        %s
        </div>
        <p>If this page stays open, select Continue.</p>
        <p><input type="submit" value="Continue"/></p>
        </form>
        <script type="text/javascript">%s</script>
        </body>
        </html>
        HTML;

    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        DocumentLoader $loader = new DocumentLoader(self::DEFAULT_MAX_BYTES),
    ) {
        parent::__construct($loader);
    }

    /**
     * Returns a 200 response with a form that submits itself, under a content security policy of its own.
     */
    #[\Override]
    public function encode(\DOMElement $message, string $destination, ?string $relayState = null): ResponseInterface
    {
        $parameter = $this->outboundParameter($message);
        $this->assertDestination($destination);

        if ((new Element($message))->child(XmlNamespace::Signature, 'Signature') instanceof Element) {
            $this->assertDestinationAttribute($message, $destination);
        }

        $xml = (string) $message->ownerDocument?->saveXML($message);
        $controls = [\sprintf(self::CONTROL, $parameter->value, base64_encode($xml))];

        if (null !== $relayState && '' !== $relayState) {
            // An HTML form cannot return a control character or a line break unchanged.
            if (preg_match('/\A[^\x00-\x1F\x7F]*\z/u', $relayState) !== 1) {
                throw new BindingException('The relay state must be UTF-8 text without control characters.');
            }

            $controls[] = \sprintf(self::CONTROL, self::RELAY_STATE, $this->escape($relayState));
        }

        $page = \sprintf(self::PAGE, $this->escape($destination), implode("\n", $controls), self::SCRIPT);
        $policy = \sprintf('default-src \'none\'; script-src \'%s\'', self::SCRIPT_HASH);

        return $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'text/html; charset=UTF-8')
            ->withHeader('Content-Security-Policy', $policy)
            ->withHeader('Cache-Control', 'no-cache, no-store')
            ->withHeader('Pragma', 'no-cache')
            ->withBody($this->streamFactory->createStream($page))
        ;
    }

    #[\Override]
    public function decode(ServerRequestInterface $request): InboundMessage
    {
        if ($request->getMethod() !== 'POST') {
            throw new BindingException('An HTTP-POST message must arrive in a POST request.');
        }

        $body = $request->getParsedBody();

        if (! \is_array($body) || [] === $body) {
            $names = [MessageParameter::Request->value, MessageParameter::Response->value, self::RELAY_STATE];
            $body = array_map(urldecode(...), $this->rawParameters((string) $request->getBody(), $names));
        }

        $isRequest = $this->control($body, MessageParameter::Request->value) !== null;
        $isResponse = $this->control($body, MessageParameter::Response->value) !== null;

        if ($isRequest === $isResponse) {
            throw new BindingException('The form must hold one SAMLRequest or one SAMLResponse control.');
        }

        $parameter = $isRequest ? MessageParameter::Request : MessageParameter::Response;
        $encoded = (string) $this->control($body, $parameter->value);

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
            $this->parse($parameter, $xml),
            $this->control($body, self::RELAY_STATE),
        );
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, \ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @throws BindingException
     */
    private function control(array $body, string $name): ?string
    {
        $value = $body[$name] ?? '';

        if (! \is_string($value)) {
            throw new BindingException(\sprintf('Form control %s must hold one value.', $name));
        }

        return '' === $value ? null : $value;
    }
}
