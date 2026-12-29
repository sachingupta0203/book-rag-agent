<?php

use App\Http\Controllers\AskController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AskController::class, 'index']);

// throttle:20,1 = at most 20 questions a minute: a cheap guard against a runaway API bill.
Route::post('/books/{book}/ask', [AskController::class, 'ask'])->middleware('throttle:20,1');
Route::post('/questions/{question}/rate', [AskController::class, 'rate']);
