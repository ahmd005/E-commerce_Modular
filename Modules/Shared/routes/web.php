<?php

use Illuminate\Support\Facades\Route;
use Modules\Shared\App\Http\Controllers\SharedController;
use Prometheus\RenderTextFormat;
use Prometheus\CollectorRegistry;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('shareds', SharedController::class)->names('shared');
});

Route::get('/test-connection', function () {
    return 'Hello from Laravel!';
});

Route::get('/metrics', function (CollectorRegistry $registry) {
    $renderer = new RenderTextFormat();
    $result = $renderer->render($registry->getMetricFamilySamples());

    return response($result, 200)
        ->header('Content-Type', RenderTextFormat::MIME_TYPE);
});
