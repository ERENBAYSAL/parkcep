<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'park:create-platform-admin {email : Yonetici e-postasi} {--name= : Gorunen ad}';

    protected $description = 'Ilk platform yoneticisini olusturur (parola komut satirinda gizli sorulur).';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $name = (string) ($this->option('name') ?: 'Platform Yoneticisi');
        $password = (string) $this->secret('Parola');
        $confirmation = (string) $this->secret('Parola (tekrar)');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->forceFill([
            'role' => UserRole::PlatformAdmin,
            'is_active' => true,
            'activated_at' => now(),
            'email_verified_at' => now(),
        ]);
        $user->save();

        $this->info("Platform yoneticisi olusturuldu: {$email}");

        return self::SUCCESS;
    }
}
