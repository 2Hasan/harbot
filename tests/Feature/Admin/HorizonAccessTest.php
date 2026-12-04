<?php

use App\Models\User;

it('keeps Horizon under the panel path', function () {
    expect(config('horizon.path'))->toBe(config('panel.path').'/horizon');
});

it('does not show the Horizon dashboard to a guest', function () {
    $this->get('/'.config('panel.path').'/horizon')->assertForbidden();
});

it('shows the Horizon dashboard to the signed-in owner', function () {
    $this->actingAs(User::factory()->create())
        ->get('/'.config('panel.path').'/horizon')
        ->assertOk();
});
