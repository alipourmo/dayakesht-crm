<?php
use Dayakesht\Controllers\AccountingController;
use Dayakesht\Controllers\AttachmentController;
use Dayakesht\Controllers\AuditController;
use Dayakesht\Controllers\AuthController;
use Dayakesht\Controllers\BackupController;
use Dayakesht\Controllers\CheckController;
use Dayakesht\Controllers\CommissionController;
use Dayakesht\Controllers\ConsultationController;
use Dayakesht\Controllers\DashboardController;
use Dayakesht\Controllers\ExpenseController;
use Dayakesht\Controllers\FarmController;
use Dayakesht\Controllers\InvoiceController;
use Dayakesht\Controllers\NotificationController;
use Dayakesht\Controllers\PartyController;
use Dayakesht\Controllers\PaymentController;
use Dayakesht\Controllers\ProductController;
use Dayakesht\Controllers\ReportController;
use Dayakesht\Controllers\SettingController;
use Dayakesht\Controllers\UserController;

/** @var \Dayakesht\Core\Router $router */
$router->get('/login', [AuthController::class, 'showLogin'], null, false);
$router->post('/login', [AuthController::class, 'login'], null, false);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/', [DashboardController::class, 'index'], 'dashboard.view');

// اشخاص و CRM
$router->get('/parties', [PartyController::class, 'index'], 'parties.view');
$router->get('/parties/create', [PartyController::class, 'create'], 'parties.create');
$router->post('/parties', [PartyController::class, 'store'], 'parties.create');
$router->get('/parties/{id}', [PartyController::class, 'show'], 'parties.view');
$router->get('/parties/{id}/edit', [PartyController::class, 'edit'], 'parties.edit');
$router->post('/parties/{id}/update', [PartyController::class, 'update'], 'parties.edit');
$router->post('/parties/{id}/toggle', [PartyController::class, 'toggle'], 'parties.edit');
$router->post('/parties/{id}/notes', [PartyController::class, 'addNote'], 'parties.edit');
$router->post('/parties/{id}/contacts', [PartyController::class, 'addContact'], 'parties.edit');

// مزارع
$router->get('/farms', [FarmController::class, 'index'], 'farms.view');
$router->get('/farms/create', [FarmController::class, 'create'], 'farms.manage');
$router->post('/farms', [FarmController::class, 'store'], 'farms.manage');
$router->get('/farms/{id}', [FarmController::class, 'show'], 'farms.view');
$router->get('/farms/{id}/edit', [FarmController::class, 'edit'], 'farms.manage');
$router->post('/farms/{id}/update', [FarmController::class, 'update'], 'farms.manage');
$router->post('/farms/{id}/activities', [FarmController::class, 'addActivity'], 'farms.manage');

// پرونده مشاوره؛ دسترسی‌ها مستقل از مزارع و اسناد مالی است.
$router->get('/consultations', [ConsultationController::class, 'index'], 'consultations.view');
$router->get('/consultations/create', [ConsultationController::class, 'create'], 'consultations.create');
$router->get('/consultations/followups', [ConsultationController::class, 'myFollowups'], 'consultations.view');
$router->get('/consultations/followups/manage', [ConsultationController::class, 'followupsIndex'], 'consultations.view');
$router->get('/consultations/laboratory-requests', [ConsultationController::class, 'laboratoryRequests'], 'consultations.view');
$router->get('/consultations/samples', [ConsultationController::class, 'samplesIndex'], 'consultations.view');
$router->post('/consultations', [ConsultationController::class, 'store'], 'consultations.create');
$router->get('/consultations/{id}', [ConsultationController::class, 'show'], 'consultations.view');
$router->post('/consultations/{id}/status', [ConsultationController::class, 'changeStatus'], 'consultations.manage_status');
$router->post('/consultations/{id}/assign', [ConsultationController::class, 'assign'], 'consultations.assign');
$router->post('/consultations/{id}/notes', [ConsultationController::class, 'addNote'], 'consultations.edit');
$router->post('/consultations/{id}/update', [ConsultationController::class, 'updateDetails'], 'consultations.update');
$router->post('/consultations/{id}/attachments', [ConsultationController::class, 'uploadAttachment'], 'consultations.upload');
$router->post('/consultations/{id}/samples', [ConsultationController::class, 'createSample'], 'samples.create');
$router->post('/consultations/{id}/lab-requests', [ConsultationController::class, 'createLabRequest'], 'lab_requests.create');
$router->post('/consultations/{id}/lab-results', [ConsultationController::class, 'createLabResult'], 'lab_results.create');
$router->post('/consultations/{id}/lab-results/{result}/attachments', [ConsultationController::class, 'uploadLabResultAttachment'], 'lab_results.upload');
$router->post('/consultations/{id}/lab-results/{result}/review', [ConsultationController::class, 'reviewLabResult'], 'lab_results.review');
$router->post('/consultations/{id}/lab-deliveries', [ConsultationController::class, 'createLabDelivery'], 'lab_deliveries.create');
$router->post('/consultations/{id}/lab-delivery-corrections', [ConsultationController::class, 'correctLabDelivery'], 'lab_deliveries.correct');
$router->post('/consultations/{id}/followups', [ConsultationController::class, 'createFollowup'], 'consultations.manage_followups');
$router->post('/consultations/{id}/followups/{followup}', [ConsultationController::class, 'finishFollowup'], 'consultations.manage_followups');

