<?php

use App\Http\Controllers\Api\DeployHookController;
use App\Http\Controllers\Api\HoursPdfController;
use App\Http\Controllers\Api\InvoicePdfController;
use App\Http\Controllers\Api\LibraryDownloadController;
use App\Http\Controllers\Api\LibraryUploadController;
use App\Http\Controllers\Api\NewsItemController;
use App\Http\Controllers\Api\ReceiptUploadController;
use App\Http\Controllers\Api\ReportPdfController;
use App\Http\Controllers\Api\ShowdownRequestController;
use App\Http\Controllers\Api\SocialImageController;
use App\Http\Controllers\Api\TaxDocumentUploadController;
use Illuminate\Support\Facades\Route;

Route::post('news', NewsItemController::class)->middleware('throttle:60,1')->name('api.news.store');
Route::post('showdown/requests', ShowdownRequestController::class)->middleware('throttle:60,1')->name('api.showdown.requests.store');
Route::post('deploy/{monitor}', DeployHookController::class)->middleware('throttle:30,1')->name('api.deploy.hook');
Route::post('bookkeeping/receipts/{entry}', ReceiptUploadController::class)->whereNumber('entry')->middleware(['signed:relative', 'throttle:30,1,receipt-upload'])->name('api.bookkeeping.receipt');
Route::get('bookkeeping/reports/{user}/{report}/{year}/{quarter?}', ReportPdfController::class)->whereNumber(['user', 'year', 'quarter'])->whereIn('report', ['btw', 'year'])->middleware(['signed:relative', 'throttle:30,1,report-pdf'])->name('api.bookkeeping.report');
Route::get('bookkeeping/invoices/{user}/{invoice}', InvoicePdfController::class)->whereNumber(['user', 'invoice'])->middleware(['signed:relative', 'throttle:30,1,invoice-pdf'])->name('api.bookkeeping.invoice');
Route::get('hours/report/{user}/{year}', HoursPdfController::class)->whereNumber(['user', 'year'])->middleware(['signed:relative', 'throttle:30,1,hours-pdf'])->name('api.hours.report');
Route::post('library/{user}', LibraryUploadController::class)->whereNumber('user')->middleware(['signed:relative', 'throttle:30,1,library-upload'])->name('api.library.upload');
Route::get('library/{upload}', LibraryDownloadController::class)->whereNumber('upload')->middleware(['signed:relative', 'throttle:30,1,library-download'])->name('api.library.download');
Route::get('social/{post}/image', SocialImageController::class)->whereNumber('post')->middleware(['signed:relative', 'throttle:30,1,social-image'])->name('api.social.image');
Route::post('bookkeeping/taxes/{user}', TaxDocumentUploadController::class)->whereNumber('user')->middleware(['signed:relative', 'throttle:30,1,tax-document-upload'])->name('api.bookkeeping.taxes');
