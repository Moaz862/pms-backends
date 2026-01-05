<?php

use App\Http\Controllers\Api\BankAccountController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\DashboardSummaryController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\CityController;
use App\Http\Controllers\Api\BankController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\FeeItemController;
use App\Http\Controllers\Api\PaymentCategoryController;
use App\Http\Controllers\Api\ContactTypeController;
use App\Http\Controllers\Api\MaintenanceVendorController;
use App\Http\Controllers\Api\PayablesController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

/*
|--------------------------------------------------------------------------
| Public File Serving Routes (must be before other routes)
|--------------------------------------------------------------------------
*/
// Route to serve receipt PDF files - must be public and placed early
// Using /receipts/ instead of /storage/contract-receipts/ to avoid Apache conflicts
Route::get('receipts/{filename}', [App\Http\Controllers\Api\ContractController::class, 'serveReceiptPdf'])
    ->name('contracts.serve-receipt-pdf')
    ->where('filename', '[A-Za-z0-9\-_\.]+');

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/
Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
Route::middleware('auth:sanctum')->group(function () {
    // Finance Audit Logs
    Route::get('finance/audit-logs', [App\Http\Controllers\Api\FinanceAuditLogController::class, 'index'])->name('finance.audit-logs.index');

    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/change-password', [AuthController::class, 'changePassword'])->name('auth.change-password');
    
    // Diagnostics (for debugging city filtering issues)
    Route::get('diagnostics/city-filtering', [App\Http\Controllers\Api\DiagnosticsController::class, 'diagnoseCityFiltering']);
});

/*
|--------------------------------------------------------------------------
| User Management Routes (Protected)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    // Users
    Route::get('users', [UserController::class, 'index'])->middleware('permission:users.view');
    Route::post('users', [UserController::class, 'store'])->middleware('permission:users.create');
    Route::get('users/{id}', [UserController::class, 'show'])->middleware('permission:users.view');
    Route::put('users/{id}', [UserController::class, 'update'])->middleware('permission:users.edit');
    Route::delete('users/{id}', [UserController::class, 'destroy'])->middleware('permission:users.delete');
    Route::patch('users/{id}/status', [UserController::class, 'updateStatus'])->middleware('permission:users.edit');
    Route::post('users/{id}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:users.edit');

    // Roles
    Route::get('roles', [RoleController::class, 'index'])->middleware('permission:users.view,roles.manage');
    Route::get('roles/{id}', [RoleController::class, 'show'])->middleware('permission:roles.manage');
    Route::put('roles/{id}/permissions', [RoleController::class, 'updatePermissions'])->middleware('permission:roles.manage');
    Route::get('roles/statistics', [RoleController::class, 'statistics'])->middleware('permission:users.view');

    // Permissions
    Route::get('permissions', [PermissionController::class, 'index'])->middleware('permission:roles.manage');
    Route::get('permissions/module/{module}', [PermissionController::class, 'byModule'])->middleware('permission:roles.manage');

    // Cities
    Route::get('cities', [CityController::class, 'index']);
    Route::get('cities/user-cities', [CityController::class, 'getUserCities']);
    Route::get('users/{id}/cities', [CityController::class, 'getUserCitiesById'])->middleware('permission:users.view');
    Route::post('cities', [CityController::class, 'store'])->middleware('permission:settings.manage');
    Route::put('cities/{id}', [CityController::class, 'update'])->middleware('permission:settings.manage');
    Route::delete('cities/{id}', [CityController::class, 'destroy'])->middleware('permission:settings.manage');
    Route::post('users/{id}/assign-cities', [CityController::class, 'assignCitiesToUser'])->middleware('permission:users.edit');

    // Banks
    Route::get('banks', [BankController::class, 'index']);
    Route::post('banks', [BankController::class, 'store'])->middleware('permission:settings.manage');
    Route::put('banks/{id}', [BankController::class, 'update'])->middleware('permission:settings.manage');
    Route::delete('banks/{id}', [BankController::class, 'destroy'])->middleware('permission:settings.manage');

    // Fee Items
    Route::get('fee-items', [FeeItemController::class, 'index']);
    Route::get('fee-items/{id}', [FeeItemController::class, 'show']);
    Route::post('fee-items', [FeeItemController::class, 'store'])->middleware('permission:settings.manage');
    Route::put('fee-items/{id}', [FeeItemController::class, 'update'])->middleware('permission:settings.manage');
    Route::delete('fee-items/{id}', [FeeItemController::class, 'destroy'])->middleware('permission:settings.manage');
    
    // Fee Item Branch Mappings (New)
    Route::get('fee-item-mappings', [App\Http\Controllers\Api\FeeItemMappingController::class, 'index']);
    Route::get('fee-item-mappings/matrix', [App\Http\Controllers\Api\FeeItemMappingController::class, 'matrix']);
    Route::post('fee-item-mappings', [App\Http\Controllers\Api\FeeItemMappingController::class, 'upsert'])->middleware('permission:settings.manage');
    Route::post('fee-item-mappings/bulk-update', [App\Http\Controllers\Api\FeeItemMappingController::class, 'bulkUpdate'])->middleware('permission:settings.manage');
    Route::delete('fee-item-mappings/{id}', [App\Http\Controllers\Api\FeeItemMappingController::class, 'destroy'])->middleware('permission:settings.manage');

    // Payment Categories
    Route::get('payment-categories', [PaymentCategoryController::class, 'index']);
    Route::get('payment-categories/{id}', [PaymentCategoryController::class, 'show']);
    Route::post('payment-categories', [PaymentCategoryController::class, 'store'])->middleware('permission:settings.manage');
    Route::put('payment-categories/{id}', [PaymentCategoryController::class, 'update'])->middleware('permission:settings.manage');
    Route::delete('payment-categories/{id}', [PaymentCategoryController::class, 'destroy'])->middleware('permission:settings.manage');

    // Contact Types
    Route::get('contact-types', [ContactTypeController::class, 'index']);
    Route::get('contact-types/vendor-types', [ContactTypeController::class, 'getVendorTypes']);
    Route::get('contact-types/{id}', [ContactTypeController::class, 'show']);
    Route::post('contact-types', [ContactTypeController::class, 'store'])->middleware('permission:settings.manage');
    Route::put('contact-types/{id}', [ContactTypeController::class, 'update'])->middleware('permission:settings.manage');
    Route::delete('contact-types/{id}', [ContactTypeController::class, 'destroy'])->middleware('permission:settings.manage');

    // Branches
    Route::get('branches', [BranchController::class, 'index']);
    Route::get('branches/user-branches', [BranchController::class, 'getUserBranches']);
    Route::get('branches/statistics', [BranchController::class, 'statistics']);
    Route::get('branches/{id}', [BranchController::class, 'show']);
    Route::post('branches', [BranchController::class, 'store'])->middleware('permission:settings.manage');
    Route::put('branches/{id}', [BranchController::class, 'update'])->middleware('permission:settings.manage');
    Route::delete('branches/{id}', [BranchController::class, 'destroy'])->middleware('permission:settings.manage');
    Route::get('users/{id}/branches', [BranchController::class, 'getUserBranchesById'])->middleware('permission:users.view');
    Route::post('users/{id}/assign-branches', [BranchController::class, 'assignBranchesToUser'])->middleware('permission:users.edit');

    // Account Roles & Mappings
    Route::prefix('accounting')->group(function () {
        Route::get('account-roles', [App\Http\Controllers\Api\AccountRoleController::class, 'index']);
        Route::get('account-roles/{id}', [App\Http\Controllers\Api\AccountRoleController::class, 'show']);
        Route::post('account-roles', [App\Http\Controllers\Api\AccountRoleController::class, 'store'])->middleware('permission:settings.manage');
        Route::put('account-roles/{id}', [App\Http\Controllers\Api\AccountRoleController::class, 'update'])->middleware('permission:settings.manage');
        Route::delete('account-roles/{id}', [App\Http\Controllers\Api\AccountRoleController::class, 'destroy'])->middleware('permission:settings.manage');
        Route::post('account-roles/seed-system-roles', [App\Http\Controllers\Api\AccountRoleController::class, 'seedSystemRoles'])->middleware('permission:settings.manage');
        
        // Account Role Mappings
        Route::post('account-role-mappings', [App\Http\Controllers\Api\AccountRoleController::class, 'mapToAccount'])->middleware('permission:settings.manage');
        Route::delete('account-role-mappings/{id}', [App\Http\Controllers\Api\AccountRoleController::class, 'unmapFromAccount'])->middleware('permission:settings.manage');
        Route::get('account-role-mappings/branch/{branchId}', [App\Http\Controllers\Api\AccountRoleController::class, 'getMappingsForBranch']);

        // Fee Item Account Mappings
        Route::get('fee-item-account-mappings', [App\Http\Controllers\Api\FeeItemAccountMappingController::class, 'index']);
        Route::get('fee-item-account-mappings/fee-items', [App\Http\Controllers\Api\FeeItemAccountMappingController::class, 'getFeeItems']);
        Route::post('fee-item-account-mappings', [App\Http\Controllers\Api\FeeItemAccountMappingController::class, 'store'])->middleware('permission:settings.manage');
        Route::put('fee-item-account-mappings/{id}', [App\Http\Controllers\Api\FeeItemAccountMappingController::class, 'update'])->middleware('permission:settings.manage');
        Route::delete('fee-item-account-mappings/{id}', [App\Http\Controllers\Api\FeeItemAccountMappingController::class, 'destroy'])->middleware('permission:settings.manage');
    });
});

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/*
|--------------------------------------------------------------------------
| Contact Management Routes (Protected)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    Route::apiResource('contacts', ContactController::class);
});

/*
|--------------------------------------------------------------------------
| Bank Account Management Routes
|--------------------------------------------------------------------------
*/
Route::apiResource('bank-accounts', BankAccountController::class);

