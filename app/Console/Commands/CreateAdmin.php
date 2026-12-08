<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Users\CreateOwner;
use App\Users\OwnerExists;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Creates the single owner account from answers typed in the terminal (§11). The values are asked for and never
 * read from .env, so no password is kept on disk. The install page at /install does the same in the browser.
 */
class CreateAdmin extends Command
{
    protected $signature = 'admin:create';

    protected $description = 'Create the single owner account. Asks for the name, email, and password.';

    public function handle(CreateOwner $owners): int
    {
        if (User::query()->exists()) {
            $this->components->error('An owner account already exists. Nothing was changed.');

            return self::FAILURE;
        }

        $name = $this->answer($this->ask('Owner name', 'Owner'));
        $email = $this->answer($this->ask('Owner email'));
        $password = $this->answer($this->secret('Password (at least '.CreateOwner::MIN_PASSWORD_LENGTH.' characters)'));
        $confirmation = $this->answer($this->secret('Confirm password'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error('Enter a valid email address. Run this command in a terminal, or use the install page at /install.');

            return self::FAILURE;
        }

        if ($password !== $confirmation) {
            $this->components->error('The passwords do not match. Nothing was changed.');

            return self::FAILURE;
        }

        try {
            $owners->handle($name, $email, $password);
        } catch (OwnerExists $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Owner account created.');

        return self::SUCCESS;
    }

    /**
     * A typed answer as text. Anything else, such as no answer at all in a non-interactive run, is empty.
     */
    private function answer(mixed $answer): string
    {
        return is_string($answer) ? $answer : '';
    }
}
