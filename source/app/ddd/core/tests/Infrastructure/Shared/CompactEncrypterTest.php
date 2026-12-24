<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Domain\Encrypter\EncrypterException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function base64_decode;
use function base64_encode;
use function rtrim;
use function str_repeat;
use function strtr;

class CompactEncrypterTest extends TestCase
{
    private const string PASS = 'ABCDEFGHIJKLMNOP';

    /**
     * 暗号化後の長さを 3 で割った余りが 0・1・2 になる平文を並べ、Base64 のパディングの全パターンを通す
     */
    #[DataProvider('plainTextProvider')]
    public function testEncryptAndDecrypt(string $plainText): void
    {
        $encrypter = new CompactEncrypter(self::PASS);
        $encrypted = $encrypter->encrypt($plainText);

        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_-]+\z/', $encrypted);
        $this->assertSame($plainText, $encrypter->decrypt($encrypted));
    }

    /** @return array<string, array{string}> */
    public static function plainTextProvider(): array
    {
        return [
            'empty' => [''],
            '1 byte' => ['A'],
            '2 bytes' => ['AB'],
            '3 bytes' => ['ABC'],
            'multibyte' => ['こんにちは'],
        ];
    }

    public function testEncryptReturnsDifferentValueEachTime(): void
    {
        $encrypter = new CompactEncrypter(self::PASS);

        $this->assertNotSame($encrypter->encrypt('HELLO'), $encrypter->encrypt('HELLO'));
    }

    #[DataProvider('tamperedOffsetProvider')]
    public function testDecryptRejectsTamperedPayload(int $offset): void
    {
        $encrypter = new CompactEncrypter(self::PASS);
        $packed = base64_decode(strtr($encrypter->encrypt('HELLO'), '-_', '+/'));
        $packed[$offset] = $packed[$offset] ^ "\x01";
        $tampered = rtrim(strtr(base64_encode($packed), '+/', '-_'), '=');

        $this->expectException(EncrypterException::class);
        $encrypter->decrypt($tampered);
    }

    /** @return array<string, array{int}> */
    public static function tamperedOffsetProvider(): array
    {
        return [
            'iv' => [0],
            'tag' => [12],
            'ciphertext' => [28],
        ];
    }

    public function testDecryptRejectsDifferentPass(): void
    {
        $encrypted = (new CompactEncrypter(self::PASS))->encrypt('HELLO');

        $this->expectException(EncrypterException::class);
        (new CompactEncrypter('PONMLKJIHGFEDCBA'))->decrypt($encrypted);
    }

    #[DataProvider('invalidPayloadProvider')]
    public function testDecryptRejectsInvalidPayload(string $payload): void
    {
        $this->expectException(EncrypterException::class);
        (new CompactEncrypter(self::PASS))->decrypt($payload);
    }

    /** @return array<string, array{string}> */
    public static function invalidPayloadProvider(): array
    {
        return [
            'empty' => [''],
            'not base64' => ['!!!!'],
            'shorter than iv and tag' => [str_repeat('A', 36)],
        ];
    }
}
