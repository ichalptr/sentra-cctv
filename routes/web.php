<?php

use App\Http\Controllers\NvrController;
use App\Http\Controllers\NvrDownloadController;
use App\Http\Controllers\SessionController;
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
        Route::get('/settings/cameras', [NvrController::class, 'settings'])->name('settings.cameras');
        Route::put('/settings/cameras/area-button', [NvrController::class, 'areaButton'])->name('settings.area-button');
        Route::put('/settings/nvr/{nvr}/labels', [NvrController::class, 'labels'])->middleware('throttle:30,1,camera-labels')->name('nvr.labels');
        Route::put('/nvr/{nvr}', [NvrController::class, 'update'])->middleware('throttle:12,1')->name('nvr.update');
        Route::delete('/nvr/{nvr}', [NvrController::class, 'reset'])->middleware('throttle:12,1')->name('nvr.reset');
        Route::get('/settings/users', [UserAccessController::class, 'index'])->name('settings.users');
        Route::post('/users', [UserAccessController::class, 'store'])->middleware('throttle:20,1')->name('users.store');
        Route::patch('/users/{user}', [UserAccessController::class, 'update'])->middleware('throttle:20,1')->name('users.update');
    });
    Route::redirect('/workspace', '/nvr');
    Route::get('/', [NvrController::class, 'index']);
    Route::get('/nvr/playback', [NvrController::class, 'playback'])->middleware('throttle:30,1,playback-ui')->name('nvr.playback');
    Route::post('/nvr/downloads', [NvrDownloadController::class, 'plan'])->middleware('throttle:12,1,export-plan')->name('nvr.downloads');
    Route::get('/nvr/downloads/{camera}/{start}/{end}', [NvrDownloadController::class, 'download'])
        ->whereNumber(['start', 'end'])->middleware(['signed', 'throttle:120,1,export-file'])->name('nvr.download');
    Route::get('/nvr-recording/{nvr}/{channel}/{start}/{end}/{session}/{file}', [NvrController::class, 'recording'])
        ->whereNumber('channel')->where(['start' => '[0-9]{10}', 'end' => '[0-9]{10}', 'session' => '[a-f0-9]{16}', 'file' => '[a-zA-Z0-9_-]+\.(m3u8|mp4|m4s|ts)'])->middleware('throttle:600,1,record-media')->name('nvr.recording');
    Route::get('/nvr', [NvrController::class, 'index'])->name('nvr.index');
    Route::get('/nvr-stream/{nvr}/{channel}/{profile}/{file}', [NvrController::class, 'stream'])
        ->whereNumber('channel')->where('profile', 'main|sub')->where('file', '[a-zA-Z0-9_-]+\.(m3u8|mp4|m4s|ts)')->middleware('throttle:2400,1,live-media')->name('nvr.stream');
    Route::post('/logout', [SessionController::class, 'logout'])->name('logout');
});
