<?php

use App\Http\Controllers\NvrController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\StorageController;
use App\Http\Controllers\UserAccessController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/setup', [SessionController::class, 'setup'])->name('setup');
    Route::post('/setup', [SessionController::class, 'create'])->middleware('throttle:5,1');
    Route::get('/login', [SessionController::class, 'login'])->name('login');
    Route::post('/login', [SessionController::class, 'authenticate'])->middleware('throttle:10,1');
});
Route::middleware(['auth', 'active'])->group(function () {
    Route::middleware('admin')->group(function () {
        Route::redirect('/nvr/settings', '/settings');
        Route::get('/users', fn () => redirect()->route('settings.users'));
        Route::get('/settings', [NvrController::class, 'settings'])->name('settings.nvr');
        Route::put('/nvr/{nvr}', [NvrController::class, 'update'])->middleware('throttle:12,1')->name('nvr.update');
        Route::delete('/nvr/{nvr}', [NvrController::class, 'reset'])->middleware('throttle:12,1')->name('nvr.reset');
        Route::get('/settings/users', [UserAccessController::class, 'index'])->name('settings.users');
        Route::post('/users', [UserAccessController::class, 'store'])->middleware('throttle:20,1')->name('users.store');
        Route::patch('/users/{user}', [UserAccessController::class, 'update'])->middleware('throttle:20,1')->name('users.update');
        Route::get('/api/storage', [StorageController::class, 'status'])->name('storage.status');
        Route::put('/api/storage', [StorageController::class, 'configure'])->name('storage.configure');
        Route::post('/api/storage/run', [StorageController::class, 'run'])->middleware('throttle:6,1')->name('storage.run');
        Route::post('/api/storage/{id}/restore-test', [StorageController::class, 'restore'])->whereUuid('id')->name('storage.restore');
    });
    Route::redirect('/workspace', '/nvr');
    Route::get('/archives/{id}/video', [StorageController::class, 'play'])->whereUuid('id')->name('archives.play');
    Route::get('/', [NvrController::class, 'index']);
    Route::get('/nvr/playback', [NvrController::class, 'playback'])->middleware('throttle:30,1,playback-ui')->name('nvr.playback');
    Route::get('/nvr-recording/{nvr}/{channel}/{start}/{end}/{session}/{file}', [NvrController::class, 'recording'])
        ->whereNumber('channel')->where(['start' => '[0-9]{10}', 'end' => '[0-9]{10}', 'session' => '[a-f0-9]{16}', 'file' => '[a-zA-Z0-9_-]+\.(m3u8|mp4|m4s|ts)'])->middleware('throttle:600,1,record-media')->name('nvr.recording');
    Route::get('/nvr', [NvrController::class, 'index'])->name('nvr.index');
    Route::get('/nvr-stream/{nvr}/{channel}/{profile}/{file}', [NvrController::class, 'stream'])
        ->whereNumber('channel')->where('profile', 'main|sub')->where('file', '[a-zA-Z0-9_-]+\.(m3u8|mp4|m4s|ts)')->middleware('throttle:2400,1,live-media')->name('nvr.stream');
    Route::post('/logout', [SessionController::class, 'logout'])->name('logout');
});
