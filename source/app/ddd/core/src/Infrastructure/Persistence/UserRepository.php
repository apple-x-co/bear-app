<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Persistence;

use AppCore\Domain\User\NewUser;
use AppCore\Domain\User\User;
use AppCore\Domain\User\UserNotFoundException;
use AppCore\Domain\User\UserRepositoryInterface;
use AppCore\Exception\RuntimeException;
use AppCore\Infrastructure\Entity\UserEntity;
use AppCore\Infrastructure\Query\UserCommandInterface;
use AppCore\Infrastructure\Query\UserQueryInterface;
use DateTimeImmutable;
use Override;

use function array_map;
use function ctype_digit;

final readonly class UserRepository implements UserRepositoryInterface
{
    public function __construct(
        private UserCommandInterface $userCommand,
        private UserQueryInterface $userQuery,
    ) {
    }

    #[Override]
    public function findById(int $id): User
    {
        $userEntity = $this->userQuery->item($id);
        if ($userEntity === null) {
            throw new UserNotFoundException('User not found');
        }

        return $this->entityToModel($userEntity);
    }

    /**
     * @param list<positive-int> $ids
     *
     * @return list<User>
     */
    #[Override]
    public function findByIds(array $ids): array
    {
        $userEntityList = $this->userQuery->listByIds($ids);
        if (empty($userEntityList)) {
            return [];
        }

        return array_map(
            fn (UserEntity $item) => $this->entityToModel($item),
            $userEntityList,
        );
    }

    #[Override]
    public function findByUsername(string $username): User
    {
        $userEntity = $this->userQuery->itemByUsername($username);
        if ($userEntity === null) {
            throw new UserNotFoundException('User not found');
        }

        return $this->entityToModel($userEntity);
    }

    /** @inheritDoc */
    #[Override]
    public function findByExpired(DateTimeImmutable $dateTime): array
    {
        $userEntityList = $this->userQuery->listByExpired($dateTime);
        if (empty($userEntityList)) {
            return [];
        }

        return array_map(
            fn (UserEntity $item) => $this->entityToModel($item),
            $userEntityList,
        );
    }

    /** @SuppressWarnings("PHPMD.StaticAccess") */
    private function entityToModel(UserEntity $userEntity): User
    {
        return User::reconstruct(
            $userEntity->id,
            $userEntity->uid,
            $userEntity->displayName,
            $userEntity->username,
            $userEntity->password,
            $userEntity->active,
            $userEntity->signupDate,
            $userEntity->leavedDate,
            $userEntity->purgeDate,
            $userEntity->lastLoggedInDate,
            $userEntity->createdDate,
            $userEntity->updatedDate,
        );
    }

    #[Override]
    public function add(NewUser $newUser): User
    {
        $insertedRow = $this->userCommand->add(
            $newUser->uid,
            $newUser->displayName,
            $newUser->username,
            $newUser->password,
            $newUser->active ? 1 : 0,
            $newUser->signupDate,
            null,
            null,
            null,
        );

        $userId = $insertedRow->id;
        if ($userId === null || ! ctype_digit($userId)) {
            throw new RuntimeException('Invalid user id');
        }

        return $this->findById((int) $userId);
    }

    /**
     * 変更するメソッドを通っていない（previous が null の）場合と、
     * previous と比べて書き込む値が変わっていない場合は書き込まない
     */
    #[Override]
    public function update(User $user): void
    {
        if ($user->previous === null || $this->toRow($user) === $this->toRow($user->previous)) {
            return;
        }

        $affectedRows = $this->userCommand->update(
            $user->id,
            $user->displayName,
            $user->username,
            $user->password,
            $user->active ? 1 : 0,
            $user->signupDate,
            $user->leavedDate,
            $user->purgeDate,
            $user->lastLoggedInDate,
            $user->updatedDate,
        );
        if ($affectedRows->isAffected()) {
            return;
        }

        throw new RuntimeException('Failed to update user');
    }

    /**
     * `user_update` で書き込む値（updated_date を除く）を、DB に入る精度（秒まで）でそろえる
     *
     * @return list<string|bool|null>
     */
    private function toRow(User $user): array
    {
        return [
            $user->displayName,
            $user->username,
            $user->password,
            $user->active,
            $user->signupDate->format('Y-m-d H:i:s'),
            $user->leavedDate?->format('Y-m-d H:i:s'),
            $user->purgeDate?->format('Y-m-d H:i:s'),
            $user->lastLoggedInDate?->format('Y-m-d H:i:s'),
        ];
    }

    #[Override]
    public function delete(User $user): void
    {
        $affectedRows = $this->userCommand->delete($user->id);
        if ($affectedRows->isAffected()) {
            return;
        }

        throw new RuntimeException('Failed to delete user');
    }
}
