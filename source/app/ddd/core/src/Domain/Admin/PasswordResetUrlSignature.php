<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use AppCore\Domain\UrlSignature\InvalidSignatureException;
use AppCore\Domain\UrlSignature\UrlSignatureInterface;
use DateTimeImmutable;
use Override;
use SensitiveParameter;

use function hash;
use function hash_equals;
use function serialize;
use function unserialize;

/**
 * パスワードリセットの署名
 *
 * 発行したときのパスワードハッシュから作った値を持つ。パスワードが変わると値が合わなくなるので、発行済みの URL はすべて無効になる
 */
final readonly class PasswordResetUrlSignature implements UrlSignatureInterface
{
    private function __construct(
        public DateTimeImmutable $expiresDate,
        public string $address,
        private string $fingerprint,
    ) {
    }

    public static function issue(
        DateTimeImmutable $expiresDate,
        string $address,
        #[SensitiveParameter]
        string $hashedPassword,
    ): self {
        return new self($expiresDate, $address, self::fingerprint($hashedPassword));
    }

    /** 発行したときからパスワードが変わっていないか */
    public function matches(
        #[SensitiveParameter]
        string $hashedPassword,
    ): bool {
        return hash_equals($this->fingerprint, self::fingerprint($hashedPassword));
    }

    #[Override]
    public function serialize(string $random): string
    {
        return serialize([
            '_' => $random,
            'timestamp' => $this->expiresDate->getTimestamp(),
            'address' => $this->address,
            'fingerprint' => $this->fingerprint,
        ]);
    }

    #[Override]
    public static function deserialize(string $string): self
    {
        $array = unserialize($string, ['allowed_classes' => false]);
        if (! isset($array['_'], $array['timestamp'], $array['address'], $array['fingerprint'])) {
            throw new InvalidSignatureException();
        }

        return new self(
            (new DateTimeImmutable())->setTimestamp($array['timestamp']),
            $array['address'],
            $array['fingerprint'],
        );
    }

    private static function fingerprint(
        #[SensitiveParameter]
        string $hashedPassword,
    ): string {
        return hash('sha256', $hashedPassword);
    }
}