// Additional route to get bank accounts for a specific contact
Route::get('contacts/{contact}/bank-accounts', [BankAccountController::class, 'getByContact'])
    ->name('contacts.bank-accounts');

/*
|--------------------------------------------------------------------------
| Property Management Routes (Protected)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    // Property bank account routes - MUST be before apiResource to avoid route conflict
    Route::get('properties/bank-accounts', [App\Http\Controllers\Api\PropertyController::class, 'getBankAccounts'])
        ->name('properties.bank-accounts');
    Route::post('properties/{property}/create-bank-account', [App\Http\Controllers\Api\PropertyController::class, 'createBankAccount'])
        ->name('properties.create-bank-account');
    Route::put('properties/{property}/assign-bank-account', [App\Http\Controllers\Api\PropertyController::class, 'assignBankAccount'])
        ->name('properties.assign-bank-account');
    
    Route::apiResource('properties', App\Http\Controllers\Api\PropertyController::class);
});

/*
|--------------------------------------------------------------------------
| Unit Management Routes (Protected)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    Route::apiResource('units', App\Http\Controllers\Api\UnitController::class);

    // Additional unit routes
    Route::get('units/summary', [App\Http\Controllers\Api\UnitController::class, 'summary'])
        ->name('units.summary');

    // Get units for a specific property
    Route::get('properties/{property}/units', [App\Http\Controllers\Api\UnitController::class, 'index'])
        ->name('properties.units.index');
});

/*
|--------------------------------------------------------------------------
| Contract Management Routes (Protected)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    // Contract Terms
    Route::get('contract-terms', [App\Http\Controllers\Api\ContractTermsController::class, 'index'])
        ->name('contract-terms.index');
    
    Route::apiResource('contracts', App\Http\Controllers\Api\ContractController::class);
    Route::post('contracts/multi', [App\Http\Controllers\Api\ContractController::class, 'storeMulti'])
        ->name('contracts.store-multi');
    Route::post('contracts/multi/{contract}/renew', [App\Http\Controllers\Api\ContractController::class, 'renewMulti'])
        ->name('contracts.renew-multi');
    Route::get('contract-units', [App\Http\Controllers\Api\ContractUnitController::class, 'index'])
        ->name('contract-units.index');
    Route::apiResource('bookings', App\Http\Controllers\Api\BookingController::class);
    Route::post('bookings/{id}/convert-to-contract', [App\Http\Controllers\Api\BookingController::class, 'convertToContract']);
    Route::get('bookings/count', [App\Http\Controllers\Api\BookingController::class, 'count']);

    // Additional contract routes
    Route::get('contracts/statistics', [App\Http\Controllers\Api\ContractController::class, 'statistics'])
        ->name('contracts.statistics');

    Route::patch('contracts/{contract}/status', [App\Http\Controllers\Api\ContractController::class, 'changeStatus'])
        ->name('contracts.change-status');
    
    // Renewals (contracts expiring soon)
    Route::get('rentals/renewals', [App\Http\Controllers\Api\RenewalController::class, 'index'])
        ->name('rentals.renewals.index');
    Route::post('rentals/renewals', [App\Http\Controllers\Api\RenewalController::class, 'store'])
        ->name('rentals.renewals.store');
    Route::put('rentals/renewals/{id}', [App\Http\Controllers\Api\RenewalController::class, 'update'])
        ->name('rentals.renewals.update');
    
    // Contract-related routes (cheques, payments, receipts, etc.)
    Route::get('contracts/{contract}/cheques', [App\Http\Controllers\Api\ChequeController::class, 'getByContract'])
        ->name('contracts.cheques');
    
    Route::get('contracts/{contract}/payments', [App\Http\Controllers\Api\PaymentController::class, 'getByContract'])
        ->name('contracts.payments');
    
    Route::get('contracts/{id}/view', [App\Http\Controllers\Api\ContractViewController::class, 'show'])
        ->name('contracts.view');
    
    Route::get('contracts/{id}/payment-plan', [App\Http\Controllers\Api\ContractController::class, 'getPaymentPlan'])
        ->name('contracts.payment-plan');
    
    Route::get('contracts/{id}/history', [App\Http\Controllers\Api\ContractViewController::class, 'getHistory'])
        ->name('contracts.history');
    
    Route::get('contracts/{id}/audit-log', [App\Http\Controllers\Api\ContractViewController::class, 'getAuditLog'])
        ->name('contracts.audit-log');
    
    Route::post('contracts/{id}/audit-log', [App\Http\Controllers\Api\ContractController::class, 'createAuditLog'])
        ->name('contracts.create-audit-log');
    
    Route::post('contracts/{id}/comments', [App\Http\Controllers\Api\ContractViewController::class, 'addComment'])
        ->name('contracts.add-comment');
    
    Route::post('contracts/{id}/upload-receipt-voucher', [App\Http\Controllers\Api\ContractController::class, 'uploadReceiptVoucher'])
        ->name('contracts.upload-receipt-voucher');
    
    Route::post('contracts/{id}/terminate', [App\Http\Controllers\Api\ContractController::class, 'terminate'])
        ->name('contracts.terminate');
    
    Route::post('contracts/{id}/receipts', [App\Http\Controllers\Api\ContractController::class, 'saveReceipt'])
        ->name('contracts.save-receipt');
    
    Route::get('contracts/{id}/receipts', [App\Http\Controllers\Api\ContractController::class, 'getReceipts'])
        ->name('contracts.get-receipts');
    
    /*
    |--------------------------------------------------------------------------
    | Cheque Management Routes (inside auth middleware)
    |--------------------------------------------------------------------------
    */
    Route::apiResource('cheques', App\Http\Controllers\Api\ChequeController::class);

    // Additional cheque routes
    Route::get('cheques/statistics', [App\Http\Controllers\Api\ChequeController::class, 'statistics'])
        ->name('cheques.statistics');

    // Get cheques by status (for filtered views)
    Route::get('cheques/status/{status}', [App\Http\Controllers\Api\ChequeController::class, 'getByStatus'])
        ->name('cheques.by-status');

    // Get cheque with full audit trail
    Route::get('cheques/{cheque}/audit-trail', [App\Http\Controllers\Api\ChequeController::class, 'getWithAuditTrail'])
        ->name('cheques.audit-trail');

    // Cheque status management routes
    Route::patch('cheques/{cheque}/submit', [App\Http\Controllers\Api\ChequeController::class, 'submit'])
        ->name('cheques.submit');

    // New status transition routes with form data
    Route::patch('cheques/{cheque}/submit-to-bank', [App\Http\Controllers\Api\ChequeController::class, 'submitToBank'])
        ->name('cheques.submit-to-bank');

    Route::patch('cheques/{cheque}/put-on-hold', [App\Http\Controllers\Api\ChequeController::class, 'putOnHold'])
        ->name('cheques.put-on-hold');

    Route::patch('cheques/{cheque}/clear', [App\Http\Controllers\Api\ChequeController::class, 'clear'])
        ->name('cheques.clear');

    Route::patch('cheques/{cheque}/bounce', [App\Http\Controllers\Api\ChequeController::class, 'bounce'])
        ->name('cheques.bounce');

    Route::patch('cheques/{cheque}/hold', [App\Http\Controllers\Api\ChequeController::class, 'hold'])
        ->name('cheques.hold');

    Route::patch('cheques/{cheque}/unhold', [App\Http\Controllers\Api\ChequeController::class, 'unhold'])
        ->name('cheques.unhold');

    Route::patch('cheques/{cheque}/cancel', [App\Http\Controllers\Api\ChequeController::class, 'cancel'])
        ->name('cheques.cancel');

    // Partial payment route
    Route::post('cheques/{cheque}/partial-payment', [App\Http\Controllers\Api\ChequeController::class, 'addPartialPayment'])
        ->name('cheques.partial-payment');

    // Reconciliation route
    Route::post('cheques/reconcile', [App\Http\Controllers\Api\ChequeController::class, 'reconcile'])
        ->name('cheques.reconcile');

    // Cheque reports routes
    Route::get('cheques/reports/dashboard', [App\Http\Controllers\Api\ChequeController::class, 'getDashboardReport'])
        ->name('cheques.reports.dashboard');
    Route::get('cheques/reports/bounced-recovery', [App\Http\Controllers\Api\ChequeController::class, 'getBouncedRecoveryReport'])
        ->name('cheques.reports.bounced-recovery');
    Route::get('cheques/reports/partial-payment', [App\Http\Controllers\Api\ChequeController::class, 'getPartialPaymentReport'])
        ->name('cheques.reports.partial-payment');
    Route::get('cheques/reports/status-distribution', [App\Http\Controllers\Api\ChequeController::class, 'getStatusDistributionReport'])
        ->name('cheques.reports.status-distribution');
    Route::get('cheques/reports/aging-analysis', [App\Http\Controllers\Api\ChequeController::class, 'getAgingAnalysisReport'])
        ->name('cheques.reports.aging-analysis');
    Route::get('cheques/reports/tenant-behavior', [App\Http\Controllers\Api\ChequeController::class, 'getTenantBehaviorReport'])
        ->name('cheques.reports.tenant-behavior');
    Route::get('cheques/reports/replacement-status', [App\Http\Controllers\Api\ChequeController::class, 'getReplacementStatusReport'])
        ->name('cheques.reports.replacement-status');
    Route::get('cheques/reports/collection-efficiency', [App\Http\Controllers\Api\ChequeController::class, 'getCollectionEfficiencyReport'])
        ->name('cheques.reports.collection-efficiency');
    Route::get('cheques/reports/on-hold', [App\Http\Controllers\Api\ChequeController::class, 'getOnHoldReport'])
        ->name('cheques.reports.on-hold');
    Route::get('cheques/reports/edit-history', [App\Http\Controllers\Api\ChequeController::class, 'editHistoryReport'])
        ->name('cheques.reports.edit-history');

    // PDF generation routes
    Route::get('cheques/reports/{reportType}/pdf', [App\Http\Controllers\Api\ChequeController::class, 'generateReportPDF'])
        ->name('cheques.reports.pdf');

    /*
    |--------------------------------------------------------------------------
    | Issued Cheque Management Routes (inside auth middleware)
    |--------------------------------------------------------------------------
    */
    // Get issued cheque with full audit trail (must be before apiResource to avoid route conflicts)
    Route::get('issued-cheques/{id}/audit-trail', [App\Http\Controllers\Api\IssuedChequeController::class, 'getWithAuditTrail'])
        ->name('issued-cheques.audit-trail');

    // Issued cheque status management route (must be before apiResource to avoid route conflicts)
    Route::patch('issued-cheques/{id}/status', [App\Http\Controllers\Api\IssuedChequeController::class, 'updateStatus'])
        ->name('issued-cheques.update-status');

    Route::apiResource('issued-cheques', App\Http\Controllers\Api\IssuedChequeController::class);

    // Dashboard routes (inside auth middleware)
    Route::get('dashboard/finance-summary', [DashboardSummaryController::class, 'financeSummary'])
        ->name('dashboard.finance.summary');

    Route::get('dashboard/contract-summary', [DashboardSummaryController::class, 'contractSummary'])
        ->name('dashboard.contract.summary');

    Route::get('dashboard/property-summary', [DashboardSummaryController::class, 'propertySummary'])
        ->name('dashboard.property.summary');

    Route::get('dashboard/cheque-summary', [DashboardSummaryController::class, 'chequeSummary'])
        ->name('dashboard.cheque.summary');

    Route::get('dashboard/maintenance-summary', [DashboardSummaryController::class, 'maintenanceSummary'])
        ->name('dashboard.maintenance.summary');

    Route::get('dashboard/legal-summary', [DashboardSummaryController::class, 'legalSummary'])
        ->name('dashboard.legal.summary');
}); // End of auth:sanctum middleware group

