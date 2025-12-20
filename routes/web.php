<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\ContractController;
use App\Http\Controllers\API\MaintenanceRequestController;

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
    return view('welcome');
});

// Route to serve receipt PDF files (using /receipts/ to avoid storage directory conflicts)
Route::get('receipts/{filename}', [ContractController::class, 'serveReceiptPdf'])
    ->name('contracts.serve-receipt-pdf-web')
    ->where('filename', '[A-Za-z0-9\-_\.]+');

// Route to serve maintenance request images
Route::get('maintenance-images/{id}/{filename}', [MaintenanceRequestController::class, 'serveImage'])
    ->name('maintenance-requests.serve-image-web')
    ->where('id', '[0-9]+')
    ->where('filename', '[A-Za-z0-9\-_\.]+');
