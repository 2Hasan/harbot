<?php

declare(strict_types=1);

namespace App\Users;

use App\Models\User;
use InvalidArgumentException;

/**
 * Creates the single owner account (§11). The install page and `admin:create` both use it, so the rules are the same.
 */
final class CreateOwner
{
    public const MIN_PASSWORD_LENGTH = 12;

    /**
     * @throws OwnerExists when an owner account already exists
     * @throws InvalidArgumentException when the password is shorter than the minimum
     */
    public function handle(string $name, string $email, string $password): User
    {
        if (User::query()->exists()) {
            throw new OwnerExists;
        }

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidArgumentException('The password must be at least '.self::MIN_PASSWORD_LENGTH.' characters.');
        }

        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
    }
}
