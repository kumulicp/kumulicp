<?php

/**
 * Invoice emails attach a PDF that Cashier renders with Dompdf. Dompdf was once
 * listed only under require-dev, so `composer install --no-dev` (every
 * production deploy) left it out and every invoice email failed with
 * "Class Dompdf\Options not found". Tests run with dev packages installed, so
 * the class check alone would never catch that: assert how it is required.
 */
it('requires dompdf for production, not just for development', function () {
    $composer = json_decode(file_get_contents(base_path('composer.json')), true);

    expect($composer['require'])->toHaveKey('dompdf/dompdf')
        ->and($composer['require-dev'] ?? [])->not->toHaveKey('dompdf/dompdf');
});

it('can load the class the configured invoice renderer needs', function () {
    expect(config('cashier.invoices.renderer'))->toBe(Laravel\Cashier\Invoices\DompdfInvoiceRenderer::class)
        ->and(class_exists(Dompdf\Options::class))->toBeTrue();
});
