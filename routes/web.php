<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\QuickBooksController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return redirect()->route('quickbooks.index');
});

// QuickBooks Integration Routes
Route::get('/quickbooks', [QuickBooksController::class, 'index'])->name('quickbooks.index');
Route::get('/quickbooks/connect', [QuickBooksController::class, 'connect'])->name('quickbooks.connect');
Route::post('/quickbooks/store-credentials', [QuickBooksController::class, 'storeCredentials'])->name('quickbooks.store-credentials');
Route::get('/quickbooks/callback', [QuickBooksController::class, 'callback'])->name('quickbooks.callback');
Route::get('/quickbooks/create-vendor-bill', [QuickBooksController::class, 'createVendorBill'])->name('quickbooks.create-vendor-bill');
Route::post('/quickbooks/store-vendor-bill', [QuickBooksController::class, 'storeVendorBill'])->name('quickbooks.store-vendor-bill');
Route::get('/quickbooks/vendor-bills', [QuickBooksController::class, 'vendorBills'])->name('quickbooks.vendor-bills');
Route::post('/quickbooks/disconnect', [QuickBooksController::class, 'disconnect'])->name('quickbooks.disconnect');

// Cron endpoint for token refresh (secure token required)
Route::get('/quickbooks/cron/refresh-token', [QuickBooksController::class, 'cronRefreshToken'])->name('quickbooks.cron.refresh-token');

