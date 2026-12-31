<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use AppCore\Domain\UrlSignature\InvalidSignatureException;
use AppCore\Domain\UrlSignature\UrlSignature;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class PasswordResetUrlSignatureTest extends TestCase
{
    public function testMatchesUntilPasswordChanges(): void
    {
        $expiresDate = new DateTimeImmutable('2023-01-01 00:00:00');
        $serialized = PasswordResetUrlSignature::issue($expiresDate, 'test@example.com', 'old-hash')->serialize('abc');
        $signature = PasswordResetUrlSignature::deserialize($serialized);

        $this->assertStringNotContainsString('old-hash', $serialized);
        $this->assertSame($expiresDate->getTimestamp(), $signature->expiresDate->getTimestamp());
        $this->assertSame('test@example.com', $signature->address);
        $this->assertTrue($signature->matches('old-hash'));
        $this->assertFalse($signature->matches('new-hash'));
    }

    public function testDeserializeRejectsOtherSignature(): void
    {
        $serialized = (new UrlSignature(new DateTimeImmutable(), 'test@example.com'))->serialize('abc');

        $this->expectException(InvalidSignatureException::class);

        PasswordResetUrlSignature::deserialize($serialized);
    }
}