/*
|--------------------------------------------------------------------------
| Payment Management Routes
|--------------------------------------------------------------------------
*/
Route::apiResource('payments', App\Http\Controllers\Api\PaymentController::class);

// Contract-related routes moved to protected contracts group above

/*
|--------------------------------------------------------------------------
| Cheque File Management Routes
|--------------------------------------------------------------------------
*/
Route::apiResource('cheque-files', App\Http\Controllers\Api\ChequeFileController::class);

/*
|--------------------------------------------------------------------------
| Maintenance Management Routes
|--------------------------------------------------------------------------
*/

// Maintenance Requests - Define specific routes BEFORE resource routes
Route::get('maintenance-requests/statistics', [App\Http\Controllers\Api\MaintenanceRequestController::class, 'statistics'])
    ->name('maintenance-requests.statistics');

Route::get('maintenance-requests/analytics', [App\Http\Controllers\Api\MaintenanceRequestController::class, 'analytics'])
    ->name('maintenance-requests.analytics');

Route::post('maintenance-requests/{id}/assign-vendor', [App\Http\Controllers\Api\MaintenanceRequestController::class, 'assignVendor'])
    ->name('maintenance-requests.assign-vendor');

Route::post('maintenance-requests/{id}/comments', [App\Http\Controllers\Api\MaintenanceRequestController::class, 'addComment'])
    ->name('maintenance-requests.add-comment');

