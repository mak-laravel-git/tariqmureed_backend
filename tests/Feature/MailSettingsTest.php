<?php

use App\Enums\RoleEnum;
use App\Models\Setting;
use App\Models\User;
use App\Support\MailSettings;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function signInForMail(RoleEnum $role = RoleEnum::ADMIN): void
{
    $user = User::factory()->create();
    $user->assignRole($role->value);
    Sanctum::actingAs($user);
}

it('lets an admin save smtp settings without returning the password', function () {
    signInForMail();

    $this->putJson('/api/v1/admin/mail', [
        'mailer' => 'smtp',
        'host' => 'smtp.example.com',
        'port' => 587,
        'username' => 'mailer@example.com',
        'password' => 'secret-pass',
        'scheme' => 'smtp',
        'fromAddress' => 'hello@tmnsport.test',
        'fromName' => 'TMN Sport',
    ])
        ->assertOk()
        ->assertJsonPath('data.host', 'smtp.example.com')
        ->assertJsonPath('data.hasPassword', true)
        ->assertJsonMissingPath('data.password');

    expect(Setting::query()->where('key', 'mail.password')->value('value'))->not->toBe('secret-pass')
        ->and(MailSettings::resolved()['password'])->toBe('secret-pass');
});

it('keeps the saved password when the field is left blank', function () {
    signInForMail();

    $this->putJson('/api/v1/admin/mail', [
        'mailer' => 'smtp',
        'host' => 'smtp.example.com',
        'port' => 587,
        'username' => 'mailer@example.com',
        'password' => 'keep-me',
        'scheme' => 'smtp',
        'fromAddress' => 'hello@tmnsport.test',
        'fromName' => 'TMN Sport',
    ])->assertOk();

    $this->putJson('/api/v1/admin/mail', [
        'mailer' => 'smtp',
        'host' => 'smtp.example.com',
        'port' => 587,
        'username' => 'mailer@example.com',
        'password' => '',
        'scheme' => 'smtp',
        'fromAddress' => 'hello@tmnsport.test',
        'fromName' => 'TMN Sport',
    ])->assertOk();

    expect(MailSettings::resolved()['password'])->toBe('keep-me');
});

it('sends a test email through the admin endpoint', function () {
    Mail::fake();
    signInForMail();

    $this->putJson('/api/v1/admin/mail', [
        'mailer' => 'log',
        'host' => '',
        'port' => 2525,
        'username' => '',
        'password' => '',
        'scheme' => '',
        'fromAddress' => 'hello@tmnsport.test',
        'fromName' => 'TMN Sport',
    ])->assertOk();

    $this->postJson('/api/v1/admin/mail/test', ['to' => 'editor@example.com'])
        ->assertOk()
        ->assertJsonPath('data.message', 'Test email sent to editor@example.com.');
});

it('does not expose mail settings on the public settings endpoint', function () {
    Setting::query()->updateOrCreate(['key' => 'mail.host'], ['value' => 'smtp.secret.internal']);

    $this->getJson('/api/v1/settings')
        ->assertOk()
        ->assertJsonMissing(['smtp.secret.internal']);
});
