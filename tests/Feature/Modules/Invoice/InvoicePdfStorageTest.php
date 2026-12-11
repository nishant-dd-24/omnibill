<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Modules\Invoice\Application\Adapters\InvoiceRendererInterface;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Invoice\Infrastructure\Jobs\GenerateInvoicePdfJob;
use Modules\Tenant\Domain\Models\Tenant;

uses(RefreshDatabase::class);

it('can build the real S3 disk that invoice PDFs are saved to', function () {
    // Building the disk makes no network call; it fails only when the S3
    // package is missing.
    $disk = Storage::build([
        'driver' => 's3',
        'key' => 'test-key',
        'secret' => 'test-secret',
        'region' => 'us-east-1',
        'bucket' => 'test-bucket',
        'endpoint' => 'http://127.0.0.1:9',
        'use_path_style_endpoint' => true,
    ]);

    expect($disk->getAdapter())->toBeInstanceOf(AwsS3V3Adapter::class);
});

it('fails the job and keeps no PDF link when the PDF could not be saved', function () {
    $tenant = Tenant::create(['name' => 'Test Tenant', 'status' => 'active']);
    $invoice = Invoice::factory()->create(['tenant_id' => $tenant->id, 'number' => 'INV-002']);

    $renderer = Mockery::mock(InvoiceRendererInterface::class);
    $renderer->shouldReceive('render')->andReturn('pdf-bytes');
    $this->app->instance(InvoiceRendererInterface::class, $renderer);

    // The s3 disk reports a failed write by returning false, not by throwing.
    Storage::shouldReceive('disk->put')->once()->andReturn(false);

    expect(fn () => GenerateInvoicePdfJob::dispatchSync($tenant->id, $invoice->id))
        ->toThrow(RuntimeException::class);

    expect($invoice->fresh()?->pdf_url)->toBeNull();
});
