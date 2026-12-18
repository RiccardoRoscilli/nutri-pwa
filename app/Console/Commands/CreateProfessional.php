<?php

namespace App\Console\Commands;

use App\Domain\Audit\Audit;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Crea l'account di un nuovo nutrizionista. Parte con catalogo menu e alimenti vuoti;
 * la password si digita (non compare a schermo e non resta nella cronologia della shell).
 */
class CreateProfessional extends Command
{
    protected $signature = 'professionista:crea {email : Email con cui accederà} {--nome= : Nome mostrato, es. "Dott.ssa Maria Rossi"}';

    protected $description = 'Crea l\'account di un nuovo professionista (nutrizionista)';

    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        $name = $this->option('nome') ?: $this->ask('Nome mostrato (es. Dott.ssa Maria Rossi)');

        $check = Validator::make(['email' => $email, 'name' => $name], [
            'email' => 'required|email|unique:users,email',
            'name' => 'required|string|max:255',
        ]);
        if ($check->fails()) {
            foreach ($check->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (almeno 12 caratteri)');
        if (mb_strlen($password) < 12) {
            $this->error('La password deve avere almeno 12 caratteri.');

            return self::FAILURE;
        }
        if ($password !== (string) $this->secret('Ripeti la password')) {
            $this->error('Le due password non coincidono.');

            return self::FAILURE;
        }

        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => User::ROLE_PROFESSIONAL]);
        Audit::log('professional.created', $user, ['email' => $email]);
        $this->info("Creato {$name} <{$email}>. Al primo accesso imposti l'MFA e i dati dello studio.");

        return self::SUCCESS;
    }
}
