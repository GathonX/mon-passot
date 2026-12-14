<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Crée un compte de l'administration, ou change le mot de passe d'un compte existant.
 */
#[Signature('admin:create {email : L\'adresse e-mail du compte} {--name= : Le nom affiché dans l\'admin} {--password= : Le mot de passe (demandé s\'il n\'est pas donné)}')]
#[Description('Crée un compte de l\'administration, ou change son mot de passe')]
class CreateAdmin extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $admin = Admin::query()->where('email', $email)->first();
        $name = $this->option('name') ?: $admin?->name ?: $this->ask('Nom affiché', 'Administrateur');
        $password = $this->option('password') ?: $this->secret('Mot de passe (10 caractères au moins)');

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            ['email' => ['required', 'email', 'max:150'], 'name' => ['required', 'string', 'max:100'], 'password' => ['required', 'string', 'min:10']],
            ['password.min' => 'Le mot de passe doit faire au moins 10 caractères.'],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if ($admin) {
            $admin->update(['name' => $name, 'password' => $password]);
            $admin->tokens()->delete();
            $this->info("Compte {$email} mis à jour : les sessions ouvertes sont fermées.");
        } else {
            Admin::query()->create(['name' => $name, 'email' => $email, 'password' => $password]);
            $this->info("Compte {$email} créé.");
        }

        return self::SUCCESS;
    }
}
