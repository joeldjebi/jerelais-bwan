<?php

namespace App\Console\Commands;

use App\Domain\Audit\AuditLogger;
use App\Domain\Auth\Data\PhoneNumber;
use App\Domain\Auth\Enums\UserStatus;
use App\Domain\Auth\Support\OtpPolicy;
use App\Domain\Auth\Support\PasswordPolicy;
use App\Domain\Relais\Actions\EnrolAppRelais;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Compte de test des stores (App Store, Google Play) : un Relais dont le numéro se connecte avec le code de
 * OTP_REVIEW_CODE, sans SMS. Le mot de passe (saisi de façon masquée) permet aussi la connexion par mot de passe
 * et évite l'écran « mot de passe obligatoire ».
 */
#[Signature('jerelais:review-account {phone : Numéro du compte de test, par exemple 0700000099} {--name=App Review : Nom affiché}')]
#[Description('Crée ou met à jour le compte de test des stores (connexion par code fixe, sans SMS)')]
class ReviewAccountCommand extends Command
{
    public function handle(EnrolAppRelais $enrol, AuditLogger $audit): int
    {
        $phone = PhoneNumber::tryParse(is_string($this->argument('phone')) ? $this->argument('phone') : null);

        if ($phone === null) {
            $this->components->error('Numéro invalide : indiquez un numéro ivoirien, par exemple 0700000099.');

            return self::FAILURE;
        }

        $user = User::findByPhone($phone);

        if ($user?->isStaff()) {
            $this->components->error('Ce numéro appartient à un membre de l’équipe : choisissez un numéro dédié au test.');

            return self::FAILURE;
        }

        $password = $this->secret('Mot de passe de l’application ('.PasswordPolicy::minLength().' caractères minimum)');
        $confirmation = $this->secret('Confirmez le mot de passe');
        $validator = Validator::make(['password' => $password, 'password_confirmation' => $confirmation], ['password' => PasswordPolicy::rules()], PasswordPolicy::messages());

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $created = $user === null;
        $name = is_string($this->option('name')) && trim($this->option('name')) !== '' ? trim($this->option('name')) : 'App Review';

        $password = is_string($password) ? $password : '';

        DB::transaction(function () use (&$user, $phone, $password, $name, $enrol, $audit, $created): void {
            $user ??= (new User(['status' => UserStatus::Active]))->setPhoneNumber($phone);
            $user->fill(['name' => $name, 'password' => $password, 'status' => UserStatus::Active])->save();
            $enrol->ensure($user);

            $audit->record($created ? 'users.review_account_created' : 'users.review_account_updated', $user, ['phone' => $phone->masked()]);
        });

        $this->components->info(($created ? 'Compte de test créé' : 'Compte de test mis à jour').' : '.$phone->e164.'.');

        if (OtpPolicy::reviewCodeFor($phone) === null) {
            $this->components->warn('Connexion par code pas encore active pour ce numéro. Ajoutez au .env : OTP_REVIEW_NUMBERS='.$phone->e164.' et OTP_REVIEW_CODE=<4 à 8 chiffres>, puis php artisan optimize.');
        } else {
            $this->components->info('Connexion par code active : le code fixe de OTP_REVIEW_CODE est accepté pour ce numéro, sans SMS.');
        }

        return self::SUCCESS;
    }
}