Route::get('maintenance-requests/{id}/comments', [App\Http\Controllers\Api\MaintenanceRequestController::class, 'getComments'])
    ->name('maintenance-requests.get-comments');

Route::post('maintenance-requests/{id}/upload-images', [App\Http\Controllers\Api\MaintenanceRequestController::class, 'uploadImages'])
    ->name('maintenance-requests.upload-images');

Route::delete('maintenance-requests/{id}/images', [App\Http\Controllers\Api\MaintenanceRequestController::class, 'deleteImage'])
    ->name('maintenance-requests.delete-image');

Route::get('maintenance-requests/{id}/images/{filename}', [App\Http\Controllers\Api\MaintenanceRequestController::class, 'serveImage'])
    ->name('maintenance-requests.serve-image')
    ->where('filename', '[A-Za-z0-9\-_\.]+');

Route::apiResource('maintenance-requests', App\Http\Controllers\Api\MaintenanceRequestController::class);

// Maintenance Vendors - Define specific routes BEFORE resource routes
Route::get('maintenance-vendors/statistics', [App\Http\Controllers\Api\MaintenanceVendorController::class, 'statistics'])
    ->name('maintenance-vendors.statistics');

Route::get('maintenance-vendors/by-service/{service}', [App\Http\Controllers\Api\MaintenanceVendorController::class, 'byService'])
    ->name('maintenance-vendors.by-service');

Route::apiResource('maintenance-vendors', App\Http\Controllers\Api\MaintenanceVendorController::class);

/*
|--------------------------------------------------------------------------
| Purchase Request Management Routes
|--------------------------------------------------------------------------
*/
Route::get('purchase-requests/statistics', [App\Http\Controllers\Api\PurchaseRequestController::class, 'statistics'])
    ->name('purchase-requests.statistics');

// Document download route must be defined BEFORE the resource route
Route::get('purchase-requests/{id}/documents/{filename}', [App\Http\Controllers\Api\PurchaseRequestController::class, 'downloadDocument'])
    ->name('purchase-requests.download-document')
    ->where('filename', '.*');

Route::get('purchase-requests/{id}/audit-trail', [App\Http\Controllers\Api\PurchaseRequestController::class, 'getAuditTrail'])
    ->name('purchase-requests.audit-trail');

Route::apiResource('purchase-requests', App\Http\Controllers\Api\PurchaseRequestController::class);

// Preventive Maintenance Schedules
Route::get('preventive-maintenance-schedules/statistics', [App\Http\Controllers\Api\PreventiveMaintenanceScheduleController::class, 'statistics'])
    ->name('preventive-maintenance-schedules.statistics');

Route::get('preventive-maintenance-schedules/{id}/audit-trail', [App\Http\Controllers\Api\PreventiveMaintenanceScheduleController::class, 'getAuditTrail'])
    ->name('preventive-maintenance-schedules.audit-trail');

Route::post('preventive-maintenance-schedules/{id}/start-task', [App\Http\Controllers\Api\PreventiveMaintenanceScheduleController::class, 'startTask'])
    ->name('preventive-maintenance-schedules.start-task');

Route::post('preventive-maintenance-schedules/{id}/pause-task', [App\Http\Controllers\Api\PreventiveMaintenanceScheduleController::class, 'pauseTask'])
    ->name('preventive-maintenance-schedules.pause-task');

Route::post('preventive-maintenance-schedules/{id}/complete-task', [App\Http\Controllers\Api\PreventiveMaintenanceScheduleController::class, 'completeTask'])
    ->name('preventive-maintenance-schedules.complete-task');

Route::apiResource('preventive-maintenance-schedules', App\Http\Controllers\Api\PreventiveMaintenanceScheduleController::class);

/*
|--------------------------------------------------------------------------
| Legal Case Management Routes
|--------------------------------------------------------------------------
*/
// Legal Cases - Define specific routes BEFORE resource routes (Protected with auth)
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('legal-cases/statistics', [App\Http\Controllers\Api\LegalCaseController::class, 'statistics'])
        ->name('legal-cases.statistics');

    Route::post('legal-cases/{id}/comments', [App\Http\Controllers\Api\LegalCaseController::class, 'addComment'])
        ->name('legal-cases.add-comment');

    Route::post('legal-cases/{id}/expenses', [App\Http\Controllers\Api\LegalCaseController::class, 'addExpense'])
        ->name('legal-cases.add-expense');

    Route::post('legal-cases/{id}/documents', [App\Http\Controllers\Api\LegalCaseController::class, 'uploadDocument'])
        ->name('legal-cases.upload-document');

    Route::patch('legal-cases/{id}/status', [App\Http\Controllers\Api\LegalCaseController::class, 'updateStatus'])
        ->name('legal-cases.update-status');

    Route::apiResource('legal-cases', App\Http\Controllers\Api\LegalCaseController::class);
    
    /*
    |--------------------------------------------------------------------------
    | Accounting System Routes (Protected)
    |--------------------------------------------------------------------------
    */
    // Chart of Accounts
    Route::get('accounting/chart-of-accounts', [App\Http\Controllers\Api\AccountingController::class, 'getChartOfAccounts']);
    Route::post('accounting/chart-of-accounts', [App\Http\Controllers\Api\AccountingController::class, 'createAccount']);
    Route::put('accounting/chart-of-accounts/{id}', [App\Http\Controllers\Api\AccountingController::class, 'updateAccount']);
    Route::delete('accounting/chart-of-accounts/{id}', [App\Http\Controllers\Api\AccountingController::class, 'deleteAccount']);

    // Journal Entries
    Route::get('accounting/journal-entries', [App\Http\Controllers\Api\AccountingController::class, 'getJournalEntries']);
    Route::post('accounting/journal-entries', [App\Http\Controllers\Api\AccountingController::class, 'createJournalEntry']);
    Route::get('accounting/journal-entries/{id}', [App\Http\Controllers\Api\AccountingController::class, 'getJournalEntry']);
    Route::put('accounting/journal-entries/{id}', [App\Http\Controllers\Api\AccountingController::class, 'updateJournalEntry']);
    Route::post('accounting/journal-entries/{id}/post', [App\Http\Controllers\Api\AccountingController::class, 'postJournalEntry']);

    // Receipt Vouchers
    Route::get('accounting/receipt-vouchers', [App\Http\Controllers\Api\AccountingController::class, 'getReceiptVouchers']);
    Route::post('accounting/receipt-vouchers', [App\Http\Controllers\Api\AccountingController::class, 'createReceiptVoucher']);
    Route::post('accounting/receipt-vouchers/{id}/approve', [App\Http\Controllers\Api\AccountingController::class, 'approveReceipt']);
    Route::delete('accounting/receipt-vouchers/{id}', [App\Http\Controllers\Api\AccountingController::class, 'deleteReceiptVoucher']);
    Route::post('accounting/receipt-vouchers/{id}/reverse', [App\Http\Controllers\Api\AccountingController::class, 'reverseReceiptVoucher']);
    
    // Receipt Helper Routes
    Route::get('contacts/{id}/contracts', [App\Http\Controllers\Api\AccountingController::class, 'getContactContracts']);
    Route::get('contacts/{id}/properties', [App\Http\Controllers\Api\AccountingController::class, 'getContactProperties']);
    Route::get('contracts/{id}/fee-items', [App\Http\Controllers\Api\AccountingController::class, 'getContractFeeItems']);
    Route::post('receipts/{id}/link-contract', [App\Http\Controllers\Api\AccountingController::class, 'linkReceiptToContract']);

    // Payment Vouchers
    Route::get('accounting/payment-vouchers', [App\Http\Controllers\Api\PayablesController::class, 'getPaymentVouchers']);
    Route::post('accounting/payment-vouchers', [App\Http\Controllers\Api\PayablesController::class, 'createPaymentVoucher']);
    
    // Final Settlements
    Route::get('final-settlements', [App\Http\Controllers\Api\FinalSettlementController::class, 'index']);
    Route::post('final-settlements', [App\Http\Controllers\Api\FinalSettlementController::class, 'store']);
    Route::get('final-settlements/{id}', [App\Http\Controllers\Api\FinalSettlementController::class, 'show']);
    Route::put('final-settlements/{id}', [App\Http\Controllers\Api\FinalSettlementController::class, 'update']);
    Route::delete('final-settlements/{id}', [App\Http\Controllers\Api\FinalSettlementController::class, 'destroy']);
    Route::post('final-settlements/calculate', [App\Http\Controllers\Api\FinalSettlementController::class, 'calculate']);
    Route::get('final-settlements/{id}/accounting-preview', [App\Http\Controllers\Api\FinalSettlementController::class, 'accountingPreview']);
    Route::post('final-settlements/{id}/approve', [App\Http\Controllers\Api\FinalSettlementController::class, 'approve']);
    Route::get('final-settlements/{id}/download', [App\Http\Controllers\Api\FinalSettlementController::class, 'download']);
    Route::get('final-settlements/{id}/download-html', [App\Http\Controllers\Api\FinalSettlementController::class, 'downloadHtml']);
    Route::get('contracts/{contractId}/settlement-details', [App\Http\Controllers\Api\FinalSettlementController::class, 'getContractDetails']);
    
    // Owner Settlements (Landlord Accounting - Trust Accounting Model)
    // New endpoints (using OwnerSettlement model)
    Route::get('owner-settlements/contracts', [App\Http\Controllers\Api\OwnerSettlementController::class, 'getContractsForSettlement']);
    Route::get('owner-settlements/list', [App\Http\Controllers\Api\OwnerSettlementController::class, 'index']);
    Route::get('owner-settlements/{id}', [App\Http\Controllers\Api\OwnerSettlementController::class, 'show'])->where('id', '[0-9]+');
    Route::post('owner-settlements/new', [App\Http\Controllers\Api\OwnerSettlementController::class, 'store']);
    Route::post('owner-settlements/{id}/approve', [App\Http\Controllers\Api\OwnerSettlementController::class, 'approve']);
    Route::post('owner-settlements/{id}/pay', [App\Http\Controllers\Api\OwnerSettlementController::class, 'pay']);
    Route::get('owner-settlements/{id}/pdf', [App\Http\Controllers\Api\OwnerSettlementController::class, 'downloadPdf']);
    
    // Legacy endpoints (backward compatibility - using Payable model)
    Route::get('owner-settlements/payables', [App\Http\Controllers\Api\OwnerSettlementController::class, 'getOwnerPayables']);
    Route::get('owner-settlements', [App\Http\Controllers\Api\OwnerSettlementController::class, 'getSettlements']);
    Route::post('owner-settlements', [App\Http\Controllers\Api\OwnerSettlementController::class, 'createSettlement']);
});

