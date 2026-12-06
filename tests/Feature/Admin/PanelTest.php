<?php

it('serves the login page under the configured panel path', function () {
    $this->get('/'.config()->string('panel.path').'/login')->assertOk();
});

it('sends a guest from the style page to the login page', function () {
    $this->get('/'.config()->string('panel.path').'/style')->assertRedirect();
});

it('sends the root address to the panel instead of the stock welcome page', function () {
    $this->get('/')->assertRedirect('/'.config()->string('panel.path'));
});
