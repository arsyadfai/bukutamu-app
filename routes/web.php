<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GuestBookController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminReportController;

Route::get('/home', function () {
    return redirect('/');
})->name('home');

Route::get('/', function () {
    return response()
        ->view('home')
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
        ->header('Pragma', 'no-cache')
        ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
})->name('home.page');

Route::get('/about', function () {
    return view('about');
})->name('about');

Route::get('/contact', function () {
    return view('contact');
})->name('contact');

// Authenticated guest-book operations.
Route::middleware('auth')->group(function () {
    Route::get('/guestbook', [GuestBookController::class, 'index'])->name('guestbook.index');
    Route::post('/guestbook', [GuestBookController::class, 'store'])->name('guestbook.store');

    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // All administration pages, mutations, settings, and reports require login.
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'index'])->name('index');
        Route::delete('/{id}', [AdminController::class, 'destroy'])->name('destroy');
        Route::get('/{id}/edit', [AdminController::class, 'edit'])->name('edit');
        Route::put('/{id}', [AdminController::class, 'update'])->name('update');

        Route::get('/reports', [AdminReportController::class, 'index'])->name('reports');
        Route::post('/reports/export', [AdminReportController::class, 'export'])->name('reports.export');

        Route::get('/reports/male', [AdminController::class, 'showMaleGuests'])->name('male');
        Route::get('/reports/female', [AdminController::class, 'showFemaleGuests'])->name('female');

        Route::get('/statistics', [AdminController::class, 'showMonthlyStatistics'])->name('statistics');
        Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
        Route::post('/settings', [AdminController::class, 'updateSettings'])->name('updateSettings');
    });

    // Guest photos are served only to authenticated users.
    Route::get('/guest-photos/{filename}', function ($filename) {
        abort_unless(preg_match('/^[A-Za-z0-9-]+\\.jpg$/', $filename), 404);
        $path = storage_path('app/private/guest_photos/' . $filename);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->name('guest.photos');

    // This endpoint returns guest information and is intentionally authenticated.
    Route::get('/get-guest-by-phone', [GuestBookController::class, 'getGuestByPhone]);
});

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'login'])->name('login.submit')->middleware('guest');

// Face detection is not registered until a corresponding controller action exists.