// PDC Payables
Route::get('accounting/pdc-payables', [App\Http\Controllers\Api\PayablesController::class, 'getPDCPayables']);
Route::post('accounting/pdc-payables', [App\Http\Controllers\Api\PayablesController::class, 'createPDCPayable']);
Route::patch('accounting/pdc-payables/{id}/clear', [App\Http\Controllers\Api\PayablesController::class, 'clearPDCPayable']);

// General Ledger & Reports
Route::get('accounting/general-ledger', [App\Http\Controllers\Api\AccountingController::class, 'getGeneralLedger']);
Route::get('accounting/trial-balance', [App\Http\Controllers\Api\AccountingController::class, 'getTrialBalance']);

// Payment Categories
Route::get('accounting/payment-categories', [App\Http\Controllers\Api\PayablesController::class, 'getPaymentCategories']);

/*
||--------------------------------------------------------------------------
|| Maintenance Vendors Routes (Protected)
||--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('maintenance/vendors/statistics', [MaintenanceVendorController::class, 'statistics'])
        ->name('maintenance.vendors.statistics');
    Route::get('maintenance/vendors/category/{category}', [MaintenanceVendorController::class, 'byCategory'])
        ->name('maintenance.vendors.by-category');
    
    // CRUD routes for maintenance vendors
    Route::get('maintenance/vendors', [MaintenanceVendorController::class, 'index'])->name('maintenance.vendors.index');
    Route::post('maintenance/vendors', [MaintenanceVendorController::class, 'store'])->name('maintenance.vendors.store');
    Route::get('maintenance/vendors/{id}', [MaintenanceVendorController::class, 'show'])->name('maintenance.vendors.show');
    Route::put('maintenance/vendors/{id}', [MaintenanceVendorController::class, 'update'])->name('maintenance.vendors.update');
    Route::delete('maintenance/vendors/{id}', [MaintenanceVendorController::class, 'destroy'])->name('maintenance.vendors.destroy');
    
    // Payables routes
    Route::get('payables', [PayablesController::class, 'index'])->name('payables.index');
    Route::post('payables', [PayablesController::class, 'store'])->name('payables.store');
    
    // Payables helper routes (must come before {id} routes)
    Route::get('payables/contractors', [PayablesController::class, 'getContractors'])->name('payables.contractors');
    Route::get('payables/properties', [PayablesController::class, 'getProperties'])->name('payables.properties');
    Route::get('payables/contractor-bank-accounts', [PayablesController::class, 'getContractorBankAccounts'])->name('payables.contractor-bank-accounts');
    Route::patch('payables/{id}/status', [PayablesController::class, 'updateStatus'])->name('payables.update-status');
    
    // Payables Reports & Export (must come before {id} routes)
    Route::get('payables/reports', [PayablesController::class, 'reports'])->name('payables.reports');
    Route::get('payables/reports/export/excel', [PayablesController::class, 'exportExcel'])->name('payables.export.excel');
    Route::get('payables/reports/export/pdf', [PayablesController::class, 'exportPDF'])->name('payables.export.pdf');
    
    // Multi-unit payables (create with items)
    Route::post('payables/multi-unit', [PayablesController::class, 'storeWithItems'])->name('payables.store-with-items');
    
    // Payables {id} routes (must come after specific routes)
    Route::get('payables/{id}', [PayablesController::class, 'show'])->name('payables.show');
    Route::put('payables/{id}', [PayablesController::class, 'update'])->name('payables.update');
    Route::delete('payables/{id}', [PayablesController::class, 'destroy'])->name('payables.destroy');
    Route::get('payables/{id}/receipt', [PayablesController::class, 'generateReceipt'])->name('payables.receipt');
    
    // Approval workflow routes
    Route::post('payables/{payable}/submit-for-approval', [PayablesController::class, 'submitForApproval'])->name('payables.submit-for-approval');
    Route::post('payables/{id}/approve', [PayablesController::class, 'approve'])->name('payables.approve');
    Route::post('payables/{payable}/reject', [PayablesController::class, 'reject'])->name('payables.reject');
    
    // Fix missing journal entries
    Route::post('payables/fix-missing-journal-entries', [PayablesController::class, 'fixMissingJournalEntries'])->name('payables.fix-missing-journal-entries');
    
    // Fix payment_for field for issued cheque payables
    Route::post('payables/fix-issued-cheque-payment-for', [PayablesController::class, 'fixIssuedChequePaymentFor'])->name('payables.fix-issued-cheque-payment-for');
    
    // Line items (multi-unit) routes
    Route::post('payables/{payable}/items', [PayablesController::class, 'addItem'])->name('payables.add-item');
    Route::put('payables/{payable}/items/{item}', [PayablesController::class, 'updateItem'])->name('payables.update-item');
    Route::delete('payables/{payable}/items/{item}', [PayablesController::class, 'deleteItem'])->name('payables.delete-item');
    
    // Petty Cash Funds
    Route::get('petty-cash-funds', [App\Http\Controllers\Api\PettyCashFundsController::class, 'index'])->name('petty-cash-funds.index');
    Route::post('petty-cash-funds', [App\Http\Controllers\Api\PettyCashFundsController::class, 'store'])->name('petty-cash-funds.store');
    Route::get('petty-cash-funds/{id}', [App\Http\Controllers\Api\PettyCashFundsController::class, 'show'])->name('petty-cash-funds.show');
    Route::put('petty-cash-funds/{id}', [App\Http\Controllers\Api\PettyCashFundsController::class, 'update'])->name('petty-cash-funds.update');
    Route::delete('petty-cash-funds/{id}', [App\Http\Controllers\Api\PettyCashFundsController::class, 'destroy'])->name('petty-cash-funds.destroy');
});

/*
|--------------------------------------------------------------------------
| Reports Routes (Protected)
|--------------------------------------------------------------------------
*/
// Public Finance Reports (no auth) - for development
Route::prefix('finance/reports')->group(function () {
    Route::get('monthly-income', [App\Http\Controllers\Api\FinanceReportController::class, 'monthlyIncomeStatement']);
    Route::get('monthly-payables', [App\Http\Controllers\Api\FinanceReportController::class, 'monthlyPayableStatement']);
    Route::get('rent-collection', [App\Http\Controllers\Api\FinanceReportController::class, 'rentCollectionReport']);
    Route::get('uncollected-fees', [App\Http\Controllers\Api\FinanceReportController::class, 'uncollectedFeesReport']);
    Route::get('late-fees', [App\Http\Controllers\Api\FinanceReportController::class, 'lateFeeSummary']);
    Route::get('profit-loss', [App\Http\Controllers\Api\FinanceReportController::class, 'profitAndLoss']);
    Route::get('cash-flow', [App\Http\Controllers\Api\FinanceReportController::class, 'cashFlowSummary']);
    Route::get('profit-loss-by-property', [App\Http\Controllers\Api\FinanceReportController::class, 'profitAndLossByProperty']);
    // New Financial Reports
    Route::get('balance-sheet', [App\Http\Controllers\Api\FinanceReportController::class, 'balanceSheet']);
    Route::get('trial-balance', [App\Http\Controllers\Api\FinanceReportController::class, 'trialBalance']);
    Route::get('general-ledger', [App\Http\Controllers\Api\FinanceReportController::class, 'generalLedger']);
    Route::get('vat-report', [App\Http\Controllers\Api\FinanceReportController::class, 'vatReport']);
    Route::get('ar-aging', [App\Http\Controllers\Api\FinanceReportController::class, 'accountsReceivableAging']);
    Route::get('ap-aging', [App\Http\Controllers\Api\FinanceReportController::class, 'accountsPayableAging']);
    Route::get('bank-reconciliation', [App\Http\Controllers\Api\FinanceReportController::class, 'bankReconciliation']);
    Route::get('tax-ledger', [App\Http\Controllers\Api\FinanceReportController::class, 'taxLedger']);
    Route::get('tax-ledger/export/csv', [App\Http\Controllers\Api\FinanceReportController::class, 'exportTaxLedgerCsv']);
    Route::get('tax-ledger/export/pdf', [App\Http\Controllers\Api\FinanceReportController::class, 'exportTaxLedgerPdf']);
    Route::get('tenant-ledger', [App\Http\Controllers\Api\FinanceReportController::class, 'tenantLedger']);
    Route::get('building-expenses', [App\Http\Controllers\Api\FinanceReportController::class, 'buildingExpenses']);
    Route::get('revenue-earned-unearned', [App\Http\Controllers\Api\FinanceReportController::class, 'revenueEarnedUnearned']);
    Route::get('contracts-revenue', [App\Http\Controllers\Api\FinanceReportController::class, 'contractsRevenue']);
    Route::get('owner-statement', [App\Http\Controllers\Api\FinanceReportController::class, 'ownerStatement']);
    // Vendor Invoice Reports
    Route::get('vendor-invoice-aging', [App\Http\Controllers\Api\FinanceReportController::class, 'vendorInvoiceAging']);
    Route::get('invoice-payment-status', [App\Http\Controllers\Api\FinanceReportController::class, 'invoicePaymentStatus']);
    Route::get('vendor-statement/{vendorId}', [App\Http\Controllers\Api\FinanceReportController::class, 'vendorStatement']);
    // PDF Export
    Route::get('export-pdf/{reportType}', [App\Http\Controllers\Api\FinanceReportController::class, 'exportPdf']);
});

