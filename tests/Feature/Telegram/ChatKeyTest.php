<?php

use App\Telegram\Updates\ChatKey;

it('orders a message by its chat', function () {
    expect(ChatKey::fromUpdate(['update_id' => 1, 'message' => ['chat' => ['id' => 555]]]))->toBe('555');
});

it('orders a group message by the group, not by the sender', function () {
    $update = ['update_id' => 1, 'message' => ['chat' => ['id' => -1001], 'from' => ['id' => 9]]];

    expect(ChatKey::fromUpdate($update))->toBe('-1001');
});

it('orders a button press by its message chat', function () {
    $update = ['update_id' => 1, 'callback_query' => ['from' => ['id' => 9], 'message' => ['chat' => ['id' => 777]]]];

    expect(ChatKey::fromUpdate($update))->toBe('777');
});

it('orders an update without a chat by its user', function () {
    $update = ['update_id' => 1, 'callback_query' => ['from' => ['id' => 9]]];

    expect(ChatKey::fromUpdate($update))->toBe('user:9');
});

it('puts updates with neither a chat nor a user in one shared queue', function () {
    expect(ChatKey::fromUpdate(['update_id' => 1, 'poll' => ['id' => 'x']]))->toBe('global');
});
