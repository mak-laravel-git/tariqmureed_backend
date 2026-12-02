<?php

use App\Models\NewsletterSubscriber;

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
