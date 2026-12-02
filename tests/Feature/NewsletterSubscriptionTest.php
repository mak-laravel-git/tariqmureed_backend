<?php

use App\Enums\RoleEnum;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

it('signs an email address up for the daily briefing', function () {
    $this->postJson('/api/v1/newsletter/subscribers', ['email' => 'Fan@Example.com'])
        ->assertCreated()
        ->assertJsonPath('data.message', 'Thanks for subscribing. The daily briefing is on its way.');

    expect(NewsletterSubscriber::query()->pluck('email')->all())->toBe(['fan@example.com']);
});

it('does not store the same address twice', function () {
    $this->postJson('/api/v1/newsletter/subscribers', ['email' => 'fan@example.com'])->assertCreated();
    $this->postJson('/api/v1/newsletter/subscribers', ['email' => ' FAN@example.com '])->assertCreated();

    expect(NewsletterSubscriber::query()->count())->toBe(1);
});

it('rejects an address that is not an email', function (string $email) {
    $this->postJson('/api/v1/newsletter/subscribers', ['email' => $email])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect(NewsletterSubscriber::query()->count())->toBe(0);
})->with(['', 'not-an-email', 'two@@example.com']);

describe('the subscribers list in the dashboard', function () {
    beforeEach(function () {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    });

    function signInForSubscribers(RoleEnum $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        Sanctum::actingAs($user);
    }

    it('lists the addresses newest first and filters them', function () {
        NewsletterSubscriber::factory()->create(['email' => 'first@example.com']);
        NewsletterSubscriber::factory()->create(['email' => 'second@example.org']);
        signInForSubscribers(RoleEnum::ADMIN);

        $this->getJson('/api/v1/admin/newsletter-subscribers')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.title', 'second@example.org')
            ->assertJsonPath('data.0.subtitle', 'Daily briefing')
            ->assertJsonPath('data.1.title', 'first@example.com');

        $this->getJson('/api/v1/admin/newsletter-subscribers?q=example.org')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'second@example.org');
    });

    it('shows one address', function () {
        $subscriber = NewsletterSubscriber::factory()->create(['email' => 'fan@example.com']);
        signInForSubscribers(RoleEnum::SUPER_ADMIN);

        $this->getJson("/api/v1/admin/newsletter-subscribers/{$subscriber->id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'fan@example.com');
        $this->getJson('/api/v1/admin/newsletter-subscribers/999999')->assertNotFound();
    });

    it('keeps the addresses from visitors and from accounts without the permission', function () {
        NewsletterSubscriber::factory()->create();

        $this->getJson('/api/v1/admin/newsletter-subscribers')->assertUnauthorized();

        signInForSubscribers(RoleEnum::USER);
        $this->getJson('/api/v1/admin/newsletter-subscribers')->assertForbidden();
    });
});
