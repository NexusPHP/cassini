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
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;

/**
 * Binding that carries a SAML protocol message in a parameter through the user agent.
 *
 * @internal
 */
abstract readonly class AbstractUserAgentBinding
{
    protected const string RELAY_STATE = 'RelayState';

    public function __construct(protected DocumentLoader $loader)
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
     * @throws BindingException
     */
    protected function assertDestination(string $destination): void
    {
        $parts = parse_url($destination);
        $isHttp = \is_array($parts)
            && isset($parts['host'])
            && \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true);

        // Browsers drop control characters and read a backslash as a slash, so the host can differ from parse_url().
        if (! $isHttp || preg_match('/\A[^\x00-\x20\x7F#\\\]*\z/u', $destination) !== 1) {
            throw new BindingException('The destination must be an absolute http or https URL without a fragment.');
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
     * @param list<string> $names
     *
     * @return array<string, string> Values of the named parameters as received, still URL-encoded
     *
     * @throws BindingException
     */
    protected function rawParameters(string $query, array $names): array
    {
        $parameters = [];

        foreach (explode('&', $query) as $pair) {
            $parts = explode('=', $pair, 2);
            // PHP reads an encoded name, a leading space and an array suffix as the plain name.
            $name = explode('[', ltrim(urldecode($parts[0])))[0];

            if (! \in_array($name, $names, true)) {
                continue;
            }

            if ($parts[0] !== $name) {
                throw new BindingException(\sprintf('Parameter %s has an ambiguous spelling.', $name));
            }

            if (isset($parameters[$name])) {
                throw new BindingException(\sprintf('Parameter %s is repeated.', $name));
            }

            $parameters[$name] = $parts[1] ?? '';
        }

        return $parameters;
    }

    /**
     * @throws BindingException
     * @throws XmlException
     */
    protected function parse(MessageParameter $parameter, string $xml): Element
    {
        $root = $this->loader->load($xml)->documentElement;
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
}