// Vendor Invoice Routes
Route::prefix('vendor-invoices')->middleware(['auth:sanctum'])->group(function () {
    Route::get('/', [App\Http\Controllers\Api\VendorInvoiceController::class, 'index']);
    Route::post('/', [App\Http\Controllers\Api\VendorInvoiceController::class, 'store']);
    
    // Settlement routes (for employee advances) - MUST be before {id} routes
    Route::get('pending-settlements', [App\Http\Controllers\Api\VendorInvoiceController::class, 'getPendingSettlements']);
    Route::get('vendor/{vendorId}/unpaid', [App\Http\Controllers\Api\VendorInvoiceController::class, 'getUnpaidForVendor']);
    
    Route::get('{id}', [App\Http\Controllers\Api\VendorInvoiceController::class, 'show']);
    Route::put('{id}', [App\Http\Controllers\Api\VendorInvoiceController::class, 'update']);
    Route::delete('{id}', [App\Http\Controllers\Api\VendorInvoiceController::class, 'destroy']);
    Route::post('{id}/submit', [App\Http\Controllers\Api\VendorInvoiceController::class, 'submitForApproval']);
    Route::post('{id}/approve', [App\Http\Controllers\Api\VendorInvoiceController::class, 'approve']);
    Route::post('{id}/reject', [App\Http\Controllers\Api\VendorInvoiceController::class, 'reject']);
    Route::post('{id}/settle', [App\Http\Controllers\Api\VendorInvoiceController::class, 'settleAdvance']);
    Route::get('{id}/settlement-summary', [App\Http\Controllers\Api\VendorInvoiceController::class, 'getSettlementSummary']);
    
    // Expense lines (receipts) for advances
    Route::get('{payableId}/expense-lines', [App\Http\Controllers\Api\PayableExpenseLineController::class, 'index']);
    Route::post('{payableId}/expense-lines', [App\Http\Controllers\Api\PayableExpenseLineController::class, 'store']);
    Route::put('{payableId}/expense-lines/{lineId}', [App\Http\Controllers\Api\PayableExpenseLineController::class, 'update']);
    Route::delete('{payableId}/expense-lines/{lineId}', [App\Http\Controllers\Api\PayableExpenseLineController::class, 'destroy']);
    Route::post('{payableId}/expense-lines/{lineId}/approve', [App\Http\Controllers\Api\PayableExpenseLineController::class, 'approve']);
    Route::post('{payableId}/expense-lines/{lineId}/reject', [App\Http\Controllers\Api\PayableExpenseLineController::class, 'reject']);
});

