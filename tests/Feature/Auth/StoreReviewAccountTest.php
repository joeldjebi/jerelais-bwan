<?php

use App\Domain\Access\Enums\Role;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Auth\Data\PhoneNumber;
use App\Domain\Relais\Models\RelaisProfile;
use App\Models\User;

/*
 * Compte de test des stores (App Store, Google Play) : un numéro dédié se connecte avec un code fixe, sans SMS,
 * même quand le vrai fournisseur de SMS est branché ; tous les autres numéros gardent un code aléatoire par SMS.
 */

beforeEach(function () {
    $this->sms = fakeSms();
    config([
        'jerelais.sms.driver' => 'fournisseur-reel',
        'jerelais.otp.fixed_code' => '',
        'jerelais.otp.review_numbers' => '0700000099',
        'jerelais.otp.review_code' => '246810',
    ]);
});

function createReviewAccount(string $password = 'Review2026!'): void
{
    test()->artisan('jerelais:review-account', ['phone' => '0700000099'])
        ->expectsQuestion('Mot de passe de l’application (8 caractères minimum)', $password)
        ->expectsQuestion('Confirmez le mot de passe', $password)
        ->assertSuccessful();
}

it('crée le compte de test des stores : un Relais actif, avec mot de passe, audité', function () {
    createReviewAccount();

    $user = User::findByPhone(PhoneNumber::parse('0700000099'));

    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('App Review')
        ->and($user->hasRole(Role::Relais->value))->toBeTrue()
        ->and(RelaisProfile::withoutCommuneRestriction()->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'users.review_account_created')->exists())->toBeTrue();
});

it('connecte le compte de test avec le code fixe, sans SMS, malgré le vrai fournisseur', function () {
    createReviewAccount();

    $this->postJson(route('api.v1.auth.otp.request'), ['phone' => '0700000099'])->assertAccepted();
    expect($this->sms->sent)->toBe([]);

    $this->postJson(route('api.v1.auth.otp.verify'), ['phone' => '0700000099', 'code' => '246810', ...deviceFields()])
        ->assertCreated()
        ->assertJsonPath('data.password_required', false);

    expect(AuditLog::query()->where('action', 'auth.otp.requested')->latest('id')->first()->payload['review_account'])->toBeTrue();
});

it('connecte aussi le compte de test par mot de passe', function () {
    createReviewAccount();

    $this->postJson(route('api.v1.auth.login'), ['phone' => '0700000099', 'password' => 'Review2026!', ...deviceFields()])->assertSuccessful();
});

it('ne donne le code de test à aucun autre numéro : ils reçoivent un vrai code par SMS', function () {
    User::factory()->create()->setPhoneNumber(PhoneNumber::parse('0707070707'))->save();

    $this->postJson(route('api.v1.auth.otp.request'), ['phone' => '0707070707'])->assertAccepted();
    expect($this->sms->sent)->toHaveCount(1);

    $this->postJson(route('api.v1.auth.otp.verify'), ['phone' => '0707070707', 'code' => '246810', ...deviceFields()])->assertUnprocessable();
});

it('désactive le code de test sans numéro listé, et le signale au contrôle de production', function () {
    config(['jerelais.otp.review_numbers' => '']);

    $this->postJson(route('api.v1.auth.otp.request'), ['phone' => '0700000099'])->assertAccepted();
    expect($this->sms->sent)->toHaveCount(1);

    $this->artisan('jerelais:check-production')->expectsOutputToContain('Code des comptes de test des stores réservé à des numéros listés');
});

it('refuse de transformer un compte de l’équipe en compte de test', function () {
    User::factory()->withRole(Role::Admin)->create()->setPhoneNumber(PhoneNumber::parse('0700000099'))->save();

    $this->artisan('jerelais:review-account', ['phone' => '0700000099'])->assertFailed();
});
