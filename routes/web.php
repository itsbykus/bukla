<?php

use App\Http\Controllers\ManifestController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');

// Brand component preview (docs/brand). Local development only.
Route::get('/_bukla', function () {
    abort_unless(app()->isLocal(), 404);

    return view('bukla-preview');
})->name('bukla.preview');