// محصولات
$router->get('/products', [ProductController::class, 'index'], 'products.view');
$router->get('/products/create', [ProductController::class, 'create'], 'products.manage');
$router->post('/products', [ProductController::class, 'store'], 'products.manage');
$router->post('/product-categories', [ProductController::class, 'storeCategory'], 'products.manage');
$router->get('/api/variants/{id}/price', [ProductController::class, 'price'], 'invoices.create');
$router->get('/products/{id}', [ProductController::class, 'show'], 'products.view');
$router->get('/products/{id}/edit', [ProductController::class, 'edit'], 'products.manage');
$router->post('/products/{id}/update', [ProductController::class, 'update'], 'products.manage');
$router->post('/products/{id}/variants', [ProductController::class, 'storeVariant'], 'products.manage');
$router->post('/products/{id}/prices', [ProductController::class, 'storePrice'], 'prices.manage');
$router->post('/products/{id}/costs', [ProductController::class, 'storeCost'], 'prices.manage');

// فاکتور
$router->get('/invoices', [InvoiceController::class, 'index'], 'invoices.view');
$router->get('/invoices/create', [InvoiceController::class, 'create'], 'invoices.create');
$router->post('/invoices', [InvoiceController::class, 'store'], 'invoices.create');
$router->get('/invoices/{id}', [InvoiceController::class, 'show'], 'invoices.view');
$router->get('/invoices/{id}/edit', [InvoiceController::class, 'edit'], 'invoices.create');
$router->post('/invoices/{id}/update', [InvoiceController::class, 'update'], 'invoices.create');
$router->post('/invoices/{id}/issue', [InvoiceController::class, 'issue'], 'invoices.issue');
$router->post('/invoices/{id}/cancel', [InvoiceController::class, 'cancel'], 'invoices.issue');
$router->post('/invoices/{id}/credit-note', [InvoiceController::class, 'creditNote'], 'invoices.adjust');
$router->get('/invoices/{id}/print', [InvoiceController::class, 'print'], 'invoices.view');
$router->get('/invoices/{id}/pdf', [InvoiceController::class, 'pdf'], 'invoices.view');

// دریافت و پرداخت
$router->get('/payments', [PaymentController::class, 'index'], 'payments.view');
$router->get('/payments/create', [PaymentController::class, 'create'], 'payments.create');
$router->post('/payments', [PaymentController::class, 'store'], 'payments.create');
$router->get('/payments/{id}', [PaymentController::class, 'show'], 'payments.view');
$router->post('/payments/{id}/void', [PaymentController::class, 'void'], 'payments.post');

