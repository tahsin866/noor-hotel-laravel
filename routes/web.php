<?php

use App\Http\Controllers\ChallanPageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailedPurchaseOrdersController;
use App\Http\Controllers\InvoicePageController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\PaymentPageController;
use App\Http\Controllers\PoController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => redirect()->route('login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('party')->name('party.')->group(function () {
        Route::get('/', [PartyController::class, 'index'])->middleware('permission:view_parties')->name('index');
        Route::post('/', [PartyController::class, 'store'])->middleware('permission:create_parties');
    });

    Route::middleware(['permission:view_products'])->get('po', PoController::class)->name('po');

    Route::middleware(['permission:view_challans'])->get('chalans', ChallanPageController::class)->name('chalans');

    Route::middleware(['permission:view_invoices'])->get('invoices', InvoicePageController::class)->name('invoices');

    Route::middleware(['permission:view_payments'])->get('payments', PaymentPageController::class)->name('payments');

    Route::middleware('permission:view_purchase_reports,view_challan_reports,view_invoice_reports,view_payment_reports')->get('report', function () {
        return Inertia::render('noor-hotel/reports/report');
    })->name('report');

    Route::middleware('permission:view_purchase_reports')->get('report/purchase', function () {
        return Inertia::render('noor-hotel/reports/purchase-report', [
            'parties' => \App\Models\Party::select('id', 'party_name')->get(),
        ]);
    })->name('report.purchase');

    Route::middleware('permission:view_challan_reports')->get('report/challan', function () {
        return Inertia::render('noor-hotel/reports/challan-report', [
            'parties' => \App\Models\Party::select('id', 'party_name')->get(),
        ]);
    })->name('report.challan');

    Route::middleware('permission:view_invoice_reports')->get('report/invoice', function () {
        return Inertia::render('noor-hotel/reports/invoice-report', [
            'parties' => \App\Models\Party::select('id', 'party_name')->get(),
        ]);
    })->name('report.invoice');

    Route::middleware('permission:view_payment_reports')->get('report/payment', function () {
        return Inertia::render('noor-hotel/reports/payment-report', [
            'parties' => \App\Models\Party::select('id', 'party_name')->get(),
        ]);
    })->name('report.payment');

    Route::middleware('permission:view_emails')->get('emails', EmailedPurchaseOrdersController::class)->name('emails');

    Route::get('notifications', [NotificationsController::class, 'index'])->name('notifications');
    Route::post('notifications/read-all', [NotificationsController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationsController::class, 'read'])->name('notifications.read');
    Route::delete('notifications/{notification}', [NotificationsController::class, 'destroy'])->name('notifications.destroy');

    Route::middleware('permission:view_trash')->get('trash', [TrashController::class, 'index'])->name('trash');
    Route::middleware('permission:restore_trash')->post('trash/{model}/{id}/restore', [TrashController::class, 'restore'])->name('trash.restore');
    Route::middleware('permission:delete_trash')->delete('trash/{model}/{id}', [TrashController::class, 'destroy'])->name('trash.destroy');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->middleware('permission:view_users')->name('users.index');
        Route::post('users', [UserController::class, 'store'])->middleware('permission:create_users')->name('users.store');
        Route::put('users/{user}', [UserController::class, 'update'])->middleware('permission:update_users')->name('users.update');
        Route::delete('users/{user}', [UserController::class, 'destroy'])->middleware('permission:delete_users')->name('users.destroy');

        Route::get('roles', [RoleController::class, 'index'])->middleware('permission:view_roles')->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->middleware('permission:create_roles')->name('roles.store');
        Route::put('roles/{role}', [RoleController::class, 'update'])->middleware('permission:update_roles')->name('roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:delete_roles')->name('roles.destroy');

        Route::get('permissions', [PermissionController::class, 'index'])->middleware('permission:view_permissions')->name('permissions.index');
        Route::post('permissions', [PermissionController::class, 'store'])->middleware('permission:create_permissions')->name('permissions.store');
        Route::put('permissions/{permission}', [PermissionController::class, 'update'])->middleware('permission:update_permissions')->name('permissions.update');
        Route::delete('permissions/{permission}', [PermissionController::class, 'destroy'])->middleware('permission:delete_permissions')->name('permissions.destroy');
    });
});

require __DIR__.'/settings.php';
