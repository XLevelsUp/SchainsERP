<?php

namespace App\Console\Commands;

use App\Models\Master;
use App\Support\AdminPasswordPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * A master console account (/master/login), for the team that runs the
 * system. Run again with --reset for a forgotten password; that signs the
 * account out everywhere.
 *
 *   php artisan master:create owner --name="Support team"
 *   php artisan master:create owner --reset
 */
class CreateMaster extends Command
{
    protected $signature = 'master:create
        {user_name : Login name for the master console}
        {--name= : Display name (defaults to the user name)}
        {--reset : Set a new password for an existing account}';

    protected $description = 'Create a master console account, or reset its password';

    public function handle(): int
    {
        $userName = trim((string) $this->argument('user_name'));
        $master = Master::where('user_name', $userName)->first();

        if ($userName === '' || strlen($userName) > 50) {
            $this->error('The user name must be 1–50 characters.');
            return self::FAILURE;
        }
        if ($this->option('reset') && !$master) {
            $this->error('No master account with that user name.');
            return self::FAILURE;
        }
        if (!$this->option('reset') && $master) {
            $this->error("\"{$userName}\" already exists. Add --reset to change its password.");
            return self::FAILURE;
        }

        $password = (string) $this->secret('Password');
        if (strlen($password) < AdminPasswordPolicy::PASSWORD_MIN) {
            $this->error('At least ' . AdminPasswordPolicy::PASSWORD_MIN . ' characters.');
            return self::FAILURE;
        }
        if ((string) $this->secret('Password (again)') !== $password) {
            $this->error("The two entries don't match.");
            return self::FAILURE;
        }

        $values = ['password_hash' => Hash::make($password), 'password_changed_at' => now()];
        if ($master) {
            $master->forceFill($values)->save();
            $master->tokens()->update(['revoked' => true]);
            $this->info("Password reset for \"{$userName}\"; its open sessions are signed out.");
        } else {
            Master::create($values + ['name' => $this->option('name') ?: $userName, 'user_name' => $userName, 'is_active' => true]);
            $this->info("Master account \"{$userName}\" created. Sign in at /master/login.");
        }

        return self::SUCCESS;
    }
}
