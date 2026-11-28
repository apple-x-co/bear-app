<?php

declare(strict_types=1);

namespace AppCore\Infrastructure\Persistence;

use AppCore\Domain\User\NewUser;
use AppCore\Domain\User\User;
use AppCore\Domain\User\UserNotFoundException;
use AppCore\Domain\User\UserRepositoryInterface;
use AppCore\Infrastructure\Entity\UserEntity;
use AppCore\Infrastructure\Query\UserCommandInterface;
use AppCore\Infrastructure\Query\UserQueryInterface;
use DateTimeImmutable;
use Override;

use function array_map;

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
        $array = $this->userCommand->add(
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

        return $this->findById($array['id']);
    }

    /** 変更するメソッドを通っていない（previous が null の）場合は書き込まない */
    #[Override]
    public function update(User $user): void
    {
        if ($user->previous === null) {
            return;
        }

        $this->userCommand->update(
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
    }

    #[Override]
    public function delete(User $user): void
    {
        $this->userCommand->delete($user->id);
    }
}
