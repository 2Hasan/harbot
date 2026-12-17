<?php

use App\Exports\ExportWriter;
use App\Jobs\GenerateExport;
use App\Models\Export;

it('keeps a negative group id as a number, and still disarms a formula', function () {
    $path = storage_path('framework/testing/export-'.uniqid().'.csv');
    $writer = new ExportWriter($path, 'csv');

    $writer->open();
    $writer->write([-1001234567890, '=HYPERLINK("http://example.test")', "\t=1+1", 'plain']);
    $writer->close();

    $content = (string) file_get_contents($path);
    unlink($path);

    expect($content)->toContain('-1001234567890,')
        ->not->toContain("'-1001234567890")
        ->toContain("'=HYPERLINK")
        ->toContain("'\t=1+1");
});

it('marks an export failed when its worker is stopped, so it never stays queued', function () {
    $export = Export::query()->create([
        'bot_id' => makeBot()->id,
        'kind' => 'users',
        'format' => 'csv',
        'filters' => [],
        'status' => Export::QUEUED,
    ]);

    (new GenerateExport($export->id))->failed(null);

    expect($export->refresh()->status)->toBe(Export::FAILED)
        ->and($export->error)->not->toBeNull();
});

it('gives the export job less time than its worker and its queue', function () {
    $timeout = (new GenerateExport(1))->timeout;

    expect($timeout)->toBeLessThan(config()->integer('horizon.defaults.exports.timeout'))
        ->toBeLessThan(config()->integer('queue.connections.redis.retry_after'));
});
