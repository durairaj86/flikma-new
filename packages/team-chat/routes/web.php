<?php

use Durai\TeamChat\Http\Controllers\AssetController;
use Durai\TeamChat\Http\Controllers\ChatController;
use Durai\TeamChat\Http\Middleware\NotPreviousUrl;
use Illuminate\Support\Facades\Route;

Route::prefix(config('team-chat.routes.prefix', 'team-chat'))->name('team-chat.')->group(function () {
    Route::get('assets/{file}', AssetController::class)->where('file', '[a-z\-]+\.(js|css)')->name('asset');
    Route::get('stickers/{pack}/{code}.png', [AssetController::class, 'sticker'])->where(['pack' => '[a-z0-9\-]+', 'code' => '[a-z0-9\-]+'])->name('sticker');

    // every chat address is a background request: marked first, before auth, so it never becomes the session's "previous URL"
    // (back() / language switch) nor, when signed out, the "intended URL" a login returns to (a 401 is answered instead)
    Route::middleware(array_merge([NotPreviousUrl::class], config('team-chat.routes.middleware', ['web', 'auth'])))->whereNumber(['conversation', 'user'])->group(function () {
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
        Route::get('stickers', [ChatController::class, 'stickers'])->name('stickers');
        Route::post('conversations/{conversation}/sticker', [ChatController::class, 'sendSticker'])
            ->middleware('throttle:' . (int) config('team-chat.messages.per_minute', 40) . ',1')->name('sticker.send');
        Route::get('document-types', [ChatController::class, 'documentTypes'])->name('document-types');
        Route::get('groups', [ChatController::class, 'groups'])->name('groups');
        Route::post('groups', [ChatController::class, 'createGroup'])->middleware('throttle:20,1')->name('groups.store');
        Route::get('conversations/{conversation}/members', [ChatController::class, 'members'])->name('members');
        Route::post('conversations/{conversation}/members', [ChatController::class, 'addMembers'])->name('members.add');
        Route::patch('conversations/{conversation}/members/{user}', [ChatController::class, 'setAdmin'])->name('members.admin');
        Route::delete('conversations/{conversation}/members/{user}', [ChatController::class, 'removeMember'])->name('members.remove');
        Route::patch('conversations/{conversation}', [ChatController::class, 'rename'])->name('rename');
        Route::post('messages/{message}/react', [ChatController::class, 'react'])->whereNumber('message')->middleware('throttle:60,1')->name('react');
        Route::get('messages/{message}/info', [ChatController::class, 'info'])->whereNumber('message')->name('info');
        Route::post('messages/{message}/forward', [ChatController::class, 'forward'])->whereNumber('message')->middleware('throttle:20,1')->name('forward');
        Route::delete('messages/{message}', [ChatController::class, 'destroyMessage'])->whereNumber('message')->middleware('throttle:30,1')->name('messages.destroy');
        Route::get('files/{message}', [ChatController::class, 'file'])->whereNumber('message')->name('file');
        Route::get('files/{message}/thumb', [ChatController::class, 'thumb'])->whereNumber('message')->name('file.thumb');
    });
});
