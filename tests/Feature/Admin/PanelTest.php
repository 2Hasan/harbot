<?php

it('serves the login page under the configured panel path', function () {
    $this->get('/'.config()->string('panel.path').'/login')->assertOk();
});

it('sends a guest from the style page to the login page', function () {
    $this->get('/'.config()->string('panel.path').'/style')->assertRedirect();
});
