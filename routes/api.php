<?php

use App\Http\Controllers\Api\DeployHookController;
use App\Http\Controllers\Api\NewsItemController;
use App\Http\Controllers\Api\ReceiptUploadController;
use Illuminate\Support\Facades\Route;

Route::post('news', NewsItemController::class)->middleware('throttle:60,1')->name('api.news.store');
Route::post('deploy/{monitor}', DeployHookController::class)->middleware('throttle:30,1')->name('api.deploy.hook');
Route::post('bookkeeping/receipts/{entry}', ReceiptUploadController::class)->whereNumber('entry')->middleware(['signed:relative', 'throttle:30,1,receipt-upload'])->name('api.bookkeeping.receipt');
