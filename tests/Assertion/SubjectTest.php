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
        $subject = new Subject(new NameId('scott'), confirmations: [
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

    public function testRejectsAnEmptySubject(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Subject> must hold an identifier or a <saml:SubjectConfirmation>.');

        Subject::fromXml((new Samples())->element('<saml:Subject/>'));
    }

    public function testSubjectWithOnlyAnIdentifierIsAccepted(): void
    {
        $samples = new Samples();
        $named = Subject::fromXml($samples->element('<saml:Subject><saml:NameID>scott</saml:NameID></saml:Subject>'));
        $based = Subject::fromXml($samples->element('<saml:Subject><saml:BaseID/></saml:Subject>'));

        self::assertSame('scott', $named->nameId?->value);
        self::assertSame([], $named->confirmations);
        self::assertNull($based->nameId);
        self::assertNotNull($based->baseId);
    }

    public function testSubjectWithOnlyAConfirmationRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->compact(<<<'XML'
            <saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer"/>
            </saml:Subject>
            XML);
        $subject = Subject::fromXml($samples->element($xml));

        self::assertNull($subject->nameId);
        self::assertNull($subject->baseId);
        self::assertCount(1, $subject->confirmations);
        self::assertSame($xml, $samples->serialize($subject->toXml(new \DOMDocument())));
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

        yield 'repeated base identifier' => [
            '<saml:BaseID/><saml:BaseID/>',
            'Element <saml:SubjectConfirmation> has more than one <saml:BaseID> child.',
        ];

        yield 'base identifier beside a name identifier' => [
            '<saml:BaseID/><saml:NameID>a</saml:NameID>',
            'Child <saml:BaseID> of <saml:SubjectConfirmation> must not accompany a <saml:NameID>.',
        ];
    }

    #[DataProvider('provideSubjectRejectsBaseIdCases')]
    public function testSubjectRejectsBaseId(string $children, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        Subject::fromXml((new Samples())->element(\sprintf('<saml:Subject>%s</saml:Subject>', $children)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideSubjectRejectsBaseIdCases(): iterable
    {
        yield 'repeated' => [
            '<saml:BaseID/><saml:BaseID/>',
            'Element <saml:Subject> has more than one <saml:BaseID> child.',
        ];

        yield 'beside a name identifier' => [
            '<saml:BaseID/><saml:NameID>a</saml:NameID>',
            'Child <saml:BaseID> of <saml:Subject> must not accompany a <saml:NameID>.',
        ];
    }

    public function testBaseIdAndHolderOfKeyContentRoundTrip(): void
    {
        $samples = new Samples();
        $xml = $samples->compact(<<<'XML'
            <saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <saml:BaseID
                xmlns:ext="urn:example:ext"
                xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                xsi:type="ext:CardId">42</saml:BaseID>
              <saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:holder-of-key">
                <saml:BaseID
                  xmlns:ext="urn:example:ext"
                  xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                  xsi:type="ext:CardId">43</saml:BaseID>
                <saml:SubjectConfirmationData
                  xmlns:ns846177da="urn:example:ext"
                  Recipient="https://sp.example.com/acs"
                  ns846177da:Channel="tls">
                  <ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
                    <ds:KeyName>sp-key</ds:KeyName>
                  </ds:KeyInfo>
                  <ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
                    <ds:KeyName>other-key</ds:KeyName>
                  </ds:KeyInfo>
                </saml:SubjectConfirmationData>
              </saml:SubjectConfirmation>
            </saml:Subject>
            XML);
        $subject = Subject::fromXml($samples->element($xml));
        $confirmation = $subject->confirmations[0];

        self::assertNull($subject->nameId);
        self::assertSame('42', $subject->baseId?->text());
        self::assertNull($confirmation->nameId);
        self::assertSame('43', $confirmation->baseId?->text());
        self::assertSame(['{urn:example:ext}Channel' => 'tls'], $confirmation->data?->otherAttributes);
        self::assertCount(2, $confirmation->data->content);
        self::assertSame('other-key', $confirmation->data->content[1]->node->textContent);
        self::assertSame($xml, $samples->serialize($subject->toXml(new \DOMDocument())));
    }

    public function testConfirmationDataAllowsTextAndComments(): void
    {
        $data = SubjectConfirmationData::fromXml((new Samples())->element('<saml:SubjectConfirmationData Recipient="https://sp.example.com/acs"> <!-- none --> </saml:SubjectConfirmationData>'));

        self::assertSame('https://sp.example.com/acs', $data->recipient);
        self::assertSame([], $data->content);
        self::assertSame([], $data->otherAttributes);
    }

    public function testConfirmationRequiresMethod(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:SubjectConfirmation> is missing the required "Method" attribute.');

        SubjectConfirmation::fromXml((new Samples())->element('<saml:SubjectConfirmation/>'));
    }
}
