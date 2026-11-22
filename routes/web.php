<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Brand component preview (docs/brand). Local development only.
Route::get('/_bukla', function () {
    abort_unless(app()->isLocal(), 404);

    return view('bukla-preview');
})->name('bukla.preview');
