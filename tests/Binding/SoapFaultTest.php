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

namespace Nexus\Cassini\Tests\Binding;

use Nexus\Cassini\Binding\SoapFault;
use Nexus\Cassini\Binding\SoapFaultCode;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(SoapFault::class)]
#[CoversClass(SoapFaultCode::class)]
final class SoapFaultTest extends TestCase
{
    private const string FAULT = <<<'XML'
        <SOAP-ENV:Fault xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/">
          <faultcode>SOAP-ENV:Client</faultcode>
          <faultstring>Bad &amp; wrong</faultstring>
          <faultactor>urn:example:proxy</faultactor>
          <detail><ext:Why xmlns:ext="urn:example:ext">x</ext:Why></detail>
        </SOAP-ENV:Fault>
        XML;

    public function testAFaultIsReadAndWrittenAgain(): void
    {
        $fault = SoapFault::fromXml((new Samples())->element(self::FAULT));

        self::assertSame('SOAP-ENV:Client', $fault->code);
        self::assertSame('Bad & wrong', $fault->reason);
        self::assertSame('urn:example:proxy', $fault->actor);
        self::assertNotNull($fault->detail);
        self::assertSame('ext:Why', $fault->detail->node->nodeName);
        self::assertSame(
            (new Samples())->compact(self::FAULT),
            (new Samples())->serialize($fault->toXml(new \DOMDocument())),
        );
    }

    #[DataProvider('provideTheCodesOfSoap11AreWrittenAsQualifiedNamesCases')]
    public function testTheCodesOfSoap11AreWrittenAsQualifiedNames(SoapFaultCode $code, string $expected): void
    {
        $xml = (new Samples())->serialize((new SoapFault($code, 'r'))->toXml(new \DOMDocument()));

        self::assertSame(
            (new Samples())->compact($expected),
            $xml,
        );
    }

    /**
     * @return iterable<string, array{SoapFaultCode, string}>
     */
    public static function provideTheCodesOfSoap11AreWrittenAsQualifiedNamesCases(): iterable
    {
        $soap = 'xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"';

        yield 'VersionMismatch' => [
            SoapFaultCode::VersionMismatch,
            \sprintf('<SOAP-ENV:Fault %s><faultcode>SOAP-ENV:VersionMismatch</faultcode><faultstring>r</faultstring></SOAP-ENV:Fault>', $soap),
        ];

        yield 'MustUnderstand' => [
            SoapFaultCode::MustUnderstand,
            \sprintf('<SOAP-ENV:Fault %s><faultcode>SOAP-ENV:MustUnderstand</faultcode><faultstring>r</faultstring></SOAP-ENV:Fault>', $soap),
        ];

        yield 'Client' => [
            SoapFaultCode::Client,
            \sprintf('<SOAP-ENV:Fault %s><faultcode>SOAP-ENV:Client</faultcode><faultstring>r</faultstring><detail/></SOAP-ENV:Fault>', $soap),
        ];

        yield 'Server' => [
            SoapFaultCode::Server,
            \sprintf('<SOAP-ENV:Fault %s><faultcode>SOAP-ENV:Server</faultcode><faultstring>r</faultstring><detail/></SOAP-ENV:Fault>', $soap),
        ];
    }

    public function testACodeOfAnotherNodeIsWrittenAsItIs(): void
    {
        $xml = (new Samples())->serialize((new SoapFault('soap:Client.Authentication', 'r'))->toXml(new \DOMDocument()));

        self::assertStringContainsString('<faultcode>soap:Client.Authentication</faultcode>', $xml);
        self::assertStringNotContainsString('<detail', $xml);
    }

    public function testAFaultWithoutTextsReadsAsEmpty(): void
    {
        $fault = SoapFault::fromXml((new Samples())->element(
            '<SOAP-ENV:Fault xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"><SOAP-ENV:faultcode>q</SOAP-ENV:faultcode><detail/></SOAP-ENV:Fault>',
        ));

        self::assertSame('', $fault->code);
        self::assertSame('', $fault->reason);
        self::assertNull($fault->actor);
        self::assertNull($fault->detail);
        self::assertSame(': ', $fault->summary());
    }

    public function testAChildOfAnotherNamespaceIsSkipped(): void
    {
        $fault = SoapFault::fromXml((new Samples())->element(
            '<SOAP-ENV:Fault xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"><x:faultcode xmlns:x="urn:x">no</x:faultcode><faultcode>c</faultcode><faultstring>r</faultstring></SOAP-ENV:Fault>',
        ));

        self::assertSame('c', $fault->code);
        self::assertSame('r', $fault->reason);
    }

    public function testMarkupInTheReasonIsReadAsItsText(): void
    {
        $fault = SoapFault::fromXml((new Samples())->element(
            '<SOAP-ENV:Fault xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/"><faultcode>c</faultcode><faultstring>x<b>y</b>z</faultstring></SOAP-ENV:Fault>',
        ));

        self::assertSame('xyz', $fault->reason);
    }

    public function testAnElementThatIsNotAFaultIsRefused(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <SOAP-ENV:Fault> element, got <samlp:Status>.');

        SoapFault::fromXml((new Samples())->element('<samlp:Status/>'));
    }

    public function testTheSummaryCutsEachPartToTwoHundredCharacters(): void
    {
        $summary = (new SoapFault(str_repeat('é', 201), str_repeat('日', 201)))->summary();

        self::assertSame(\sprintf('%s: %s', str_repeat('é', 200), str_repeat('日', 200)), $summary);
        self::assertTrue(mb_check_encoding($summary, 'UTF-8'));
    }

    public function testTheSummaryReplacesEveryControlAndLineSeparator(): void
    {
        $summary = (new SoapFault(SoapFaultCode::Server, "a\tb\r\nc\x7Fd\u{85}e\u{2028}f\u{2029}g"))->summary();

        self::assertSame('SOAP-ENV:Server: a b c d e f g', $summary);
    }
}
