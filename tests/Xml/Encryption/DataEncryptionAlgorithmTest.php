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

namespace Nexus\Cassini\Tests\Xml\Encryption;

use Nexus\Cassini\Exception\EncryptionException;
use Nexus\Cassini\Xml\Encryption\DataEncryptionAlgorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(DataEncryptionAlgorithm::class)]
final class DataEncryptionAlgorithmTest extends TestCase
{
    #[DataProvider('provideProfileCases')]
    public function testProfile(DataEncryptionAlgorithm $algorithm, int $keyLength, bool $authenticated, string $cipher): void
    {
        self::assertSame($keyLength, $algorithm->keyLength());
        self::assertSame($authenticated, $algorithm->isAuthenticated());
        self::assertSame($cipher, $algorithm->cipher());
        self::assertSame($keyLength, \strlen($algorithm->generateKey()));
        self::assertNotSame($algorithm->generateKey(), $algorithm->generateKey());
    }

    /**
     * @return iterable<string, array{DataEncryptionAlgorithm, int, bool, string}>
     */
    public static function provideProfileCases(): iterable
    {
        yield 'aes128-cbc' => [DataEncryptionAlgorithm::Aes128Cbc, 16, false, 'aes-128-cbc'];

        yield 'aes192-cbc' => [DataEncryptionAlgorithm::Aes192Cbc, 24, false, 'aes-192-cbc'];

        yield 'aes256-cbc' => [DataEncryptionAlgorithm::Aes256Cbc, 32, false, 'aes-256-cbc'];

        yield 'aes128-gcm' => [DataEncryptionAlgorithm::Aes128Gcm, 16, true, 'aes-128-gcm'];

        yield 'aes192-gcm' => [DataEncryptionAlgorithm::Aes192Gcm, 24, true, 'aes-192-gcm'];

        yield 'aes256-gcm' => [DataEncryptionAlgorithm::Aes256Gcm, 32, true, 'aes-256-gcm'];
    }

    #[DataProvider('provideAlgorithms')]
    public function testRoundTrip(DataEncryptionAlgorithm $algorithm): void
    {
        $key = $algorithm->generateKey();

        foreach (['', 'a', str_repeat('x', 15), str_repeat('x', 16), str_repeat('x', 17), random_bytes(1000)] as $plaintext) {
            $data = $algorithm->encrypt($plaintext, $key);

            self::assertSame($plaintext, $algorithm->decrypt($data, $key));
            self::assertNotSame($data, $algorithm->encrypt($plaintext, $key));
        }
    }

    public function testCbcOutputIsIvPlusPaddedBlocks(): void
    {
        $data = DataEncryptionAlgorithm::Aes128Cbc->encrypt(str_repeat('x', 16), random_bytes(16));

        self::assertSame(16 + 32, \strlen($data));
    }

    public function testGcmOutputIsIvPlusCiphertextPlusTag(): void
    {
        $data = DataEncryptionAlgorithm::Aes128Gcm->encrypt('hello', random_bytes(16));

        self::assertSame(12 + 5 + 16, \strlen($data));
    }

    public function testCbcAcceptsPkcs7PaddedInputFromOtherImplementations(): void
    {
        $key = random_bytes(32);
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt('interop', 'aes-256-cbc', $key, \OPENSSL_RAW_DATA, $iv);

        self::assertSame('interop', DataEncryptionAlgorithm::Aes256Cbc->decrypt($iv.$ciphertext, $key));
    }

    #[DataProvider('provideAlgorithms')]
    public function testRejectsWrongKeyLength(DataEncryptionAlgorithm $algorithm): void
    {
        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted content could not be decrypted.');

        $algorithm->encrypt('x', 'short');
    }

    #[DataProvider('provideGcmRejectsTamperedCiphertextCases')]
    public function testGcmRejectsWrongKey(DataEncryptionAlgorithm $algorithm): void
    {
        $data = $algorithm->encrypt(str_repeat('x', 40), $algorithm->generateKey());

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted content could not be decrypted.');

        $algorithm->decrypt($data, $algorithm->generateKey());
    }

