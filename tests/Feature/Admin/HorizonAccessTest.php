<?php

use App\Models\User;

it('keeps Horizon under the panel path', function () {
    expect(config()->string('horizon.path'))->toBe(config()->string('panel.path').'/horizon');
});

it('does not show the Horizon dashboard to a guest', function () {
    // The owner account exists, so the installer guard does not apply and Horizon's own gate answers.
    User::factory()->create();

    $this->get('/'.config()->string('panel.path').'/horizon')->assertForbidden();
});

it('shows the Horizon dashboard to the signed-in owner', function () {
    $this->actingAs(User::factory()->create())
        ->get('/'.config()->string('panel.path').'/horizon')
        ->assertOk();
});
