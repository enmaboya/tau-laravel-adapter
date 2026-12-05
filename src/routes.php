<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tau\ServerFunctionController;

Route::match(['GET', 'POST'], '/_serverFn/{id}', ServerFunctionController::class)
    ->where('id', '[A-Za-z0-9_-]+');
