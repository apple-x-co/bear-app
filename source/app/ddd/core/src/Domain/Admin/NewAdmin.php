<?php

declare(strict_types=1);

namespace AppCore\Domain\Admin;

use function array_any;

/**
 * 未保存の管理者
 *
 * 保存すると AdminRepositoryInterface::add() が ID を持つ Admin を返す
 */
final readonly class NewAdmin
{
    /**
     * @param list<NewAdminEmail> $emails
     *
     * @throws AdminEmailAlreadyExistsException 同じアドレスが重なっている.
     * @throws VerifiedAdminEmailRequiredException 確認済みのアドレスが 1 件もない.
     */
    public function __construct(
        public string $username,
        public string $password,
        public string $displayName,
        public bool $active,
        public array $emails,
    ) {
        $emailAddresses = [];
        foreach ($emails as $email) {
            if (isset($emailAddresses[$email->emailAddress])) {
                throw new AdminEmailAlreadyExistsException($email->emailAddress);
            }

            $emailAddresses[$email->emailAddress] = true;
        }

        if (! array_any($emails, static fn (NewAdminEmail $email): bool => $email->verifiedDate !== null)) {
            throw new VerifiedAdminEmailRequiredException($username);
        }
    }
}