// Credit Notes Routes
Route::prefix('credit-notes')->middleware(['auth:sanctum'])->group(function () {
    Route::get('/', [App\Http\Controllers\Api\FinancialNoteController::class, 'getCreditNotes']);
    Route::post('/', [App\Http\Controllers\Api\FinancialNoteController::class, 'createCreditNote']);
    Route::get('summary', [App\Http\Controllers\Api\FinancialNoteController::class, 'getCreditNotesSummary']);
    Route::get('{id}', [App\Http\Controllers\Api\FinancialNoteController::class, 'getCreditNote']);
    Route::post('{id}/approve', [App\Http\Controllers\Api\FinancialNoteController::class, 'approveNote']);
    Route::post('{id}/reject', [App\Http\Controllers\Api\FinancialNoteController::class, 'rejectNote']);
    Route::delete('{id}', [App\Http\Controllers\Api\FinancialNoteController::class, 'deleteNote']);
    Route::get('{id}/pdf', [App\Http\Controllers\Api\FinancialNoteController::class, 'generatePDF']);
});

// Debit Notes Routes
Route::prefix('debit-notes')->middleware(['auth:sanctum'])->group(function () {
    Route::get('/', [App\Http\Controllers\Api\FinancialNoteController::class, 'getDebitNotes']);
    Route::post('/', [App\Http\Controllers\Api\FinancialNoteController::class, 'createDebitNote']);
    Route::get('summary', [App\Http\Controllers\Api\FinancialNoteController::class, 'getDebitNotesSummary']);
    Route::get('{id}', [App\Http\Controllers\Api\FinancialNoteController::class, 'getDebitNote']);
    Route::post('{id}/approve', [App\Http\Controllers\Api\FinancialNoteController::class, 'approveNote']);
    Route::post('{id}/reject', [App\Http\Controllers\Api\FinancialNoteController::class, 'rejectNote']);
    Route::delete('{id}', [App\Http\Controllers\Api\FinancialNoteController::class, 'deleteNote']);
    Route::get('{id}/pdf', [App\Http\Controllers\Api\FinancialNoteController::class, 'generatePDF']);
});

// Reports Routes
Route::prefix('reports')->middleware(['auth:sanctum'])->group(function () {
    Route::get('payee-ledger', [App\Http\Controllers\Api\PayeeLedgerController::class, 'getPayeeLedger']);
});

// Payment with Invoice Allocations Routes
Route::prefix('payables')->middleware(['auth:sanctum'])->group(function () {
    Route::post('with-invoice-allocations', [App\Http\Controllers\Api\PayablesController::class, 'storeWithInvoiceAllocations']);
    Route::get('{id}/allocations', [App\Http\Controllers\Api\PayablesController::class, 'getAllocations']);
    Route::get('vendor/{vendorId}/unpaid-invoices', [App\Http\Controllers\Api\PayablesController::class, 'getVendorUnpaidInvoices']);
});

// Period Closing Routes
Route::prefix('finance/periods')->group(function () {
    Route::get('/', [App\Http\Controllers\Api\PeriodClosingController::class, 'index']);
    Route::post('/', [App\Http\Controllers\Api\PeriodClosingController::class, 'store']);
    Route::get('for-date', [App\Http\Controllers\Api\PeriodClosingController::class, 'getPeriodForDate']);
    Route::post('{id}/close', [App\Http\Controllers\Api\PeriodClosingController::class, 'close']);
    Route::post('{id}/reopen', [App\Http\Controllers\Api\PeriodClosingController::class, 'reopen']);
});

// Bank Reconciliation Routes
Route::prefix('finance/reconciliations')->group(function () {
    Route::get('/', [App\Http\Controllers\Api\BankReconciliationController::class, 'index']);
    Route::post('/', [App\Http\Controllers\Api\BankReconciliationController::class, 'store']);
    Route::get('{id}', [App\Http\Controllers\Api\BankReconciliationController::class, 'show']);
    Route::post('{reconciliationId}/items/{itemId}/reconcile', [App\Http\Controllers\Api\BankReconciliationController::class, 'markItemReconciled']);
    Route::post('{id}/complete', [App\Http\Controllers\Api\BankReconciliationController::class, 'complete']);
});

// Budget Routes
Route::prefix('finance/budgets')->group(function () {
    Route::get('/', [App\Http\Controllers\Api\BudgetController::class, 'index']);
    Route::post('/', [App\Http\Controllers\Api\BudgetController::class, 'store']);
    Route::post('{id}/approve', [App\Http\Controllers\Api\BudgetController::class, 'approve']);
    Route::post('{id}/activate', [App\Http\Controllers\Api\BudgetController::class, 'activate']);
    Route::get('budget-vs-actual', [App\Http\Controllers\Api\BudgetController::class, 'budgetVsActual']);
});

Route::middleware(['auth:sanctum'])->group(function () {
    // Property & Unit Reports
    Route::get('reports/property-performance', [App\Http\Controllers\Api\ReportsController::class, 'propertyPerformance'])->name('reports.property-performance');
    Route::get('reports/unit-occupancy', [App\Http\Controllers\Api\ReportsController::class, 'unitOccupancy'])->name('reports.unit-occupancy');
    Route::get('reports/unit-availability', [App\Http\Controllers\Api\ReportsController::class, 'unitAvailability'])->name('reports.unit-availability');
    Route::get('reports/property-roi', [App\Http\Controllers\Api\ReportsController::class, 'propertyROI'])->name('reports.property-roi');
    Route::get('reports/property-portfolio-summary', [App\Http\Controllers\Api\ReportsController::class, 'propertyPortfolioSummary'])->name('reports.property-portfolio-summary');
    
    // Contract & Lease Reports
    Route::get('reports/active-contracts', [App\Http\Controllers\Api\ReportsController::class, 'activeContracts'])->name('reports.active-contracts');
    Route::get('reports/expiring-contracts', [App\Http\Controllers\Api\ReportsController::class, 'expiringContracts'])->name('reports.expiring-contracts');
    Route::get('reports/contract-renewal', [App\Http\Controllers\Api\ReportsController::class, 'contractRenewal'])->name('reports.contract-renewal');
    Route::get('reports/rent-roll', [App\Http\Controllers\Api\ReportsController::class, 'rentRoll'])->name('reports.rent-roll');
    
    // Maintenance Reports
    Route::get('reports/maintenance-cost', [App\Http\Controllers\Api\ReportsController::class, 'maintenanceCost'])->name('reports.maintenance-cost');
    Route::get('reports/maintenance-status', [App\Http\Controllers\Api\ReportsController::class, 'maintenanceStatus'])->name('reports.maintenance-status');
    Route::get('reports/maintenance-history', [App\Http\Controllers\Api\ReportsController::class, 'maintenanceHistory'])->name('reports.maintenance-history');
    Route::get('reports/preventive-maintenance-schedule', [App\Http\Controllers\Api\ReportsController::class, 'preventiveMaintenanceSchedule'])->name('reports.preventive-maintenance-schedule');
    
    // Legal & Compliance Reports
    Route::get('reports/active-legal-cases', [App\Http\Controllers\Api\ReportsController::class, 'activeLegalCases'])->name('reports.active-legal-cases');
    Route::get('reports/legal-expenses', [App\Http\Controllers\Api\ReportsController::class, 'legalExpenses'])->name('reports.legal-expenses');
    
    // Tenant & Contact Reports
    Route::get('reports/tenant-directory', [App\Http\Controllers\Api\ReportsController::class, 'tenantDirectory'])->name('reports.tenant-directory');
    Route::get('reports/tenant-payment-history', [App\Http\Controllers\Api\ReportsController::class, 'tenantPaymentHistory'])->name('reports.tenant-payment-history');
    Route::get('reports/tenant-communication-log', [App\Http\Controllers\Api\ReportsController::class, 'tenantCommunicationLog'])->name('reports.tenant-communication-log');
    
    // Operational Reports
    Route::get('reports/user-activity', [App\Http\Controllers\Api\ReportsController::class, 'userActivity'])->name('reports.user-activity');
    
    // PDC (Post-Dated Cheques) Reports - Earned vs Unearned
    Route::get('reports/pdc-earned-unearned', [App\Http\Controllers\Api\ReportsController::class, 'pdcEarnedUnearnedReport'])->name('reports.pdc-earned-unearned');
    Route::get('reports/pdc-earned-unearned/pdf', [App\Http\Controllers\Api\ReportsController::class, 'pdcEarnedUnearnedReportPdf'])->name('reports.pdc-earned-unearned.pdf');
    
    // Export routes
    Route::get('reports/{reportType}/export/excel', [App\Http\Controllers\Api\ReportsController::class, 'exportExcel'])->name('reports.export.excel');
    Route::get('reports/{reportType}/export/pdf', [App\Http\Controllers\Api\ReportsController::class, 'exportPDF'])->name('reports.export.pdf');
});

