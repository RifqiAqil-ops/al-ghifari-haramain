<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartureController;
use App\Http\Controllers\EquipmentCategoryController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\EquipmentDistributionController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\JamaahController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\Hotel\HotelDashboardController;
use App\Http\Controllers\Hotel\HotelExchangeRateController;
use App\Http\Controllers\Hotel\HotelReservationController;
use App\Http\Controllers\Hotel\HotelInvoiceController;
use App\Http\Controllers\Hotel\HotelMasterController;
use App\Http\Controllers\Hotel\HotelCustomerController;
use App\Http\Controllers\Hotel\HotelReportController;
use App\Http\Controllers\Intelligence\IntelligenceDashboardController;
use App\Http\Controllers\Intelligence\AiAssistantController;
use App\Http\Controllers\Intelligence\SmartFinancialController;
use App\Http\Controllers\Intelligence\PredictiveAnalyticsController;
use App\Http\Controllers\Intelligence\DepartureIntelligenceController;
use App\Http\Controllers\Intelligence\DocumentIntelligenceController;
use App\Http\Controllers\Intelligence\SmartCrmController;
use App\Http\Controllers\Intelligence\AlertCenterController;
use App\Http\Controllers\Intelligence\ReportGeneratorController;
use App\Http\Controllers\Intelligence\AutomationEngineController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes - Al Ghifari Haramain Management System
|--------------------------------------------------------------------------
*/