// پورسانت
$router->get('/commissions', [CommissionController::class, 'index'], 'commissions.view');
$router->get('/commissions/rules', [CommissionController::class, 'rules'], 'commissions.manage');
$router->post('/commissions/rules', [CommissionController::class, 'storeRule'], 'commissions.manage');
$router->post('/commissions/rules/{id}', [CommissionController::class, 'updateRule'], 'commissions.manage');
$router->post('/commissions/rules/{id}/toggle', [CommissionController::class, 'toggleRule'], 'commissions.manage');
$router->get('/commissions/payout', [CommissionController::class, 'payoutCreate'], 'commissions.payout');
$router->post('/commissions/payout', [CommissionController::class, 'payoutStore'], 'commissions.payout');
$router->get('/commissions/{id}', [CommissionController::class, 'show'], 'commissions.view');

// حسابداری
$router->get('/accounting/journal', [AccountingController::class, 'journal'], 'accounting.view');
$router->get('/accounting/entries/{id}', [AccountingController::class, 'entry'], 'accounting.view');
$router->get('/accounting/trial-balance', [AccountingController::class, 'trialBalance'], 'accounting.view');
$router->get('/accounting/ledger/{accountId}', [AccountingController::class, 'ledger'], 'accounting.view');
$router->get('/accounting/manual', [AccountingController::class, 'createManual'], 'accounting.manage');
$router->post('/accounting/manual', [AccountingController::class, 'storeManual'], 'accounting.manage');

// چک
$router->get('/checks', [CheckController::class, 'index'], 'checks.view');
$router->get('/checks/create', [CheckController::class, 'create'], 'checks.manage');
$router->post('/checks', [CheckController::class, 'store'], 'checks.manage');
$router->get('/checks/{id}', [CheckController::class, 'show'], 'checks.view');
$router->post('/checks/{id}/transition', [CheckController::class, 'transition'], 'checks.manage');

// هزینه
$router->get('/expenses', [ExpenseController::class, 'index'], 'expenses.view');
$router->get('/expenses/create', [ExpenseController::class, 'create'], 'expenses.manage');
$router->post('/expenses', [ExpenseController::class, 'store'], 'expenses.manage');
$router->post('/expenses/{id}/post', [ExpenseController::class, 'post'], 'expenses.manage');

// گزارش
$router->get('/reports', [ReportController::class, 'index'], 'reports.view');
$router->get('/reports/{type}', [ReportController::class, 'show'], 'reports.view');
$router->get('/reports/{type}/export/{format}', [ReportController::class, 'export'], 'reports.view');

// اعلان
$router->get('/notifications', [NotificationController::class, 'index'], 'notifications.view');
$router->post('/notifications/read-all', [NotificationController::class, 'readAll'], 'notifications.view');
$router->post('/notifications/generate', [NotificationController::class, 'generate'], 'checks.manage');
$router->post('/notifications/{id}/read', [NotificationController::class, 'read'], 'notifications.view');

// مدیریت
$router->get('/users', [UserController::class, 'index'], 'users.manage');
$router->get('/users/create', [UserController::class, 'create'], 'users.manage');
$router->post('/users', [UserController::class, 'store'], 'users.manage');
$router->get('/users/{id}/edit', [UserController::class, 'edit'], 'users.manage');
$router->post('/users/{id}/update', [UserController::class, 'update'], 'users.manage');
$router->post('/users/{id}/toggle', [UserController::class, 'toggle'], 'users.manage');
$router->get('/roles', [UserController::class, 'roles'], 'roles.manage');
$router->post('/roles/{id}', [UserController::class, 'updateRole'], 'roles.manage');
$router->get('/audit', [AuditController::class, 'index'], 'audit.view');
$router->get('/settings', [SettingController::class, 'index'], 'settings.manage');
$router->post('/settings', [SettingController::class, 'update'], 'settings.manage');
$router->get('/backups', [BackupController::class, 'index'], 'backups.manage');
$router->post('/backups', [BackupController::class, 'create'], 'backups.manage');
$router->post('/backups/restore', [BackupController::class, 'restore'], 'backups.manage');
$router->get('/backups/{file}/download', [BackupController::class, 'download'], 'backups.manage');
$router->get('/attachments/{id}', [AttachmentController::class, 'download']);
