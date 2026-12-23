<?php

use App\Models\User;

it('protects the panel from framing and from guessed file types', function () {
    User::factory()->create();

    $this->get('/'.config()->string('panel.path').'/login')
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('keeps the browser on HTTPS once the panel is served over it', function () {
    User::factory()->create();

    $this->get('https://localhost/'.config()->string('panel.path').'/login')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('creates no account with a known password when the database is seeded', function () {
    $this->seed();

    expect(User::query()->count())->toBe(0);
});
