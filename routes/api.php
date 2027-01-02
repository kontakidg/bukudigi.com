<?php

use App\Http\Controllers\ReaderAppController;
use Illuminate\Support\Facades\Route;

// API aplikasi Reader Android & iPhone: login token, tanpa sesi/cookie.
Route::controller(ReaderAppController::class)->prefix('reader')->name('reader.')->group(function () {
    Route::post('/login', 'tokenLogin')->middleware('throttle:20,1')->name('login');
    Route::post('/exchange', 'tokenExchange')->middleware('throttle:20,1')->name('exchange');
    Route::get('/tawaran', 'offers')->middleware('throttle:60,1')->name('offers');
    Route::middleware('reader.token')->group(function () {
        Route::post('/logout', 'tokenLogout')->name('logout');
        Route::get('/library', 'library')->name('library');
        Route::get('/file/{orderCode}/{format}', 'file')->whereIn('format', ['epub', 'pdf'])->middleware('throttle:60,1')->name('file');
        Route::post('/sync', 'sync')->middleware('throttle:60,1')->name('sync');
    });
});
