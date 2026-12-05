<?php

it('gives the updates a queue of their own, with one attempt only', function () {
    $supervisors = config()->array('horizon.defaults', []);

    expect(array_keys($supervisors))->toBe(['updates', 'default', 'broadcasts', 'exports'])
        ->and(data_get($supervisors, 'updates.queue'))->toBe(['updates'])
        ->and(data_get($supervisors, 'updates.tries'))->toBe(1);
});

it('keeps each queue on its own supervisor, so a long job never delays a reply', function () {
    foreach (config()->array('horizon.defaults', []) as $name => $supervisor) {
        expect(data_get($supervisor, 'queue'))->toHaveCount(1, 'supervisor '.$name);
    }
});

it('keeps the Redis retry window longer than every job timeout', function () {
    $timeouts = array_map(
        fn (mixed $supervisor): int => is_array($supervisor) && is_int($supervisor['timeout'] ?? null) ? $supervisor['timeout'] : 0,
        config()->array('horizon.defaults', []),
    );

    expect(config()->integer('queue.connections.redis.retry_after'))->toBeGreaterThan(max([0, ...$timeouts]));
});

it('raises a long-wait alert for the updates queue', function () {
    expect(config()->array('horizon.waits', []))->toHaveKey('redis:updates');
});
