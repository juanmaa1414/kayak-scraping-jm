<?php

declare(strict_types=1);

use App\Http\Controllers\FlightsController;
use Illuminate\Support\Facades\Route;

// The four search parameters are accepted on the query string only. No
// path-parameter form is registered on purpose.
Route::get('/flights', [FlightsController::class, 'index']);
