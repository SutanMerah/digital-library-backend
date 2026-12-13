<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BookController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DownloadController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware(['firebase.auth', 'user.active'])
    ->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/books', [BookController::class, 'index']);
        Route::get('/books/{id}', [BookController::class, 'show'])->whereNumber('id');
        Route::get('/books/{id}/download', [BookController::class, 'download'])->whereNumber('id');

        Route::get('/categories', [CategoryController::class, 'index']);

        Route::get('/downloads', [DownloadController::class, 'index']);
        Route::post('/downloads', [DownloadController::class, 'store']);
        Route::delete('/downloads/{id}', [DownloadController::class, 'destroy'])->whereNumber('id');
    });
