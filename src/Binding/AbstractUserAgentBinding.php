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
use Nexus\Cassini\Xml\Element;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Binding that carries its parameters through the user agent, in a query string or in a form.
 *
 * @internal
 */
abstract readonly class AbstractUserAgentBinding
{
    /**
     * Content security policy source of the script that submits a form.
     */
    public const string SCRIPT_HASH = 'sha256-8lDeP0UDwCO6/RhblgeH/ctdBzjVpJxrXizsnIk3cEQ=';

    protected const string RELAY_STATE = 'RelayState';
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

    public function __construct(protected ResponseFactoryInterface $responseFactory)
    {
    }

    /**
     * @throws BindingException
     */
    protected function outboundParameter(\DOMElement $message): MessageParameter
    {
        $parameter = MessageParameter::fromMessage($message);

        if ($message->ownerDocument?->documentElement !== $message) {
            throw new BindingException(\sprintf('Message <%s> must be the document element.', $message->nodeName));
        }

        return $parameter;
    }

    /**
     * @param list<string> $names Parameter names that the destination must not hold already
     *
     * @throws BindingException
     */
    protected function assertDestination(string $destination, array $names = []): void
    {
        $parts = parse_url($destination);
        $isHttp = \is_array($parts)
            && \array_key_exists('host', $parts)
            && \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true);

        // Browsers drop control characters and read a backslash as a slash, so the host can differ from parse_url().
        if (! $isHttp || preg_match('/\A[^\x00-\x20\x7F#\\\\\x{FFFE}\x{FFFF}]*\z/u', $destination) !== 1) {
            throw new BindingException('The destination must be an absolute http or https URL without a fragment.');
        }

        $held = array_key_first($this->rawParameters($parts['query'] ?? '', $names));

        if (null !== $held) {
            throw new BindingException(\sprintf('The destination must not hold the %s parameter.', $held));
        }
    }

    /**
     * @throws BindingException
     */
    protected function assertDestinationAttribute(\DOMElement $message, string $destination): void
    {
        // SAML bindings §3.4.5.2 and §3.5.5.2: a signed message names the URL it is sent to.
        if ($message->getAttribute('Destination') !== $destination) {
            throw new BindingException(\sprintf(
                'Signed message <%s> must have the Destination "%s".',
                $message->nodeName,
                $destination,
            ));
        }
    }

    /**
     * Returns a 302 response to the destination with the query appended, under the cache headers of the bindings.
     */
    protected function redirectResponse(string $destination, string $query): ResponseInterface
    {
        if (! str_contains($destination, '?')) {
            $separator = '?';
        } else {
            $separator = str_ends_with($destination, '?') || str_ends_with($destination, '&') ? '' : '&';
        }

        return $this->responseFactory->createResponse(302)
            ->withHeader('Location', \sprintf('%s%s%s', $destination, $separator, $query))
            ->withHeader('Cache-Control', 'no-cache, no-store')
            ->withHeader('Pragma', 'no-cache')
        ;
    }

    /**
     * Returns a 200 response with a form that submits itself to the destination, under a policy that permits only
     * its script.
     *
     * @param array<string, string> $controls Values of the hidden controls keyed by name
     *
     * @throws BindingException
     */
    protected function formResponse(
        StreamFactoryInterface $streamFactory,
        string $destination,
        array $controls,
        string $relayState,
    ): ResponseInterface {
        if ('' !== $relayState) {
            // An HTML form cannot return a control character, a line break or a non-character unchanged.
            if (preg_match('/\A[^\x00-\x1F\x7F\x{FFFE}\x{FFFF}]*\z/u', $relayState) !== 1) {
                throw new BindingException('The relay state must be UTF-8 text without control characters.');
            }

            $controls[self::RELAY_STATE] = $relayState;
        }

        $inputs = [];

        foreach ($controls as $name => $value) {
            $inputs[] = \sprintf(self::CONTROL, $name, htmlspecialchars($value, \ENT_QUOTES, 'UTF-8'));
        }

        $page = \sprintf(
            self::PAGE,
            htmlspecialchars($destination, \ENT_QUOTES, 'UTF-8'),
            implode("\n", $inputs),
            self::SCRIPT,
        );
        $policy = \sprintf('default-src \'none\'; script-src \'%s\'', self::SCRIPT_HASH);

        return $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'text/html; charset=UTF-8')
            ->withHeader('Content-Security-Policy', $policy)
            ->withHeader('Cache-Control', 'no-cache, no-store')
            ->withHeader('Pragma', 'no-cache')
            ->withBody($streamFactory->createStream($page))
        ;
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, string> Values of the named parameters as received, still URL-encoded
     *
     * @throws BindingException
     */
    protected function queryParameters(ServerRequestInterface $request, array $names): array
    {
        // PSR-7 URIs may re-encode the query, and a query signature covers it as the sender encoded it.
        $query = $request->getServerParams()['QUERY_STRING'] ?? '';
        $query = \is_string($query) && '' !== $query ? $query : $request->getUri()->getQuery();

        return $this->rawParameters($query, $names);
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, string> Values of the named controls that are not empty
     *
     * @throws BindingException
     */
    protected function formControls(ServerRequestInterface $request, array $names): array
    {
        $body = $request->getParsedBody();

        if (! \is_array($body) || [] === $body) {
            $body = array_map(urldecode(...), $this->rawParameters((string) $request->getBody(), $names));
        }

        $controls = [];

        foreach ($names as $name) {
            $value = $body[$name] ?? '';

            if (! \is_string($value)) {
                throw new BindingException(\sprintf('Form control %s must hold one value.', $name));
            }

            if ('' !== $value) {
                $controls[$name] = $value;
            }
        }

        return $controls;
    }

    /**
     * @throws BindingException
     */
    protected function message(MessageParameter $parameter, \DOMDocument $document): Element
    {
        $root = $document->documentElement;
        \assert($root instanceof \DOMElement);

        if (MessageParameter::fromMessage($root) !== $parameter) {
            throw new BindingException(\sprintf(
                'Element <%s> must not arrive in the %s parameter.',
                $root->nodeName,
                $parameter->value,
            ));
        }

        return new Element($root);
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, string> Values of the named parameters as received, still URL-encoded
     *
     * @throws BindingException
     */
    private function rawParameters(string $query, array $names): array
    {
        $parameters = [];

        for ($pair = strtok($query, '&'); false !== $pair; $pair = strtok('&')) {
            $parts = explode('=', $pair, 2);
            // PHP reads an encoded name, a leading space, an array suffix and a NUL tail as the plain name.
            $decoded = ltrim(urldecode($parts[0]));
            $name = substr($decoded, 0, strcspn($decoded, "[\0"));

            if (! \in_array($name, $names, true)) {
                continue;
            }

            if ($parts[0] !== $name) {
                throw new BindingException(\sprintf('Parameter %s has an ambiguous spelling.', $name));
            }

            if (\array_key_exists($name, $parameters)) {
                throw new BindingException(\sprintf('Parameter %s is repeated.', $name));
            }

            $parameters[$name] = $parts[1] ?? '';
        }

        return $parameters;
    }
}
