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

namespace Nexus\Cassini\Tests\Protocol;

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\Status;
use Nexus\Cassini\Protocol\StatusCode;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Status::class)]
final class StatusTest extends TestCase
{
    private const string FULL = <<<'XML'
        <samlp:Status xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol">
          <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Responder">
            <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:AuthnFailed">
              <samlp:StatusCode Value="urn:example:status:locked"/>
            </samlp:StatusCode>
          </samlp:StatusCode>
          <samlp:StatusMessage>Wrong password &amp; locked</samlp:StatusMessage>
          <samlp:StatusDetail xmlns:ext="urn:example:ext">
            <ext:Attempts xmlns:ext="urn:example:ext">3</ext:Attempts>
            <ext:Until xmlns:ext="urn:example:ext">2026-09-15T13:00:00Z</ext:Until>
          </samlp:StatusDetail>
        </samlp:Status>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::FULL);
        $status = Status::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($status->toXml(new \DOMDocument())));
        self::assertSame(StatusCode::Responder, $status->code);
        self::assertSame([StatusCode::AuthnFailed, 'urn:example:status:locked'], $status->subCodes);
        self::assertSame('Wrong password & locked', $status->message);
        self::assertCount(2, $status->details);
        self::assertSame('3', $status->details[0]->text());
        self::assertSame('Until', $status->details[1]->node->localName);
    }

    public function testToXml(): void
    {
        $samples = new Samples();
        $status = new Status(
            StatusCode::Responder,
            [StatusCode::AuthnFailed, 'urn:example:status:locked'],
            'Wrong password & locked',
            [
                $samples->element('<ext:Attempts xmlns:ext="urn:example:ext">3</ext:Attempts>'),
                $samples->element('<ext:Until xmlns:ext="urn:example:ext">2026-09-15T13:00:00Z</ext:Until>'),
            ],
        );

        self::assertSame($samples->compact(self::FULL), $samples->serialize($status->toXml(new \DOMDocument())));
    }

    public function testDefaultIsSuccess(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new Status())->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <samlp:Status xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol">
              <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
            </samlp:Status>
            XML), $xml);

        $status = Status::fromXml($samples->element($xml));

        self::assertSame(StatusCode::Success, $status->code);
        self::assertSame([], $status->subCodes);
        self::assertNull($status->message);
        self::assertSame([], $status->details);
    }

    public function testUnknownSubCodeIsKeptAsString(): void
    {
        $samples = new Samples();
        $status = new Status(StatusCode::Requester, ['urn:example:status:custom']);

        $read = Status::fromXml($samples->element($samples->serialize($status->toXml(new \DOMDocument()))));

        self::assertSame(StatusCode::Requester, $read->code);
        self::assertSame(['urn:example:status:custom'], $read->subCodes);
    }

    public function testBlankMessageAndEmptyDetailAreRead(): void
    {
        $status = Status::fromXml((new Samples())->element(<<<'XML'
            <samlp:Status>
              <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
              <samlp:StatusMessage/>
              <samlp:StatusDetail/>
            </samlp:Status>
            XML));

        self::assertSame('', $status->message);
        self::assertSame([], $status->details);
    }

    #[DataProvider('provideFromXmlRejectsCases')]
    public function testFromXmlRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        Status::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFromXmlRejectsCases(): iterable
    {
        yield 'missing code' => ['<samlp:Status/>', 'Element <samlp:Status> is missing the required <samlp:StatusCode> child.'];

        yield 'missing value' => ['<samlp:Status><samlp:StatusCode/></samlp:Status>', 'Element <samlp:StatusCode> is missing the required "Value" attribute.'];

        yield 'missing nested value' => [
            <<<'XML'
                <samlp:Status>
                  <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success">
                    <samlp:StatusCode/>
                  </samlp:StatusCode>
                </samlp:Status>
                XML,
            'Element <samlp:StatusCode> is missing the required "Value" attribute.',
        ];

        yield 'unknown top-level code' => [
            '<samlp:Status><samlp:StatusCode Value="urn:example:status:custom"/></samlp:Status>',
            'Status code "urn:example:status:custom" is not a top-level code defined by SAML 2.0.',
        ];

        yield 'second-level code at the top level' => [
            '<samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:AuthnFailed"/></samlp:Status>',
            'Status code "urn:oasis:names:tc:SAML:2.0:status:AuthnFailed" is not a top-level code defined by SAML 2.0.',
        ];

        yield 'repeated top-level code' => [
            <<<'XML'
                <samlp:Status>
                  <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Responder"/>
                  <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
                </samlp:Status>
                XML,
            'Element <samlp:Status> has more than one <samlp:StatusCode> child.',
        ];

        yield 'repeated second-level code' => [
            <<<'XML'
                <samlp:Status>
                  <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Responder">
                    <samlp:StatusCode Value="urn:a"/>
                    <samlp:StatusCode Value="urn:b"/>
                  </samlp:StatusCode>
                </samlp:Status>
                XML,
            'Element <samlp:StatusCode> has more than one <samlp:StatusCode> child.',
        ];

        yield 'repeated message' => [
            <<<'XML'
                <samlp:Status>
                  <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
                  <samlp:StatusMessage>a</samlp:StatusMessage>
                  <samlp:StatusMessage>b</samlp:StatusMessage>
                </samlp:Status>
                XML,
            'Element <samlp:Status> has more than one <samlp:StatusMessage> child.',
        ];

        yield 'repeated third-level code' => [
            <<<'XML'
                <samlp:Status>
                  <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Responder">
                    <samlp:StatusCode Value="urn:a">
                      <samlp:StatusCode Value="urn:b"/>
                      <samlp:StatusCode Value="urn:c"/>
                    </samlp:StatusCode>
                  </samlp:StatusCode>
                </samlp:Status>
                XML,
            'Element <samlp:StatusCode> has more than one <samlp:StatusCode> child.',
        ];

        yield 'repeated detail' => [
            <<<'XML'
                <samlp:Status>
                  <samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/>
                  <samlp:StatusDetail/>
                  <samlp:StatusDetail/>
                </samlp:Status>
                XML,
            'Element <samlp:Status> has more than one <samlp:StatusDetail> child.',
        ];
    }
}
