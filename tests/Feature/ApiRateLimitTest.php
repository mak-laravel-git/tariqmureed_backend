<?php

use Illuminate\Support\Facades\Route;

it('lets the website server read far more than 120 times a minute from one address', function () {
    foreach (range(1, 150) as $attempt) {
        $this->getJson('/api/v1/ads')->assertOk();
    }

    $this->getJson('/api/v1/ads')->assertOk()->assertHeader('X-RateLimit-Limit', 3000);
});

it('keeps the lower limit for requests that change something, counted apart from reads', function () {
    foreach (range(1, 130) as $attempt) {
        $this->getJson('/api/v1/ads')->assertOk();
    }

    Route::post('rate-limit-probe', fn () => response()->noContent())->middleware('throttle:api');

    $this->postJson('/rate-limit-probe')->assertNoContent()->assertHeader('X-RateLimit-Limit', 120)->assertHeader('X-RateLimit-Remaining', 119);
});
