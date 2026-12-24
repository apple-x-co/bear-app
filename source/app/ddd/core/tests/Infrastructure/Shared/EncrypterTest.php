<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Shared;

use AppCore\Domain\Encrypter\EncrypterException;
use PHPUnit\Framework\TestCase;

use function base64_decode;
use function base64_encode;
use function json_decode;
use function json_encode;
use function str_repeat;

use const JSON_THROW_ON_ERROR;

class EncrypterTest extends TestCase
{
    public function testEncrypt1(): void
    {
        $plainText = 'HELLO';
        $encrypter = new Encrypter('ABCDEFGHIJKLMNO'); // 16bytes
        $encrypted = $encrypter->encrypt($plainText);
        $this->assertNotEquals($plainText, $encrypted);
    }

    public function testEncrypt2(): void
    {
        $plainText = 'HELLO';
        $encrypter = new Encrypter('ABCDEFGHIJKLMNO'); // 16bytes
        $encrypted1 = $encrypter->encrypt($plainText);
        $encrypted2 = $encrypter->encrypt($plainText);
        $this->assertNotEquals($encrypted1, $encrypted2);
    }

    public function testDecrypt(): void
    {
        $encrypted = 'eyJpdiI6IkxVeVdCRU1VdWM1VkVkWUZvZTNpRXc9PSIsImhtYWMiOiJhMjc0NWM2ZjNjNDZjYTRhMDY3YjRhNGU2ZWVjOTgxMjJlMjE4MTkzMGMyMGVjMmQyMDlkOWFiMzUzYjM3MmY2IiwiZW5jcnlwdGVkIjoicXBQSUx3UE8yS0JtR3VEVVExQ2lodz09In0=';
        $encrypter = new Encrypter('ABCDEFG');
        $decrypted = $encrypter->decrypt($encrypted);
        $this->assertEquals(
            'HELLO',
            $decrypted,
        );
    }

    public function testDecryptRejectsTamperedHmac(): void
    {
        $encrypter = new Encrypter('ABCDEFG');
        $payload = $this->decodePayload($encrypter->encrypt('HELLO'));
        $payload['hmac'] = str_repeat('0', 64);

        $this->expectException(EncrypterException::class);
        $encrypter->decrypt($this->encodePayload($payload));
    }

    /**
     * 1 ブロック目の先頭だけを変えるとパディングは壊れず復号自体は成功するため、HMAC の検証でしか検知できない
     */
    public function testDecryptRejectsTamperedCiphertext(): void
    {
        $encrypter = new Encrypter('ABCDEFG');
        $payload = $this->decodePayload($encrypter->encrypt(str_repeat('A', 20)));
        $ciphertext = base64_decode($payload['encrypted']);
        $ciphertext[0] = $ciphertext[0] ^ "\x01";
        $payload['encrypted'] = base64_encode($ciphertext);

        $this->expectException(EncrypterException::class);
        $encrypter->decrypt($this->encodePayload($payload));
    }

    /**
     * CBC では IV を変えると復号結果の先頭ブロックを書き換えられる（ここでは HELLO を JELLO に変える）
     */
    public function testDecryptRejectsTamperedIv(): void
    {
        $encrypter = new Encrypter('ABCDEFG');
        $payload = $this->decodePayload($encrypter->encrypt('HELLO'));
        $iv = base64_decode($payload['iv']);
        $iv[0] = $iv[0] ^ 'H' ^ 'J';
        $payload['iv'] = base64_encode($iv);

        $this->expectException(EncrypterException::class);
        $encrypter->decrypt($this->encodePayload($payload));
    }

    /**
     * 固定データの HMAC は暗号文だけから計算したもので、IV を保護していない
     */
    public function testDecryptRejectsHmacWithoutIv(): void
    {
        $encrypted = 'eyJpdiI6IkxVeVdCRU1VdWM1VkVkWUZvZTNpRXc9PSIsImhtYWMiOiI2N2JhNjllZmQyMTE1Yjc3OTE0OGRjNTRkMGM4ZWU3OGQ1MGIyMjE1NzNmNDU1ZmY4YjY3NTNjMDcyYjk3M2YyIiwiZW5jcnlwdGVkIjoicXBQSUx3UE8yS0JtR3VEVVExQ2lodz09In0=';
        $encrypter = new Encrypter('ABCDEFG');

        $this->expectException(EncrypterException::class);
        $encrypter->decrypt($encrypted);
    }

    /** @return array{iv: string, hmac: string, encrypted: string} */
    private function decodePayload(string $encrypted): array
    {
        /** @var array{iv: string, hmac: string, encrypted: string} $payload */
        $payload = json_decode(base64_decode($encrypted), true, 512, JSON_THROW_ON_ERROR);

        return $payload;
    }

    /** @param array{iv: string, hmac: string, encrypted: string} $payload */
    private function encodePayload(array $payload): string
    {
        return base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
