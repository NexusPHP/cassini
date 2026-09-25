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

namespace Nexus\Cassini\Tests\Xml;

use Nexus\Cassini\Assertion\Advice;
use Nexus\Cassini\Assertion\Assertion;
use Nexus\Cassini\Assertion\Attribute;
use Nexus\Cassini\Assertion\AttributeStatement;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Metadata\Endpoint;
use Nexus\Cassini\Metadata\EntityDescriptor;
use Nexus\Cassini\Metadata\IdpSsoDescriptor;
use Nexus\Cassini\Protocol\ArtifactResponse;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use Nexus\Cassini\Xml\Signature\Signer;
use Nexus\Cassini\Xml\XmlNamespace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(ElementBuilder::class)]
final class NamespaceFidelityTest extends TestCase
{
    /**
     * @param list<string> $fragments
     */
    #[DataProvider('provideImportedContentKeepsItsNamesAfterSerializationCases')]
    public function testImportedContentKeepsItsNamesAfterSerialization(array $fragments): void
    {
        $samples = new Samples();
        $document = new \DOMDocument();
        $builder = ElementBuilder::appendTo($document, XmlNamespace::Protocol, 'Extensions');
        $nested = ElementBuilder::appendTo($builder->node, XmlNamespace::Assertion, 'Advice');
        $expected = [];

        foreach ($fragments as $index => $fragment) {
            $element = $samples->element($fragment);
            $expected = [...$expected, ...$this->names($element->node)];
            (0 === $index % 2 ? $builder : $nested)->import($element);
        }

        $reloaded = (new DocumentLoader())->load((string) $document->saveXML());
        $actual = [];

        foreach ([$reloaded->documentElement, $reloaded->documentElement?->firstElementChild] as $parent) {
            foreach ($parent->childNodes ?? [] as $child) {
                if ($child instanceof \DOMElement && 'Advice' !== $child->localName) {
                    $actual = [...$actual, ...$this->names($child)];
                }
            }
        }

        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function provideImportedContentKeepsItsNamesAfterSerializationCases(): iterable
    {
        yield 'one prefix for three namespaces' => [[
            '<E xmlns="urn:1" xmlns:q="urn:q1" q:k="1"/>',
            '<E xmlns="urn:2" xmlns:q="urn:q2" q:k="2"/>',
            '<E xmlns="urn:3" xmlns:q="urn:q3" q:k="3"/>',
        ]];

        yield 'swapped generated prefixes' => [[
            '<ns0:Y xmlns:ns0="urn:one" xmlns:ns1="urn:zero" ns1:w="W"/>',
            '<ns0:X xmlns:ns0="urn:zero" xmlns:ns1="urn:one" ns1:z="Z"><ns1:In ns0:a="1"/></ns0:X>',
        ]];

        yield 'a prefix of the library bound to another namespace' => [[
            '<saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:1.0:assertion" xmlns:s2="urn:oasis:names:tc:SAML:2.0:assertion"><s2:Embedded/></saml:Assertion>',
            '<samlp:Thing xmlns:samlp="urn:other"><q:Back xmlns:q="urn:oasis:names:tc:SAML:2.0:protocol"/></samlp:Thing>',
        ]];

        yield 'a prefix redefined inside one element' => [[
            '<e:ext xmlns:e="urn:e"><x:in xmlns:x="urn:x" xmlns:e="urn:types" xsi:type="e:Bar"><y:deep xmlns:y="urn:e"/></x:in></e:ext>',
        ]];

        yield 'unqualified beside a default namespace' => [[
            '<Detail xmlns=""><Inner/></Detail>',
            '<E xmlns="urn:1"><F/><G xmlns=""/></E>',
        ]];

        yield 'text, comment and character data' => [[
            '<x:E xmlns:x="urn:1">a<!--c--><x:F><![CDATA[<raw>]]></x:F>b</x:E>',
        ]];
    }

    public function testATypeNameKeepsTheNamespaceOfAnOuterDeclaration(): void
    {
        $samples = new Samples();
        $outer = $samples->element(<<<'XML'
            <o:Outer xmlns:o="urn:o" xmlns:t="urn:types" xmlns="urn:default">
              <o:Prefixed xsi:type="t:Foo"/>
              <o:Unprefixed xsi:type="Bar"/>
            </o:Outer>
            XML);
        $document = new \DOMDocument();
        ElementBuilder::appendTo($document, XmlNamespace::Assertion, 'AttributeValue')->importAll(...$outer->childElements());

        $reloaded = (new DocumentLoader())->load((string) $document->saveXML())->documentElement;
        [$prefixed, $unprefixed] = (new Element($reloaded ?? new \DOMElement('x')))->childElements();

        self::assertSame('urn:types', $prefixed->node->lookupNamespaceURI('t'));
        self::assertSame('urn:default', $unprefixed->node->lookupNamespaceURI(null));
    }

    public function testForeignAttributesOnSeveralLevelsKeepTheirNamespaces(): void
    {
        $entity = new EntityDescriptor(
            'https://idp.example.com',
            [
                new IdpSsoDescriptor(
                    [
                        new Endpoint(
                            Binding::HttpRedirect,
                            'https://idp.example.com/sso',
                            otherAttributes: ['{urn:c}baz' => '3', '{urn:a}foo' => '4'],
                        ),
                    ],
                    otherAttributes: ['{urn:b}bar' => '2'],
                ),
            ],
            id: '_entity',
            otherAttributes: ['{urn:a}foo' => '1'],
        );
        $document = new \DOMDocument();
        $root = $entity->toXml($document);
        (new Signer())->sign($root, (new Keys())->rsaPrivateKey());

        $reloaded = (new DocumentLoader())->load((string) $document->saveXML());
        $read = EntityDescriptor::fromXml(new Element($reloaded->documentElement ?? new \DOMElement('x')));

        self::assertSame(['{urn:a}foo' => '1'], $read->otherAttributes);
        self::assertSame(['{urn:b}bar' => '2'], $read->idpSsoDescriptors[0]->otherAttributes);
        self::assertSame(
            ['{urn:c}baz' => '3', '{urn:a}foo' => '4'],
            $read->idpSsoDescriptors[0]->singleSignOnServices[0]->otherAttributes,
        );

        (new SignatureVerifier())->verify($reloaded->documentElement ?? new \DOMElement('x'), [(new Keys())->rsaCertificate()]);
    }

    public function testAnUnprefixedElementStaysUnprefixedUnderAnAncestorThatBindsItsNamespace(): void
    {
        $keys = new Keys();
        $inner = (new DocumentLoader())->load(<<<'XML'
            <samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" ID="_inner" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
              <Issuer xmlns="urn:oasis:names:tc:SAML:2.0:assertion">https://idp.example.com</Issuer>
              <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
              <Assertion xmlns="urn:oasis:names:tc:SAML:2.0:assertion" ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><Issuer>https://idp.example.com</Issuer></Assertion>
            </samlp:Response>
            XML);
        $response = $inner->documentElement;
        \assert($response instanceof \DOMElement);
        (new Signer())->sign($response, $keys->rsaPrivateKey());

        $outer = new \DOMDocument();
        (new ArtifactResponse(
            '_outer',
            new \DateTimeImmutable('2026-09-15T12:00:01Z'),
            new Status(),
            message: new Element($response),
        ))->toXml($outer);

        $reloaded = (new DocumentLoader())->load((string) $outer->saveXML());
        $read = ArtifactResponse::fromXml(new Element($reloaded->documentElement ?? new \DOMElement('x')));

        self::assertNotNull($read->message);
        self::assertSame('Issuer', $read->message->node->firstElementChild?->nodeName);
        self::assertStringContainsString('<Issuer xmlns="urn:oasis:names:tc:SAML:2.0:assertion">', (string) $outer->saveXML());

        (new SignatureVerifier())->verify($read->message->node, [$keys->rsaCertificate()]);
    }

    public function testAnImportedMessageKeepsItsNamespaceAndItsSignature(): void
    {
        $keys = new Keys();
        $inner = new \DOMDocument();
        $response = (new Response(
            '_inner',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new Status(),
            assertions: [
                new Assertion(
                    '_a',
                    new \DateTimeImmutable('2026-09-15T12:00:00Z'),
                    new NameId('https://idp.example.com'),
                    advice: new Advice(others: [(new Samples())->element('<E xmlns="urn:1" xmlns:samlp="urn:EVIL" samlp:k="1"/>')]),
                    attributeStatements: [
                        new AttributeStatement([
                            new Attribute('role', [
                                (new Samples())->element(
                                    '<saml:AttributeValue><w xmlns="urn:v" xmlns:samlp="urn:EVIL" xsi:type="samlp:T"/></saml:AttributeValue>',
                                ),
                            ]),
                        ]),
                    ],
                ),
            ],
        ))->toXml($inner);
        (new Signer())->sign($response, $keys->rsaPrivateKey());

        $outer = new \DOMDocument();
        (new ArtifactResponse(
            '_outer',
            new \DateTimeImmutable('2026-09-15T12:00:01Z'),
            new Status(),
            message: new Element($response),
        ))->toXml($outer);

        $reloaded = (new DocumentLoader())->load((string) $outer->saveXML());
        $read = ArtifactResponse::fromXml(new Element($reloaded->documentElement ?? new \DOMElement('x')));

        self::assertNotNull($read->message);
        self::assertTrue($read->message->is(XmlNamespace::Protocol, 'Response'));

        (new SignatureVerifier())->verify($read->message->node, [$keys->rsaCertificate()]);

        $value = Response::fromXml($read->message)->assertions[0]->attributeStatements[0]->attributes[0]->values[0];

        self::assertInstanceOf(Element::class, $value);
        self::assertSame('urn:EVIL', $value->childElements()[0]->node->lookupNamespaceURI('samlp'));
    }

    /**
     * @return list<string>
     */
    private function names(\DOMNode $node): array
    {
        if (! $node instanceof \DOMElement) {
            return \in_array($node->nodeType, [\XML_TEXT_NODE, \XML_CDATA_SECTION_NODE], true)
                ? [\sprintf('text:%s', (string) $node->nodeValue)]
                : [];
        }

        $names = [\sprintf('{%s}%s', (string) $node->namespaceURI, (string) $node->localName)];
        $type = $node->getAttributeNS(XmlNamespace::SchemaInstance->value, 'type');

        if (str_contains($type, ':')) {
            $names[] = \sprintf('type:{%s}', (string) $node->lookupNamespaceURI((string) strstr($type, ':', true)));
        }

        foreach ($node->attributes as $attribute) {
            $names[] = \sprintf('@{%s}%s=%s', (string) $attribute->namespaceURI, $attribute->localName, $attribute->nodeValue);
        }

        foreach ($node->childNodes as $child) {
            $names = [...$names, ...$this->names($child)];
        }

        return $names;
    }
}
