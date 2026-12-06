<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Users\CreateOwner;
use Illuminate\Console\Command;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create';

    protected $description = 'Create the single owner account from ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD in .env';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->components->error('An owner account already exists. Nothing was changed.');

            return self::FAILURE;
        }

        $email = config('admin.email');
        $password = config('admin.password');

        if (! is_string($email) || ! is_string($password) || $email === '' || $password === '') {
            $this->components->error('Set ADMIN_EMAIL and ADMIN_PASSWORD in .env first.');

            return self::FAILURE;
        }

        if (mb_strlen($password) < 12) {
            $this->components->error('ADMIN_PASSWORD must be at least 12 characters.');

            return self::FAILURE;
        }

        $name = config('admin.name');

        app(CreateOwner::class)->handle(is_string($name) ? $name : '', $email, $password);

        $this->components->info('Owner account created.');

        return self::SUCCESS;
    }
}
