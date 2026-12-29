<?php

use App\Http\Controllers\AskController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\ChunkController;
use App\Http\Controllers\CostController;
use App\Http\Controllers\EvalController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

// No login: this is a local learning app. Don't expose it to the internet as it is.

Route::get('/', [AskController::class, 'index'])->name('ask');
// throttle:20,1 = at most 20 questions a minute: a cheap guard against a runaway API bill.
Route::post('/books/{book}/ask', [AskController::class, 'ask'])->middleware('throttle:20,1')->name('ask.send');
Route::post('/questions/{question}/rate', [AskController::class, 'rate'])->name('questions.rate');

Route::get('/books', [BookController::class, 'index'])->name('books.index');
Route::post('/books/preview', [BookController::class, 'preview'])->name('books.preview');
Route::post('/books', [BookController::class, 'store'])->name('books.store');
Route::get('/books/{book}', [BookController::class, 'show'])->name('books.show');
Route::patch('/books/{book}', [BookController::class, 'update'])->name('books.update');
Route::post('/books/{book}/reingest', [BookController::class, 'reingest'])->name('books.reingest');
Route::delete('/books/{book}', [BookController::class, 'destroy'])->name('books.destroy');

Route::post('/chunks/{chunk}/pin', [ChunkController::class, 'pin'])->name('chunks.pin');

Route::get('/books/{book}/search', [SearchController::class, 'show'])->name('books.search');
Route::get('/books/{book}/questions', [QuestionController::class, 'index'])->name('books.questions');

Route::get('/books/{book}/evals', [EvalController::class, 'index'])->name('evals.index');
Route::post('/books/{book}/evals', [EvalController::class, 'store'])->name('evals.store');
Route::get('/evals/{run}', [EvalController::class, 'show'])->name('evals.show');

Route::get('/costs', CostController::class)->name('costs');
Route::get('/settings', SettingsController::class)->name('settings');
