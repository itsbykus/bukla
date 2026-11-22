<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\EsnafPanelProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    EsnafPanelProvider::class,
];
