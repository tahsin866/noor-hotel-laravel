<?php

use App\Http\Controllers\ChallanController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\reports\ChallanReportController;
use App\Http\Controllers\reports\InvoiceReportController;
use App\Http\Controllers\reports\PaymentReportController;
use App\Http\Controllers\reports\PurchaseReportController;
use Illuminate\Support\Facades\Route;

/*
| These endpoints are called by the app's own pages with fetch(), so they use the
| browser session ('web') and require a logged-in user. Each group is then limited
| to the permission that guards the matching page.
*/
Route::middleware(['web', 'auth'])->group(function () {
    Route::middleware('permission:manage_parties')->group(function () {
        Route::post('party', [PartyController::class, 'store']);
        Route::put('party/{party}', [PartyController::class, 'update']);
        Route::delete('party/{party}', [PartyController::class, 'destroy']);
        Route::get('party/{party}/print', [PartyController::class, 'print']);
    });

    Route::middleware('permission:manage_products')->group(function () {
        Route::get('products', [ProductController::class, 'index']);
        Route::post('products', [ProductController::class, 'store']);
        Route::get('products/{product}/print', [ProductController::class, 'print']);
        Route::get('products/{product}', [ProductController::class, 'show']);
        Route::put('products/{product}', [ProductController::class, 'update']);
        Route::delete('products/{product}', [ProductController::class, 'destroy']);
        Route::get('attachments/product/{path}', [ProductController::class, 'serveAttachment'])->name('attachments.product');
    });

    Route::get('products/{product}/summary-challan', [ProductController::class, 'summaryChallan'])
        ->middleware('permission:manage_products,manage_challans');

    // Challans are listed on the payments page too, and printed by print-only roles.
    Route::middleware('permission:manage_challans,print_challans,manage_payments')->group(function () {
        Route::get('challans', [ChallanController::class, 'index']);
        Route::get('challans/{id}', [ChallanController::class, 'show']);
    });

    Route::middleware('permission:manage_challans,print_challans')->group(function () {
        Route::post('challans/print-batch', [ChallanController::class, 'printBatch']);
        Route::get('challans/{id}/print', [ChallanController::class, 'print']);
    });

    // The purchase-order page creates challans from an order.
    Route::post('challans', [ChallanController::class, 'store'])
        ->middleware('permission:manage_challans,manage_products');

    Route::middleware('permission:manage_challans')->group(function () {
        Route::put('challans/{id}', [ChallanController::class, 'update']);
        Route::delete('challans/{id}', [ChallanController::class, 'destroy']);
    });

    Route::patch('challans/{id}/status', [ChallanController::class, 'updateStatus'])
        ->middleware('permission:manage_challans,dispatch_challans,cancel_challans');

    Route::middleware('permission:manage_invoices')->group(function () {
        Route::post('invoices', [InvoiceController::class, 'store']);
        Route::put('invoices/{id}', [InvoiceController::class, 'update']);
        Route::get('invoices/{id}/print', [InvoiceController::class, 'print']);
        Route::post('invoices/{id}/mark-printed', [InvoiceController::class, 'markPrinted']);
    });

    // The payments page lists invoices, records payment status and can delete invoices.
    Route::middleware('permission:manage_invoices,manage_payments')->group(function () {
        Route::get('invoices', [InvoiceController::class, 'index']);
        Route::get('invoices/{id}', [InvoiceController::class, 'show']);
        Route::delete('invoices/{id}', [InvoiceController::class, 'destroy']);
        Route::patch('invoices/{id}/status', [InvoiceController::class, 'updateStatus']);
        Route::get('invoices/{id}/payment-history', [InvoiceController::class, 'paymentHistory']);
    });

    Route::middleware('permission:manage_payments')->group(function () {
        Route::get('payments', [PaymentController::class, 'index']);
        Route::get('payments/report', [InvoiceController::class, 'report']);
        Route::post('payments/bulk', [InvoiceController::class, 'bulkPayment']);
        Route::get('attachments/payment/{path}', [InvoiceController::class, 'servePaymentAttachment'])->name('attachments.payment');
    });

    Route::middleware('permission:view_reports')->prefix('reports')->group(function () {
        Route::get('purchase', [PurchaseReportController::class, 'index']);
        Route::get('challan', [ChallanReportController::class, 'index']);
        Route::get('invoice', [InvoiceReportController::class, 'index']);
        Route::get('payment', [PaymentReportController::class, 'index']);
        Route::get('payment/pdf', [PaymentReportController::class, 'pdf']);
    });
});