// Redirect root to dashboard or login
Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);

    Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email');

    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->name('password.update');
});

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // 1. Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    // Profile & Password (available to all logged-in users)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // 2. Modul Jamaah
    Route::middleware('permission:jamaah.export')->group(function () {
        Route::get('/jamaah/export/pdf', [JamaahController::class, 'exportPdf'])->name('jamaah.export.pdf');
        Route::get('/jamaah/export/excel', [JamaahController::class, 'exportExcel'])->name('jamaah.export.excel');
        Route::get('/jamaahs/export-pdf', [JamaahController::class, 'exportPdf'])->name('jamaahs.export-pdf');
        Route::get('/jamaahs/export-excel', [JamaahController::class, 'exportExcel'])->name('jamaahs.export-excel');
    });

    Route::middleware('permission:jamaah.create')->group(function () {
        Route::get('/jamaah/create', [JamaahController::class, 'create'])->name('jamaah.create');
        Route::get('/jamaahs/create', [JamaahController::class, 'create'])->name('jamaahs.create');
        Route::post('/jamaah', [JamaahController::class, 'store'])->name('jamaah.store');
        Route::post('/jamaahs', [JamaahController::class, 'store'])->name('jamaahs.store');

        Route::get('/registrations/create', [RegistrationController::class, 'create'])->name('registrations.create');
        Route::get('/jamaahs/register', [RegistrationController::class, 'create'])->name('jamaahs.register');
        Route::post('/registrations', [RegistrationController::class, 'store'])->name('registrations.store');
    });

    Route::middleware('permission:jamaah.document')->group(function () {
        Route::post('/jamaah/{jamaah}/documents', [JamaahController::class, 'uploadDocument'])->name('jamaah.documents.upload')->whereNumber('jamaah');
        Route::post('/jamaah/documents/{document}/verify', [JamaahController::class, 'verifyDocument'])->name('jamaah.documents.verify')->whereNumber('document');
        Route::get('/jamaah/documents/{document}/download', [JamaahController::class, 'downloadDocument'])->name('jamaah.documents.download')->whereNumber('document');
    });

    Route::middleware('permission:jamaah.edit')->group(function () {
        Route::get('/jamaah/{jamaah}/edit', [JamaahController::class, 'edit'])->name('jamaah.edit')->whereNumber('jamaah');
        Route::get('/jamaahs/{jamaah}/edit', [JamaahController::class, 'edit'])->name('jamaahs.edit')->whereNumber('jamaah');
        Route::put('/jamaah/{jamaah}', [JamaahController::class, 'update'])->name('jamaah.update')->whereNumber('jamaah');
        Route::put('/jamaahs/{jamaah}', [JamaahController::class, 'update'])->name('jamaahs.update')->whereNumber('jamaah');
        Route::patch('/jamaah/{jamaah}', [JamaahController::class, 'update'])->whereNumber('jamaah');
        Route::patch('/jamaahs/{jamaah}', [JamaahController::class, 'update'])->whereNumber('jamaah');
        Route::post('/registrations/{registration}/cancel', [RegistrationController::class, 'cancel'])->name('registrations.cancel')->whereNumber('registration');
        Route::get('/registrations/{registration}/edit', [RegistrationController::class, 'edit'])->name('registrations.edit')->whereNumber('registration');
        Route::put('/registrations/{registration}', [RegistrationController::class, 'update'])->name('registrations.update')->whereNumber('registration');
    });

    Route::middleware('permission:jamaah.delete')->group(function () {
        Route::delete('/jamaah/{jamaah}', [JamaahController::class, 'destroy'])->name('jamaah.destroy')->whereNumber('jamaah');
        Route::delete('/jamaahs/{jamaah}', [JamaahController::class, 'destroy'])->name('jamaahs.destroy')->whereNumber('jamaah');
    });

    Route::middleware('permission:jamaah.view')->group(function () {
        Route::get('/jamaah', [JamaahController::class, 'index'])->name('jamaah.index');
        Route::get('/jamaahs', [JamaahController::class, 'index'])->name('jamaahs.index');
        Route::get('/jamaah/{jamaah}', [JamaahController::class, 'show'])->name('jamaah.show')->whereNumber('jamaah');
        Route::get('/jamaahs/{jamaah}', [JamaahController::class, 'show'])->name('jamaahs.show')->whereNumber('jamaah');
        Route::get('/jamaah/{jamaah}/print-form', [JamaahController::class, 'printForm'])->name('jamaah.print-form')->whereNumber('jamaah');

        Route::get('/registrations', [RegistrationController::class, 'index'])->name('registrations.index');
        Route::get('/registrations/{registration}', [RegistrationController::class, 'show'])->name('registrations.show')->whereNumber('registration');
    });

    // 3. Modul Paket
    Route::middleware('permission:package.create')->group(function () {
        Route::get('/packages/create', [PackageController::class, 'create'])->name('packages.create');
        Route::post('/packages', [PackageController::class, 'store'])->name('packages.store');
        Route::post('/packages/{package}/duplicate', [PackageController::class, 'duplicate'])->name('packages.duplicate')->whereNumber('package');
    });

    Route::middleware('permission:package.edit')->group(function () {
        Route::get('/packages/{package}/edit', [PackageController::class, 'edit'])->name('packages.edit')->whereNumber('package');
        Route::put('/packages/{package}', [PackageController::class, 'update'])->name('packages.update')->whereNumber('package');
        Route::patch('/packages/{package}', [PackageController::class, 'update'])->whereNumber('package');
    });

    Route::middleware('permission:package.delete')->group(function () {
        Route::delete('/packages/{package}', [PackageController::class, 'destroy'])->name('packages.destroy')->whereNumber('package');
    });

    Route::middleware('permission:package.view')->group(function () {
        Route::get('/packages', [PackageController::class, 'index'])->name('packages.index');
        Route::get('/packages/{package}', [PackageController::class, 'show'])->name('packages.show')->whereNumber('package');
    });

    // 4. Modul Keberangkatan & Manifest
    Route::middleware('permission:departure.create')->group(function () {
        Route::get('/departures/create', [DepartureController::class, 'create'])->name('departures.create');
        Route::post('/departures', [DepartureController::class, 'store'])->name('departures.store');
    });

    Route::middleware('permission:departure.manifest')->group(function () {
        Route::get('/departures/{departure}/manifest-pdf', [DepartureController::class, 'printManifest'])->name('departures.manifest')->whereNumber('departure');
        Route::get('/departures/{departure}/manifest', [DepartureController::class, 'printManifest'])->name('departures.manifest-pdf')->whereNumber('departure');
    });

    Route::middleware('permission:departure.edit')->group(function () {
        Route::get('/departures/{departure}/edit', [DepartureController::class, 'edit'])->name('departures.edit')->whereNumber('departure');
        Route::put('/departures/{departure}', [DepartureController::class, 'update'])->name('departures.update')->whereNumber('departure');
        Route::patch('/departures/{departure}', [DepartureController::class, 'update'])->whereNumber('departure');
        Route::patch('/departures/{departure}/status', [DepartureController::class, 'updateStatus'])->name('departures.status')->whereNumber('departure');
        Route::patch('/departures/{departure}/update-status', [DepartureController::class, 'updateStatus'])->name('departures.update-status')->whereNumber('departure');
        Route::patch('/departures/checklist/{checklist}', [DepartureController::class, 'updateChecklist'])->name('departures.checklist')->whereNumber('checklist');
        Route::patch('/departures/checklist/{checklist}/update', [DepartureController::class, 'updateChecklist'])->name('departures.checklist.update')->whereNumber('checklist');
    });

    Route::middleware('permission:departure.delete')->group(function () {
        Route::delete('/departures/{departure}', [DepartureController::class, 'destroy'])->name('departures.destroy')->whereNumber('departure');
    });

    Route::middleware('permission:departure.view')->group(function () {
        Route::get('/departures', [DepartureController::class, 'index'])->name('departures.index');
        Route::get('/departures-calendar', [DepartureController::class, 'calendar'])->name('departures.calendar');
        Route::get('/departures/{departure}', [DepartureController::class, 'show'])->name('departures.show')->whereNumber('departure');
    });

    // 5. Modul Keuangan & Pembayaran
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::middleware('permission:finance.payment')->group(function () {
            Route::post('/invoices/{invoice}/payments', [FinanceController::class, 'storePayment'])->name('invoices.payments.store')->whereNumber('invoice');
            Route::post('/invoices/{invoice}/payment', [FinanceController::class, 'storePayment'])->name('payments.store')->whereNumber('invoice');
        });

        Route::middleware('permission:finance.cancel')->group(function () {
            Route::patch('/payments/{payment}/cancel', [FinanceController::class, 'cancelPayment'])->name('payments.cancel')->whereNumber('payment');
        });

        Route::middleware('permission:finance.expense')->group(function () {
            Route::post('/expenses', [FinanceController::class, 'storeExpense'])->name('expenses.store');
            Route::get('/expenses/{expense}/edit', [FinanceController::class, 'editExpense'])->name('expenses.edit')->whereNumber('expense');
            Route::put('/expenses/{expense}', [FinanceController::class, 'updateExpense'])->name('expenses.update')->whereNumber('expense');
        });

        Route::middleware('permission:finance.refund')->group(function () {
            Route::post('/refunds', [FinanceController::class, 'storeRefund'])->name('refunds.store');
            Route::patch('/refunds/{refund}/approve', [FinanceController::class, 'approveRefund'])->name('refunds.approve')->whereNumber('refund');
        });

        Route::middleware('permission:finance.view')->group(function () {
            Route::get('/summary', [FinanceController::class, 'summary'])->name('summary');
            Route::get('/invoices', [FinanceController::class, 'invoices'])->name('invoices');
            Route::get('/invoices-list', [FinanceController::class, 'invoices'])->name('invoices.index');
            Route::get('/invoices/{invoice}', [FinanceController::class, 'showInvoice'])->name('invoices.show')->whereNumber('invoice');
            Route::get('/payments', [FinanceController::class, 'payments'])->name('payments');
            Route::get('/payments-list', [FinanceController::class, 'payments'])->name('payments.index');
            Route::get('/payments/{payment}/receipt-pdf', [FinanceController::class, 'printReceipt'])->name('receipt')->whereNumber('payment');
            Route::get('/payments/{payment}/receipt', [FinanceController::class, 'printReceipt'])->name('payments.receipt-pdf')->whereNumber('payment');
            Route::get('/expenses', [FinanceController::class, 'expenses'])->name('expenses');
            Route::get('/expenses-list', [FinanceController::class, 'expenses'])->name('expenses.index');
            Route::get('/refunds', [FinanceController::class, 'refunds'])->name('refunds');
            Route::get('/refunds-list', [FinanceController::class, 'refunds'])->name('refunds.index');
        });
    });

    // 6. Modul Laporan
    Route::prefix('reports')->name('reports.')->middleware('permission:report.view')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/payments', [ReportController::class, 'payments'])->name('payments');
        Route::get('/receivables', [ReportController::class, 'receivables'])->name('receivables');
        Route::get('/profit-loss', [ReportController::class, 'profitLoss'])->name('profit-loss');
        Route::get('/profit-loss-departures', [ReportController::class, 'departuresProfitLoss'])->name('profit-loss-departures');
        Route::get('/profit-loss-departures/{departure}', [ReportController::class, 'departureProfitLossDetail'])->name('profit-loss-departures.show')->whereNumber('departure');
        Route::get('/departures', [ReportController::class, 'departures'])->name('departures');
    });

    // 7. Modul User & Role
    Route::middleware('permission:role.manage')->group(function () {
        Route::get('/roles', [UserController::class, 'roles'])->name('users.roles');
        Route::post('/roles/{role}/permissions', [UserController::class, 'updateRolePermissions'])->name('users.roles.update')->whereNumber('role');
        Route::put('/roles/{role}/permissions', [UserController::class, 'updateRolePermissions'])->name('roles.update')->whereNumber('role');
    });

    // Fitur Create New Admin Account (Hanya Admin & Super Admin)
    Route::middleware('role:Admin|Super Admin')->group(function () {
        Route::get('/users/create-admin', [UserController::class, 'createAdmin'])->name('users.create-admin');
        Route::post('/users/create-admin', [UserController::class, 'storeAdmin'])->name('users.store-admin');
    });

    Route::middleware('permission:user.create')->group(function () {
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
    });

    Route::middleware('permission:user.edit')->group(function () {
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit')->whereNumber('user');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update')->whereNumber('user');
        Route::patch('/users/{user}', [UserController::class, 'update'])->whereNumber('user');
        Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status')->whereNumber('user');
    });

    Route::middleware('permission:user.delete')->group(function () {
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy')->whereNumber('user');
    });

    Route::middleware('permission:user.view')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show')->whereNumber('user');
    });

    // 8. Modul WhatsApp
    Route::prefix('whatsapp')->name('whatsapp.')->group(function () {
        Route::middleware('permission:whatsapp.send')->group(function () {
            Route::post('/send', [WhatsAppController::class, 'sendMessage'])->name('send');
        });
        Route::middleware('permission:whatsapp.template')->group(function () {
            Route::post('/templates', [WhatsAppController::class, 'storeTemplate'])->name('templates.store');
            Route::put('/templates/{template}', [WhatsAppController::class, 'updateTemplate'])->name('templates.update')->whereNumber('template');
        });
        Route::middleware('permission:whatsapp.view')->group(function () {
            Route::get('/', [WhatsAppController::class, 'index'])->name('index');
            Route::get('/templates', [WhatsAppController::class, 'templates'])->name('templates');
            Route::get('/templates-list', [WhatsAppController::class, 'templates'])->name('templates.index');
        });
    });

    // 9. Modul Notifikasi & Audit Log
    Route::middleware('permission:notification.view')->group(function () {
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read')->whereNumber('notification');
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read.patch')->whereNumber('notification');
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    });

    Route::middleware('permission:audit.view')->group(function () {
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/audit-logs/{log}', [AuditLogController::class, 'show'])->name('audit-logs.show')->whereNumber('log');
    });

    // Modul Logistik & Perlengkapan
    Route::prefix('equipment')->name('equipment.')->group(function () {
        Route::middleware('permission:equipment.view')->group(function () {
            Route::get('/', [EquipmentController::class, 'index'])->name('index');
            Route::get('/items/{equipment}', [EquipmentController::class, 'show'])->name('show')->whereNumber('equipment');

            // Kategori
            Route::get('/categories', [EquipmentCategoryController::class, 'index'])->name('categories.index');

            // Distribusi
            Route::get('/distributions', [EquipmentDistributionController::class, 'index'])->name('distributions.index');
            Route::get('/distributions/{distribution}', [EquipmentDistributionController::class, 'show'])->name('distributions.show')->whereNumber('distribution');

            // Riwayat Mutasi Stok
            Route::get('/mutations', [EquipmentDistributionController::class, 'mutations'])->name('mutations.index');
            Route::get('/mutations-list', [EquipmentDistributionController::class, 'mutations'])->name('mutations');
        });

        Route::middleware('permission:equipment.create')->group(function () {
            Route::get('/items/create', [EquipmentController::class, 'create'])->name('create');
            Route::post('/items', [EquipmentController::class, 'store'])->name('store');
            Route::post('/categories', [EquipmentCategoryController::class, 'store'])->name('categories.store');
        });

        Route::middleware('permission:equipment.edit')->group(function () {
            Route::get('/items/{equipment}/edit', [EquipmentController::class, 'edit'])->name('edit')->whereNumber('equipment');
            Route::put('/items/{equipment}', [EquipmentController::class, 'update'])->name('update')->whereNumber('equipment');
            Route::put('/categories/{category}', [EquipmentCategoryController::class, 'update'])->name('categories.update')->whereNumber('category');
        });

        Route::middleware('permission:equipment.delete')->group(function () {
            Route::delete('/items/{equipment}', [EquipmentController::class, 'destroy'])->name('destroy')->whereNumber('equipment');
            Route::delete('/categories/{category}', [EquipmentCategoryController::class, 'destroy'])->name('categories.destroy')->whereNumber('category');
        });

        Route::middleware('permission:equipment.stock')->group(function () {
            Route::post('/items/{equipment}/stock', [EquipmentController::class, 'mutateStock'])->name('stock.mutate')->whereNumber('equipment');
            Route::post('/items/{equipment}/mutate-stock', [EquipmentController::class, 'mutateStock'])->name('stock')->whereNumber('equipment');
        });

        Route::middleware('permission:equipment.distribute')->group(function () {
            Route::get('/distributions/create', [EquipmentDistributionController::class, 'create'])->name('distributions.create');
            Route::post('/distributions', [EquipmentDistributionController::class, 'store'])->name('distributions.store');
            Route::match(['post', 'patch'], '/distributions/{distribution}/cancel', [EquipmentDistributionController::class, 'cancel'])->name('distributions.cancel')->whereNumber('distribution');
        });
    });

    // 10. Modul Pengaturan
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::middleware('permission:setting.edit')->group(function () {
            Route::put('/company', [SettingController::class, 'updateCompany'])->name('update');
            Route::put('/company-profile', [SettingController::class, 'updateCompany'])->name('company.update');
            Route::post('/banks', [SettingController::class, 'storeBankAccount'])->name('banks.store');
            Route::put('/banks/{bankAccount}', [SettingController::class, 'updateBankAccount'])->name('banks.update')->whereNumber('bankAccount');
            Route::delete('/banks/{bankAccount}', [SettingController::class, 'deleteBankAccount'])->name('banks.delete')->whereNumber('bankAccount');
        });
        Route::middleware('permission:setting.view')->group(function () {
            Route::get('/', [SettingController::class, 'index'])->name('index');
        });
    });

    // 12. HOTEL BUSINESS MANAGEMENT (Lini Bisnis ke-3)
    Route::prefix('hotel')->name('hotel.')->middleware('permission:hotel.view')->group(function () {
        // Dashboard
        Route::get('/', [HotelDashboardController::class, 'index'])->name('dashboard');

        // Exchange Rates Live Engine
        Route::get('/rates', [HotelExchangeRateController::class, 'index'])->name('rates.index');
        Route::middleware('permission:hotel.finance')->group(function () {
            Route::post('/rates/refresh', [HotelExchangeRateController::class, 'refresh'])->name('rates.refresh');
            Route::post('/rates/override', [HotelExchangeRateController::class, 'override'])->name('rates.override');
        });

        // Hotel Master & Rooms
        Route::get('/master', [HotelMasterController::class, 'index'])->name('master.index');
        Route::middleware('permission:hotel.manage')->group(function () {
            Route::get('/master/create', [HotelMasterController::class, 'create'])->name('master.create');
            Route::post('/master', [HotelMasterController::class, 'store'])->name('master.store');
            Route::post('/master/{hotel}/room-types', [HotelMasterController::class, 'storeRoomType'])->name('master.room-types.store')->whereNumber('hotel');
        });
        Route::get('/master/{hotel}', [HotelMasterController::class, 'show'])->name('master.show')->whereNumber('hotel');

        // Customers / Travel Agencies
        Route::get('/customers', [HotelCustomerController::class, 'index'])->name('customers.index');
        Route::middleware('permission:hotel.manage')->group(function () {
            Route::get('/customers/create', [HotelCustomerController::class, 'create'])->name('customers.create');
            Route::post('/customers', [HotelCustomerController::class, 'store'])->name('customers.store');
        });
        Route::get('/customers/{customer}', [HotelCustomerController::class, 'show'])->name('customers.show')->whereNumber('customer');

        // Reservations
        Route::get('/reservations', [HotelReservationController::class, 'index'])->name('reservations.index');
        Route::middleware('permission:hotel.manage')->group(function () {
            Route::get('/reservations/create', [HotelReservationController::class, 'create'])->name('reservations.create');
            Route::post('/reservations', [HotelReservationController::class, 'store'])->name('reservations.store');
            Route::post('/reservations/{reservation}/cancel', [HotelReservationController::class, 'cancel'])->name('reservations.cancel')->whereNumber('reservation');
        });
        Route::get('/reservations/{reservation}', [HotelReservationController::class, 'show'])->name('reservations.show')->whereNumber('reservation');

        // Invoices & Mixed-Currency Payments
        Route::get('/invoices', [HotelInvoiceController::class, 'index'])->name('invoices.index');
        Route::middleware('permission:hotel.manage')->group(function () {
            Route::get('/invoices/{invoice}/edit', [HotelInvoiceController::class, 'edit'])->name('invoices.edit')->whereNumber('invoice');
            Route::put('/invoices/{invoice}', [HotelInvoiceController::class, 'update'])->name('invoices.update')->whereNumber('invoice');
        });
        Route::get('/invoices/{invoice}', [HotelInvoiceController::class, 'show'])->name('invoices.show')->whereNumber('invoice');
        Route::get('/invoices/{invoice}/print', [HotelInvoiceController::class, 'print'])->name('invoices.print')->whereNumber('invoice');
        Route::middleware('permission:hotel.finance')->group(function () {
            Route::post('/invoices/{invoice}/payments', [HotelInvoiceController::class, 'storePayment'])->name('invoices.payments.store')->whereNumber('invoice');
        });

        // Consolidated Financial Reports
        Route::middleware('permission:hotel.finance')->group(function () {
            Route::get('/reports', [HotelReportController::class, 'index'])->name('reports.index');
        });
    });

    // 11. AL GHIFARI INTELLIGENCE SYSTEM
    Route::prefix('intelligence')->name('intelligence.')->middleware('permission:intelligence.view')->group(function () {
        // 1. Executive Intelligence Dashboard
        Route::get('/', [IntelligenceDashboardController::class, 'index'])->name('dashboard');

        // 2. AI Business Assistant & Personal Companion
        Route::middleware('permission:intelligence.chat')->group(function () {
            Route::get('/assistant', [AiAssistantController::class, 'index'])->name('assistant.index');
            Route::post('/assistant/chat', [AiAssistantController::class, 'chat'])->name('assistant.chat');
            Route::post('/assistant/new-conversation', [AiAssistantController::class, 'newConversation'])->name('assistant.new');
            Route::post('/assistant/messages/{message}/feedback', [AiAssistantController::class, 'feedback'])->name('assistant.feedback')->whereNumber('message');
            Route::delete('/assistant/conversations/{conversation}/clear', [AiAssistantController::class, 'clearConversation'])->name('assistant.clear')->whereNumber('conversation');
            Route::post('/assistant/preferences', [AiAssistantController::class, 'savePreferences'])->name('assistant.preferences');
        });

        // 3. Smart Financial Intelligence
        Route::middleware('permission:intelligence.financial')->group(function () {
            Route::get('/financial', [SmartFinancialController::class, 'index'])->name('financial.index');
        });

        // 4. Predictive Analytics
        Route::get('/predictive', [PredictiveAnalyticsController::class, 'index'])->name('predictive.index');

        // 5. Smart Departure Intelligence
        Route::get('/departures', [DepartureIntelligenceController::class, 'index'])->name('departures.index');
        Route::get('/departures/{departure}', [DepartureIntelligenceController::class, 'show'])->name('departures.show')->whereNumber('departure');

        // 6. Smart Document Intelligence (OCR)
        Route::middleware('permission:intelligence.manage')->group(function () {
            Route::get('/documents', [DocumentIntelligenceController::class, 'index'])->name('documents.index');
            Route::post('/documents/{document}/analyze', [DocumentIntelligenceController::class, 'analyze'])->name('documents.analyze')->whereNumber('document');
            Route::post('/documents/ocr/{log}/approve', [DocumentIntelligenceController::class, 'approve'])->name('documents.approve')->whereNumber('log');
            Route::post('/documents/ocr/{log}/reject', [DocumentIntelligenceController::class, 'reject'])->name('documents.reject')->whereNumber('log');
        });

        // 7. Smart CRM
        Route::get('/crm', [SmartCrmController::class, 'index'])->name('crm.index');
        Route::get('/crm/{jamaah}', [SmartCrmController::class, 'profile'])->name('crm.profile')->whereNumber('jamaah');
        Route::middleware('permission:whatsapp.send')->group(function () {
            Route::post('/crm/follow-up', [SmartCrmController::class, 'sendFollowUp'])->name('crm.follow-up');
        });

        // 8. Smart Alert Center
        Route::get('/alerts', [AlertCenterController::class, 'index'])->name('alerts.index');
        Route::post('/alerts/scan', [AlertCenterController::class, 'scan'])->name('alerts.scan');
        Route::middleware('permission:intelligence.manage')->group(function () {
            Route::patch('/alerts/{alert}/resolve', [AlertCenterController::class, 'resolve'])->name('alerts.resolve')->whereNumber('alert');
            Route::patch('/alerts/{alert}/dismiss', [AlertCenterController::class, 'dismiss'])->name('alerts.dismiss')->whereNumber('alert');
        });

        // 9. AI Report Generator
        Route::get('/reports', [ReportGeneratorController::class, 'index'])->name('reports.index');
        Route::get('/reports/print', [ReportGeneratorController::class, 'print'])->name('reports.print');

        // 10. Automation Engine & Controlled Execution
        Route::middleware('permission:intelligence.manage')->group(function () {
            Route::get('/automation', [AutomationEngineController::class, 'index'])->name('automation.index');
            Route::patch('/automation/{rule}/toggle', [AutomationEngineController::class, 'toggle'])->name('automation.toggle')->whereNumber('rule');
            Route::post('/automation/{rule}/run', [AutomationEngineController::class, 'runRule'])->name('automation.run')->whereNumber('rule');
            Route::post('/automation/proposals/generate', [AutomationEngineController::class, 'generateProposals'])->name('automation.proposals.generate');
            Route::post('/automation/proposals/{proposal}/approve', [AutomationEngineController::class, 'approveProposal'])->name('automation.proposals.approve')->whereNumber('proposal');
            Route::post('/automation/proposals/{proposal}/reject', [AutomationEngineController::class, 'rejectProposal'])->name('automation.proposals.reject')->whereNumber('proposal');
        });
    });
});
