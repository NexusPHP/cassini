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

namespace Nexus\Cassini\Tests\Assertion;

use Nexus\Cassini\Assertion\ConfirmationMethod;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Assertion\SubjectConfirmation;
use Nexus\Cassini\Assertion\SubjectConfirmationData;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Subject::class)]
#[CoversClass(SubjectConfirmation::class)]
#[CoversClass(SubjectConfirmationData::class)]
final class SubjectTest extends TestCase
{
    private const string FULL = <<<'XML'
        <saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
          <saml:NameID>scott</saml:NameID>
          <saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer">
            <saml:NameID>proxy</saml:NameID>
            <saml:SubjectConfirmationData
              NotBefore="2026-09-15T11:59:00Z"
              NotOnOrAfter="2026-09-15T12:05:00Z"
              Recipient="https://sp.example.com/acs"
              InResponseTo="_request-1"
              Address="192.0.2.1"/>
          </saml:SubjectConfirmation>
          <saml:SubjectConfirmation Method="urn:example:custom"/>
        </saml:Subject>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $subject = Subject::fromXml($samples->element($samples->compact(self::FULL)));

        self::assertSame('scott', $subject->nameId?->value);
        self::assertCount(2, $subject->confirmations);

        [$bearer, $custom] = $subject->confirmations;
        $data = $bearer->data;

        self::assertSame(ConfirmationMethod::Bearer, $bearer->method);
        self::assertSame('proxy', $bearer->nameId?->value);
        self::assertNotNull($data);
        self::assertSame('2026-09-15T11:59:00+00:00', $data->notBefore?->format(\DATE_ATOM));
        self::assertSame('2026-09-15T12:05:00+00:00', $data->notOnOrAfter?->format(\DATE_ATOM));
        self::assertSame('https://sp.example.com/acs', $data->recipient);
        self::assertSame('_request-1', $data->inResponseTo);
        self::assertSame('192.0.2.1', $data->address);

        self::assertSame('urn:example:custom', $custom->method);
        self::assertNull($custom->nameId);
        self::assertNull($custom->data);
    }

    public function testToXml(): void
    {
        $subject = new Subject(new NameId('scott'), [
            new SubjectConfirmation(
                ConfirmationMethod::Bearer,
                new SubjectConfirmationData(
                    new \DateTimeImmutable('2026-09-15T11:59:00Z'),
                    new \DateTimeImmutable('2026-09-15T12:05:00Z'),
                    'https://sp.example.com/acs',
                    '_request-1',
                    '192.0.2.1',
                ),
                new NameId('proxy'),
            ),
            new SubjectConfirmation('urn:example:custom'),
        ]);

        $samples = new Samples();

        self::assertSame($samples->compact(self::FULL), $samples->serialize($subject->toXml(new \DOMDocument())));
    }

    public function testEmptySubjectRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new Subject())->toXml(new \DOMDocument()));

        self::assertSame('<saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"/>', $xml);

        $read = Subject::fromXml($samples->element($xml));

        self::assertNull($read->nameId);
        self::assertSame([], $read->confirmations);
    }

    public function testEmptyConfirmationDataRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new SubjectConfirmationData())->toXml(new \DOMDocument()));

        self::assertSame('<saml:SubjectConfirmationData xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"/>', $xml);

        $read = SubjectConfirmationData::fromXml($samples->element($xml));

        self::assertNull($read->notBefore);
        self::assertNull($read->notOnOrAfter);
        self::assertNull($read->recipient);
        self::assertNull($read->inResponseTo);
        self::assertNull($read->address);
    }

    public function testSubjectRejectsEncryptedIdentifier(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Child <saml:EncryptedID> of <saml:Subject> must be decrypted first.');

        Subject::fromXml((new Samples())->element('<saml:Subject><saml:EncryptedID/></saml:Subject>'));
    }

    public function testConfirmationRejectsEncryptedIdentifier(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Child <saml:EncryptedID> of <saml:SubjectConfirmation> must be decrypted first.');

        SubjectConfirmation::fromXml((new Samples())->element('<saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer"><saml:EncryptedID/></saml:SubjectConfirmation>'));
    }

    public function testRejectsARepeatedNameId(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Subject> has more than one <saml:NameID> child.');

        Subject::fromXml((new Samples())->element('<saml:Subject><saml:NameID>scott</saml:NameID><saml:NameID>admin</saml:NameID></saml:Subject>'));
    }

    #[DataProvider('provideConfirmationRejectsCases')]
    public function testConfirmationRejects(string $children, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        SubjectConfirmation::fromXml((new Samples())->element(\sprintf(
            '<saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:holder-of-key">%s</saml:SubjectConfirmation>',
            $children,
        )));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideConfirmationRejectsCases(): iterable
    {
        yield 'repeated name identifier' => [
            '<saml:NameID>a</saml:NameID><saml:NameID>b</saml:NameID>',
            'Element <saml:SubjectConfirmation> has more than one <saml:NameID> child.',
        ];

        yield 'repeated confirmation data' => [
            '<saml:SubjectConfirmationData/><saml:SubjectConfirmationData/>',
            'Element <saml:SubjectConfirmation> has more than one <saml:SubjectConfirmationData> child.',
        ];

        yield 'key information' => [
            '<saml:SubjectConfirmationData><ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#"/></saml:SubjectConfirmationData>',
            'Content <ds:KeyInfo> of <saml:SubjectConfirmationData> is not supported.',
        ];
    }

    public function testConfirmationDataAllowsTextAndComments(): void
    {
        $data = SubjectConfirmationData::fromXml((new Samples())->element('<saml:SubjectConfirmationData Recipient="https://sp.example.com/acs"> <!-- none --> </saml:SubjectConfirmationData>'));

        self::assertSame('https://sp.example.com/acs', $data->recipient);
    }

    public function testConfirmationRequiresMethod(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:SubjectConfirmation> is missing the required "Method" attribute.');

        SubjectConfirmation::fromXml((new Samples())->element('<saml:SubjectConfirmation/>'));
    }
}
