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

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('party', [PartyController::class, 'store'])->middleware('permission:create_parties');
    Route::put('party/{party}', [PartyController::class, 'update'])->middleware('permission:update_parties');
    Route::delete('party/{party}', [PartyController::class, 'destroy'])->middleware('permission:delete_parties');
    Route::get('party/{party}/print', [PartyController::class, 'print'])->middleware('permission:view_parties');

    Route::get('products', [ProductController::class, 'index'])->middleware('permission:view_products');
    Route::post('products', [ProductController::class, 'store'])->middleware('permission:create_products');
    Route::get('products/{product}/print', [ProductController::class, 'print'])->middleware('permission:view_products');
    Route::get('products/{product}/summary-challan', [ProductController::class, 'summaryChallan'])->middleware('permission:view_products');
    Route::get('products/{product}', [ProductController::class, 'show'])->middleware('permission:view_products');
    Route::put('products/{product}', [ProductController::class, 'update'])->middleware('permission:update_products');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->middleware('permission:delete_products');

    Route::get('challans', [ChallanController::class, 'index'])->middleware('permission:view_challans,view_payments');
    Route::post('challans', [ChallanController::class, 'store'])->middleware('permission:create_challans');
    Route::post('challans/print-batch', [ChallanController::class, 'printBatch'])->middleware('permission:print_challans');
    Route::get('challans/{id}', [ChallanController::class, 'show'])->middleware('permission:view_challans');
    Route::put('challans/{id}', [ChallanController::class, 'update'])->middleware('permission:update_challans');
    Route::delete('challans/{id}', [ChallanController::class, 'destroy'])->middleware('permission:delete_challans');
    Route::patch('challans/{id}/status', [ChallanController::class, 'updateStatus'])->middleware('permission:dispatch_challans,cancel_challans');
    Route::get('challans/{id}/print', [ChallanController::class, 'print'])->middleware('permission:print_challans');

    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('permission:view_invoices,view_payments');
    Route::post('invoices', [InvoiceController::class, 'store'])->middleware('permission:create_invoices');
    Route::get('invoices/{id}', [InvoiceController::class, 'show'])->middleware('permission:view_invoices');
    Route::put('invoices/{id}', [InvoiceController::class, 'update'])->middleware('permission:update_invoices');
    Route::delete('invoices/{id}', [InvoiceController::class, 'destroy'])->middleware('permission:delete_invoices');
    Route::get('invoices/{id}/print', [InvoiceController::class, 'print'])->middleware('permission:print_invoices');
    Route::post('invoices/{id}/mark-printed', [InvoiceController::class, 'markPrinted'])->middleware('permission:print_invoices');
    Route::patch('invoices/{id}/status', [InvoiceController::class, 'updateStatus'])->middleware('permission:create_payments');
    Route::get('invoices/{id}/payment-history', [InvoiceController::class, 'paymentHistory'])->middleware('permission:view_invoices,view_payments');
    Route::get('payments', [PaymentController::class, 'index'])->middleware('permission:view_payments');
    Route::get('payments/report', [InvoiceController::class, 'report'])->middleware('permission:view_payments');
    Route::post('payments/bulk', [InvoiceController::class, 'bulkPayment'])->middleware('permission:create_payments');

    Route::get('reports/purchase', [PurchaseReportController::class, 'index'])->middleware('permission:view_purchase_reports');
    Route::get('reports/challan', [ChallanReportController::class, 'index'])->middleware('permission:view_challan_reports');
    Route::get('reports/invoice', [InvoiceReportController::class, 'index'])->middleware('permission:view_invoice_reports');
    Route::get('reports/payment', [PaymentReportController::class, 'index'])->middleware('permission:view_payment_reports');
    Route::get('reports/payment/pdf', [PaymentReportController::class, 'pdf'])->middleware('permission:view_payment_reports');
    Route::get('attachments/product/{path}', [ProductController::class, 'serveAttachment'])->name('attachments.product')->middleware('permission:view_products');
    Route::get('attachments/payment/{path}', [InvoiceController::class, 'servePaymentAttachment'])->name('attachments.payment')->middleware('permission:view_invoices,view_payments,view_payment_reports');
});