    public function testCbcWrongKeyNeverYieldsThePlaintext(): void
    {
        $data = DataEncryptionAlgorithm::Aes256Cbc->encrypt(str_repeat('x', 40), DataEncryptionAlgorithm::Aes256Cbc->generateKey());

        for ($i = 0; $i < 32; ++$i) {
            try {
                self::assertNotSame(str_repeat('x', 40), DataEncryptionAlgorithm::Aes256Cbc->decrypt($data, DataEncryptionAlgorithm::Aes256Cbc->generateKey()));
            } catch (EncryptionException $e) {
                self::assertSame('Encrypted content could not be decrypted.', $e->getMessage());
            }
        }
    }

    #[DataProvider('provideGcmRejectsTamperedCiphertextCases')]
    public function testGcmRejectsTamperedCiphertext(DataEncryptionAlgorithm $algorithm): void
    {
        $key = $algorithm->generateKey();
        $data = $algorithm->encrypt(str_repeat('x', 40), $key);
        $data[-1] = \chr(\ord($data[-1]) ^ 0x01);

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted content could not be decrypted.');

        $algorithm->decrypt($data, $key);
    }

    /**
     * @return iterable<string, array{DataEncryptionAlgorithm}>
     */
    public static function provideGcmRejectsTamperedCiphertextCases(): iterable
    {
        foreach (DataEncryptionAlgorithm::cases() as $algorithm) {
            if ($algorithm->isAuthenticated()) {
                yield $algorithm->name => [$algorithm];
            }
        }
    }

    #[DataProvider('provideAlgorithms')]
    public function testDecryptRejectsShortKeyThatOpensslWouldZeroPad(DataEncryptionAlgorithm $algorithm): void
    {
        $data = $algorithm->encrypt('x', str_pad('short', $algorithm->keyLength(), "\0"));

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted content could not be decrypted.');

        $algorithm->decrypt($data, 'short');
    }

    /**
     * @return iterable<string, array{DataEncryptionAlgorithm}>
     */
    public static function provideAlgorithms(): iterable
    {
        foreach (DataEncryptionAlgorithm::cases() as $algorithm) {
            yield $algorithm->name => [$algorithm];
        }
    }

    public function testCbcCannotDetectTamperedIv(): void
    {
        $key = DataEncryptionAlgorithm::Aes256Cbc->generateKey();
        $data = DataEncryptionAlgorithm::Aes256Cbc->encrypt(str_repeat('x', 40), $key);
        $data[0] = \chr(\ord($data[0]) ^ 0x01);

        self::assertSame('y'.str_repeat('x', 39), DataEncryptionAlgorithm::Aes256Cbc->decrypt($data, $key));
    }

    #[DataProvider('provideRejectsTruncatedInputCases')]
    public function testRejectsTruncatedInput(DataEncryptionAlgorithm $algorithm, int $length): void
    {
        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted content could not be decrypted.');

        $algorithm->decrypt(str_repeat("\0", $length), $algorithm->generateKey());
    }

    /**
     * @return iterable<string, array{DataEncryptionAlgorithm, int}>
     */
    public static function provideRejectsTruncatedInputCases(): iterable
    {
        yield 'gcm shorter than iv and tag' => [DataEncryptionAlgorithm::Aes256Gcm, 27];

        yield 'cbc iv only' => [DataEncryptionAlgorithm::Aes256Cbc, 16];

        yield 'cbc partial block' => [DataEncryptionAlgorithm::Aes256Cbc, 40];
    }

    public function testRejectsInvalidCbcPadding(): void
    {
        $key = random_bytes(16);
        $iv = random_bytes(16);
        $zeroPadded = openssl_encrypt(str_repeat('x', 15)."\0", 'aes-128-cbc', $key, \OPENSSL_RAW_DATA | \OPENSSL_ZERO_PADDING, $iv);
        $overPadded = openssl_encrypt(str_repeat("\x11", 16), 'aes-128-cbc', $key, \OPENSSL_RAW_DATA | \OPENSSL_ZERO_PADDING, $iv);
        $inconsistentPadding = openssl_encrypt(str_repeat('x', 13)."AB\x03", 'aes-128-cbc', $key, \OPENSSL_RAW_DATA | \OPENSSL_ZERO_PADDING, $iv);

        foreach ([$zeroPadded, $overPadded, $inconsistentPadding] as $ciphertext) {
            try {
                DataEncryptionAlgorithm::Aes128Cbc->decrypt($iv.$ciphertext, $key);
                self::fail('Expected an exception.');
            } catch (EncryptionException $e) {
                self::assertSame('Encrypted content could not be decrypted.', $e->getMessage());
            }
        }
    }
}