/*
|--------------------------------------------------------------------------
| Notification & Alerts Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    // Statistics
    Route::get('notifications/stats', [App\Http\Controllers\Api\NotificationController::class, 'getStats'])
        ->name('notifications.stats');
    
    // Scheduled Notifications
    Route::get('notifications/scheduled', [App\Http\Controllers\Api\NotificationController::class, 'getScheduledNotifications'])
        ->name('notifications.scheduled');
    
    // Templates
    Route::get('notifications/templates', [App\Http\Controllers\Api\NotificationController::class, 'getTemplates'])
        ->name('notifications.templates');
    Route::post('notifications/templates', [App\Http\Controllers\Api\NotificationController::class, 'createTemplate'])
        ->name('notifications.templates.create');
    Route::put('notifications/templates/{id}', [App\Http\Controllers\Api\NotificationController::class, 'updateTemplate'])
        ->name('notifications.templates.update');
    Route::delete('notifications/templates/{id}', [App\Http\Controllers\Api\NotificationController::class, 'deleteTemplate'])
        ->name('notifications.templates.delete');
    
    // Logs
    Route::get('notifications/logs', [App\Http\Controllers\Api\NotificationController::class, 'getLogs'])
        ->name('notifications.logs');
    
    // Preferences
    Route::get('notifications/preferences/{tenantId}', [App\Http\Controllers\Api\NotificationController::class, 'getPreferences'])
        ->name('notifications.preferences.get');
    Route::put('notifications/preferences/{tenantId}', [App\Http\Controllers\Api\NotificationController::class, 'updatePreferences'])
        ->name('notifications.preferences.update');
    
    // Channel Configuration
    Route::put('notifications/channels/{channel}', [App\Http\Controllers\Api\NotificationController::class, 'updateChannelConfig'])
        ->name('notifications.channels.update');
    
    // Test Notification
    Route::post('notifications/test', [App\Http\Controllers\Api\NotificationController::class, 'sendTestNotification'])
        ->name('notifications.test');
    
    // Send Notification
    Route::post('notifications/send', [App\Http\Controllers\Api\NotificationController::class, 'sendNotification'])
        ->name('notifications.send');
    
    // Event Configuration
    Route::get('notifications/events/{eventType}', [App\Http\Controllers\Api\NotificationController::class, 'getEventConfig'])
        ->name('notifications.events.get');
    Route::put('notifications/events/{eventType}', [App\Http\Controllers\Api\NotificationController::class, 'updateEventConfig'])
        ->name('notifications.events.update');
    
    // Notification Integrations
    Route::get('notifications/integrations/contracts/expiring', [App\Http\Controllers\Api\NotificationController::class, 'getExpiringContracts'])
        ->name('notifications.integrations.contracts.expiring');
    Route::get('notifications/integrations/cheques/due-soon', [App\Http\Controllers\Api\NotificationController::class, 'getChequesDueSoon'])
        ->name('notifications.integrations.cheques.due-soon');
    Route::get('notifications/integrations/cheques/bounced', [App\Http\Controllers\Api\NotificationController::class, 'getBouncedCheques'])
        ->name('notifications.integrations.cheques.bounced');
    Route::post('notifications/integrations/general-notice', [App\Http\Controllers\Api\NotificationController::class, 'sendGeneralNotice'])
        ->name('notifications.integrations.general-notice');
    Route::post('notifications/integrations/create-scheduled', [App\Http\Controllers\Api\NotificationController::class, 'createScheduledNotifications'])
        ->name('notifications.integrations.create-scheduled');
    
    Route::get('notifications/integrations/properties/{propertyId}/tenants', [App\Http\Controllers\Api\NotificationController::class, 'getPropertyTenants'])
        ->name('notifications.integrations.property-tenants');
    
    Route::get('notifications/integrations/units/{unitId}/tenant', [App\Http\Controllers\Api\NotificationController::class, 'getUnitTenant'])
        ->name('notifications.integrations.unit-tenant');
});

/*
|--------------------------------------------------------------------------
| Human Resources Management Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
    // Attendance Routes
    Route::get('human-resources/attendance/statistics', [App\Http\Controllers\Api\AttendanceController::class, 'statistics'])
        ->name('attendance.statistics');
    Route::post('human-resources/attendance/check-in', [App\Http\Controllers\Api\AttendanceController::class, 'checkIn'])
        ->name('attendance.check-in');
    Route::post('human-resources/attendance/check-out', [App\Http\Controllers\Api\AttendanceController::class, 'checkOut'])
        ->name('attendance.check-out');
    Route::apiResource('human-resources/attendance', App\Http\Controllers\Api\AttendanceController::class);

    // Shift Routes
    Route::get('human-resources/shifts/statistics', [App\Http\Controllers\Api\ShiftController::class, 'statistics'])
        ->name('shifts.statistics');
    Route::apiResource('human-resources/shifts', App\Http\Controllers\Api\ShiftController::class);

    // Leave Routes
    Route::post('human-resources/leave/{id}/approve', [App\Http\Controllers\Api\LeaveController::class, 'approve'])
        ->name('leave.approve');
    Route::post('human-resources/leave/{id}/reject', [App\Http\Controllers\Api\LeaveController::class, 'reject'])
        ->name('leave.reject');
    Route::get('human-resources/leave/statistics', [App\Http\Controllers\Api\LeaveController::class, 'statistics'])
        ->name('leave.statistics');
    Route::get('human-resources/leave/balance', [App\Http\Controllers\Api\LeaveController::class, 'getLeaveBalance'])
        ->name('leave.balance');
    Route::apiResource('human-resources/leave', App\Http\Controllers\Api\LeaveController::class);

    // Annual Leave Routes
    Route::post('human-resources/annual-leave/{id}/update-used-days', [App\Http\Controllers\Api\AnnualLeaveController::class, 'updateUsedDays'])
        ->name('annual-leave.update-used-days');
    Route::get('human-resources/annual-leave/statistics', [App\Http\Controllers\Api\AnnualLeaveController::class, 'statistics'])
        ->name('annual-leave.statistics');
    Route::apiResource('human-resources/annual-leave', App\Http\Controllers\Api\AnnualLeaveController::class);

    // HR Contracts (using hr-contracts name to avoid conflict with rental contracts)
    Route::apiResource('human-resources/contracts', App\Http\Controllers\Api\HrContractController::class)
        ->names('hr-contracts');
});


