<?php

use Durai\TeamChat\Http\Controllers\AssetController;
use Durai\TeamChat\Http\Controllers\ChatController;
use Durai\TeamChat\Http\Middleware\NotPreviousUrl;
use Illuminate\Support\Facades\Route;

Route::prefix(config('team-chat.routes.prefix', 'team-chat'))->name('team-chat.')->group(function () {
    Route::get('assets/{file}', AssetController::class)->where('file', '[a-z\-]+\.(js|css)')->name('asset');

    Route::middleware(config('team-chat.routes.middleware', ['web', 'auth']))->whereNumber(['conversation', 'user'])->group(function () {
        Route::get('bootstrap', [ChatController::class, 'bootstrap'])->name('bootstrap');
        Route::get('poll', [ChatController::class, 'poll'])->name('poll');
        Route::get('inbox', [ChatController::class, 'inbox'])->name('inbox');
        Route::get('people', [ChatController::class, 'people'])->name('people');
        Route::post('direct/{user}', [ChatController::class, 'direct'])->name('direct');
        Route::get('conversations/{conversation}', [ChatController::class, 'show'])->name('show');
        Route::post('conversations/{conversation}/messages', [ChatController::class, 'send'])
            ->middleware('throttle:' . (int) config('team-chat.messages.per_minute', 40) . ',1')->name('send');
        Route::post('conversations/{conversation}/files', [ChatController::class, 'upload'])
            ->middleware('throttle:' . (int) config('team-chat.messages.per_minute', 40) . ',1')->name('upload');
        Route::post('conversations/{conversation}/read', [ChatController::class, 'read'])->name('read');
        Route::get('documents', [ChatController::class, 'documents'])->name('documents');
        // loaded by <img> / <audio>: kept out of the session's "previous URL"
        Route::get('files/{message}', [ChatController::class, 'file'])->whereNumber('message')->middleware(NotPreviousUrl::class)->name('file');
    });
});
