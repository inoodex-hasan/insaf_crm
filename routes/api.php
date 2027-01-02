<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\v1\AuthController;
use App\Http\Controllers\Api\v1\PartnerCommissionApiController;
use App\Http\Controllers\Api\v1\PartnerAgencyApiController;
use App\Http\Controllers\Api\v1\ExpenseApiController;
use App\Http\Controllers\Api\v1\OfficeAccountApiController;
use App\Http\Controllers\Api\v1\StudentApiController;
use App\Http\Controllers\Api\v1\ApplicationApiController;
use App\Http\Controllers\Api\v1\LeadApiController;
use App\Http\Controllers\Api\v1\AttendanceApiController;
use App\Http\Controllers\Api\v1\DashboardApiController;
use App\Http\Controllers\Api\v1\LookupApiController;
use App\Http\Controllers\Api\v1\CountryApiController;
use App\Http\Controllers\Api\v1\UniversityApiController;
use App\Http\Controllers\Api\v1\CourseApiController;
use App\Http\Controllers\Api\v1\UserApiController;
use App\Http\Controllers\Api\v1\VfsChecklistApiController;
use App\Http\Controllers\Api\v1\MarketingWorkflowApiController;
use App\Http\Controllers\Api\v1\PaymentApiController;
use App\Http\Controllers\Api\v1\InvoiceApiController;
use App\Http\Controllers\Api\v1\DigitalMarketingApiController;
use App\Http\Controllers\Api\v1\DocumentApiController;
use App\Http\Controllers\Api\v1\CommissionApiController;
use App\Http\Controllers\Api\v1\AccountingApiController;
use App\Http\Controllers\Api\v1\NotificationApiController;
use App\Http\Controllers\Api\v1\SearchProgramApiController;
use App\Http\Controllers\Api\v1\MarketingDocumentApiController;
use App\Http\Controllers\Api\v1\AdminUtilityApiController;
use App\Http\Controllers\Api\v1\BrowseStudentApiController;

Route::prefix('v1')->group(function () {
    // Public Authentication
    Route::prefix('auth')->group(function () {
        Route::post('login', [AuthController::class, 'login']);
    });

    // Protected Routes (Sanctum)
    Route::middleware('auth:sanctum')->group(function () {
        // Notifications
        Route::get('notifications', [NotificationApiController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationApiController::class, 'unreadCount']);
        Route::post('notifications/read-all', [NotificationApiController::class, 'markAllAsRead']);
        Route::post('notifications/{id}/read', [NotificationApiController::class, 'markAsRead'])
            ->whereUuid('id');

        // Mobile Dashboard & Pipeline Intelligence
        Route::get('dashboard', [DashboardApiController::class, 'index']);

        // Academic & Directory Endpoints (Direct REST)
        Route::get('countries', [LookupApiController::class, 'countries']);
        Route::post('countries', [CountryApiController::class, 'store']);
        Route::get('countries/{country}', [CountryApiController::class, 'show']);
        Route::put('countries/{country}', [CountryApiController::class, 'update']);
        Route::delete('countries/{country}', [CountryApiController::class, 'destroy']);

        Route::get('universities', [LookupApiController::class, 'universities']);
        Route::post('universities', [UniversityApiController::class, 'store']);
        Route::get('universities/{university}', [UniversityApiController::class, 'show']);
        Route::put('universities/{university}', [UniversityApiController::class, 'update']);
        Route::delete('universities/{university}', [UniversityApiController::class, 'destroy']);

        Route::get('courses', [LookupApiController::class, 'courses']);
        Route::post('courses', [CourseApiController::class, 'store']);
        Route::get('courses/{course}', [CourseApiController::class, 'show']);
        Route::put('courses/{course}', [CourseApiController::class, 'update']);
        Route::delete('courses/{course}', [CourseApiController::class, 'destroy']);

        Route::get('intakes', [LookupApiController::class, 'intakes']);
        Route::get('staff', [LookupApiController::class, 'staff']);

        // Form Metadata & Dynamic Lookups (Bundle & Aliases)
        Route::prefix('lookups')->group(function () {
            Route::get('all', [LookupApiController::class, 'all']);
            Route::get('countries', [LookupApiController::class, 'countries']);
            Route::get('universities', [LookupApiController::class, 'universities']);
            Route::get('courses', [LookupApiController::class, 'courses']);
            Route::get('intakes', [LookupApiController::class, 'intakes']);
            Route::get('staff', [LookupApiController::class, 'staff']);
        });

        // Authenticated User & Session
        Route::prefix('auth')->group(function () {
            Route::get('me', [AuthController::class, 'me']);
            Route::put('profile', [AuthController::class, 'updateProfile']);
            Route::post('profile/photo', [AuthController::class, 'uploadProfilePhoto']);
            Route::delete('profile/photo', [AuthController::class, 'deleteProfilePhoto']);
            Route::post('logout', [AuthController::class, 'logout']);
        });

        // Authenticated user's allowed mobile app menu items
        Route::get('mobile-menus', [AdminUtilityApiController::class, 'myMobileMenus']);

        // User Accounts & Administration
        Route::prefix('users')->group(function () {
            Route::get('roles', [UserApiController::class, 'roles']);
            Route::get('/', [UserApiController::class, 'index']);
            Route::post('/', [UserApiController::class, 'store']);
            Route::get('{user}', [UserApiController::class, 'show']);
            Route::put('{user}', [UserApiController::class, 'update']);
            Route::delete('{user}', [UserApiController::class, 'destroy']);
            Route::post('{user}/toggle-status', [UserApiController::class, 'toggleStatus']);
            Route::post('{user}/suspend', [UserApiController::class, 'suspend']);
            Route::post('{user}/unsuspend', [UserApiController::class, 'unsuspend']);
        });

        // Partner Commissions (B2B University & Agency)
        Route::prefix('partner-commissions')->group(function () {
            Route::get('/', [PartnerCommissionApiController::class, 'index']);
            Route::post('/', [PartnerCommissionApiController::class, 'store']);
            Route::get('{partnerCommission}', [PartnerCommissionApiController::class, 'show']);
            Route::put('{partnerCommission}', [PartnerCommissionApiController::class, 'update']);
            Route::delete('{partnerCommission}', [PartnerCommissionApiController::class, 'destroy']);
            Route::post('{partnerCommission}/settle', [PartnerCommissionApiController::class, 'settle']);
        });

        // Partner Agencies Directory
        Route::prefix('partner-agencies')->group(function () {
            Route::get('/', [PartnerAgencyApiController::class, 'index']);
            Route::post('/', [PartnerAgencyApiController::class, 'store']);
            Route::get('{partnerAgency}', [PartnerAgencyApiController::class, 'show']);
            Route::put('{partnerAgency}', [PartnerAgencyApiController::class, 'update']);
            Route::delete('{partnerAgency}', [PartnerAgencyApiController::class, 'destroy']);
        });

        // Expenses Management
        Route::prefix('expenses')->group(function () {
            Route::get('/', [ExpenseApiController::class, 'index']);
            Route::post('/', [ExpenseApiController::class, 'store']);
            Route::get('report', [ExpenseApiController::class, 'report']);
            Route::get('{expense}', [ExpenseApiController::class, 'show']);
            Route::get('{expense}/pdf', [ExpenseApiController::class, 'downloadPdf']);
            Route::put('{expense}', [ExpenseApiController::class, 'update']);
            Route::delete('{expense}', [ExpenseApiController::class, 'destroy']);
        });

        // Office Accounts
        Route::prefix('office-accounts')->group(function () {
            Route::get('/', [OfficeAccountApiController::class, 'index']);
            Route::post('/', [OfficeAccountApiController::class, 'store']);
            Route::get('{officeAccount}', [OfficeAccountApiController::class, 'show']);
            Route::put('{officeAccount}', [OfficeAccountApiController::class, 'update']);
            Route::delete('{officeAccount}', [OfficeAccountApiController::class, 'destroy']);
        });

        // Student Payments
        Route::prefix('payments')->group(function () {
            Route::get('/', [PaymentApiController::class, 'index']);
            Route::post('/', [PaymentApiController::class, 'store']);
            Route::get('{payment}', [PaymentApiController::class, 'show']);
            Route::get('{payment}/pdf', [PaymentApiController::class, 'downloadPdf']);
            Route::put('{payment}', [PaymentApiController::class, 'update']);
            Route::delete('{payment}', [PaymentApiController::class, 'destroy']);
        });

        // Invoices
        Route::prefix('invoices')->group(function () {
            Route::get('/', [InvoiceApiController::class, 'index']);
            Route::post('/', [InvoiceApiController::class, 'store']);
            Route::get('{invoice}', [InvoiceApiController::class, 'show']);
            Route::get('{invoice}/pdf', [InvoiceApiController::class, 'downloadPdf']);
            Route::put('{invoice}', [InvoiceApiController::class, 'update']);
            Route::delete('{invoice}', [InvoiceApiController::class, 'destroy']);
        });

        // Digital Marketing (Campaigns, Posters, Videos, Documents)
        Route::prefix('digital-marketing')->group(function () {
            Route::get('documents', [MarketingDocumentApiController::class, 'index']);
            Route::post('documents', [MarketingDocumentApiController::class, 'store']);
            Route::get('campaigns', [DigitalMarketingApiController::class, 'campaigns']);
            Route::post('campaigns', [DigitalMarketingApiController::class, 'storeCampaign']);
            Route::put('campaigns/{campaign}', [DigitalMarketingApiController::class, 'updateCampaign']);
            Route::delete('campaigns/{campaign}', [DigitalMarketingApiController::class, 'destroyCampaign']);
            Route::post('campaigns/{campaign}/toggle-boosting', [DigitalMarketingApiController::class, 'toggleBoosting']);

            Route::get('posters', [DigitalMarketingApiController::class, 'posters']);
            Route::post('posters', [DigitalMarketingApiController::class, 'storePoster']);
            Route::put('posters/{poster}', [DigitalMarketingApiController::class, 'updatePoster']);
            Route::delete('posters/{poster}', [DigitalMarketingApiController::class, 'destroyPoster']);

            Route::get('videos', [DigitalMarketingApiController::class, 'videos']);
            Route::post('videos', [DigitalMarketingApiController::class, 'storeVideo']);
            Route::put('videos/{video}', [DigitalMarketingApiController::class, 'updateVideo']);
            Route::delete('videos/{video}', [DigitalMarketingApiController::class, 'destroyVideo']);
        });

        // Documents & Learning Resources
        Route::prefix('documents')->group(function () {
            Route::get('/', [DocumentApiController::class, 'index']);
            Route::post('/', [DocumentApiController::class, 'store']);
            Route::get('agreement-templates', [DocumentApiController::class, 'agreementTemplates']);
            Route::post('generate-agreement', [DocumentApiController::class, 'generateAgreement']);
            Route::get('{document}', [DocumentApiController::class, 'show']);
            Route::delete('{document}', [DocumentApiController::class, 'destroy']);
        });

        // Staff Commissions (Admin)
        Route::prefix('commissions')->group(function () {
            Route::get('/', [CommissionApiController::class, 'index']);
            Route::post('/', [CommissionApiController::class, 'store']);
            Route::get('{commission}', [CommissionApiController::class, 'show']);
            Route::post('{commission}/approve', [CommissionApiController::class, 'approve']);
            Route::post('{commission}/reject', [CommissionApiController::class, 'reject']);
            Route::post('{commission}/mark-paid', [CommissionApiController::class, 'markPaid']);
            Route::delete('{commission}', [CommissionApiController::class, 'destroy']);
        });

        // My Commissions (Staff Self-Service)
        Route::prefix('my-commissions')->group(function () {
            Route::get('/', [CommissionApiController::class, 'myIndex']);
            Route::get('claimable', [CommissionApiController::class, 'claimableApplications']);
            Route::post('applications/{application}/claim', [CommissionApiController::class, 'storeClaim']);
            Route::post('{commission}/cancel', [CommissionApiController::class, 'cancelClaim']);
        });

        // Accounting (Chart of Accounts, Journal Entries, Salaries, Periods, Reports)
        Route::prefix('accounting')->group(function () {
            Route::get('chart-of-accounts', [AccountingApiController::class, 'chartOfAccounts']);
            Route::post('chart-of-accounts', [AccountingApiController::class, 'storeChartOfAccount']);
            Route::put('chart-of-accounts/{account}', [AccountingApiController::class, 'updateChartOfAccount']);
            Route::delete('chart-of-accounts/{account}', [AccountingApiController::class, 'destroyChartOfAccount']);
            Route::post('chart-of-accounts/{account}/toggle-status', [AccountingApiController::class, 'toggleChartOfAccountStatus']);

            Route::get('journal-entries', [AccountingApiController::class, 'journalEntries']);
            Route::post('journal-entries', [AccountingApiController::class, 'storeJournalEntry']);
            Route::get('journal-entries/{journalEntry}', [AccountingApiController::class, 'showJournalEntry']);
            Route::delete('journal-entries/{journalEntry}', [AccountingApiController::class, 'destroyJournalEntry']);

            Route::get('salaries', [AccountingApiController::class, 'salaries']);
            Route::post('salaries', [AccountingApiController::class, 'storeSalary']);
            Route::get('salaries/payroll-preview', [AccountingApiController::class, 'payrollPreview']);
            Route::post('salaries/bulk-store', [AccountingApiController::class, 'bulkStoreSalaries']);
            Route::post('salaries/bulk-pay', [AccountingApiController::class, 'bulkPaySalaries']);
            Route::get('salaries/{salary}', [AccountingApiController::class, 'showSalary']);
            Route::put('salaries/{salary}', [AccountingApiController::class, 'updateSalary']);
            Route::delete('salaries/{salary}', [AccountingApiController::class, 'destroySalary']);
            Route::post('salaries/{salary}/mark-paid', [AccountingApiController::class, 'markSalaryPaid']);

            Route::get('periods', [AccountingApiController::class, 'periods']);
            Route::post('periods', [AccountingApiController::class, 'storePeriod']);
            Route::put('periods/{period}', [AccountingApiController::class, 'updatePeriod']);
            Route::delete('periods/{period}', [AccountingApiController::class, 'destroyPeriod']);

            Route::get('budgets', [AccountingApiController::class, 'budgets']);
            Route::post('budgets', [AccountingApiController::class, 'storeBudget']);
            Route::put('budgets/{budget}', [AccountingApiController::class, 'updateBudget']);
            Route::delete('budgets/{budget}', [AccountingApiController::class, 'destroyBudget']);

            Route::get('reconciliations', [AccountingApiController::class, 'reconciliations']);
            Route::post('reconciliations', [AccountingApiController::class, 'storeReconciliation']);
            Route::get('reconciliations/{reconciliation}', [AccountingApiController::class, 'showReconciliation']);
            Route::delete('reconciliations/{reconciliation}', [AccountingApiController::class, 'destroyReconciliation']);
            Route::post('reconciliations/{reconciliation}/match', [AccountingApiController::class, 'matchReconciliationItem']);
            Route::post('reconciliations/{reconciliation}/unmatch', [AccountingApiController::class, 'unmatchReconciliationItem']);
            Route::post('reconciliations/{reconciliation}/close', [AccountingApiController::class, 'closeReconciliation']);

            Route::get('reports/trial-balance', [AccountingApiController::class, 'trialBalance']);
            Route::get('reports/income-statement', [AccountingApiController::class, 'incomeStatement']);
            Route::get('reports/balance-sheet', [AccountingApiController::class, 'balanceSheet']);
            Route::get('reports/cashflow-summary', [AccountingApiController::class, 'cashflowSummary']);
        });

        // Students Management & Dossier
        Route::prefix('students')->group(function () {
            Route::get('/', [StudentApiController::class, 'index']);
            Route::post('/', [StudentApiController::class, 'store']);
            Route::get('country-remarks', [StudentApiController::class, 'countryRemarks']);
            Route::get('{student}', [StudentApiController::class, 'show']);
            Route::get('{student}/pdf', [StudentApiController::class, 'downloadPdf']);
            Route::get('{student}/documents/{index}/download', [StudentApiController::class, 'downloadDocument']);
            Route::delete('{student}/documents/{index}', [StudentApiController::class, 'deleteDocument']);
            Route::put('{student}', [StudentApiController::class, 'update']);
            Route::patch('{student}/quick-update', [StudentApiController::class, 'quickUpdate']);
            Route::post('{student}/activities', [StudentApiController::class, 'storeActivity']);
            Route::delete('{student}/activities/{activity}', [StudentApiController::class, 'destroyActivity']);
            Route::delete('{student}', [StudentApiController::class, 'destroy']);
        });

        // Browse Students (Admin / Super Admin)
        Route::get('browse-students', [BrowseStudentApiController::class, 'index']);

        // Program Search & Costing Quotation
        Route::prefix('search-program')->group(function () {
            Route::get('/', [SearchProgramApiController::class, 'index']);
            Route::get('settings', [SearchProgramApiController::class, 'settings']);
            Route::post('save-student-costing', [SearchProgramApiController::class, 'saveStudentCosting']);
            Route::match(['GET', 'POST'], 'quotation', [SearchProgramApiController::class, 'quotation']);
        });

        // Student Applications
        Route::prefix('applications')->group(function () {
            Route::get('/', [ApplicationApiController::class, 'index']);
            Route::post('/', [ApplicationApiController::class, 'store']);
            Route::get('country-report', [ApplicationApiController::class, 'countryWiseReport']);
            Route::get('{application}', [ApplicationApiController::class, 'show']);
            Route::put('{application}', [ApplicationApiController::class, 'update']);
            Route::delete('{application}', [ApplicationApiController::class, 'destroy']);
            Route::get('{application}/invoice', [ApplicationApiController::class, 'invoiceData']);
            Route::get('{application}/pdf', [ApplicationApiController::class, 'downloadPdf']);
            Route::get('{application}/balance', [ApplicationApiController::class, 'balance']);
            Route::get('{application}/invoices', [ApplicationApiController::class, 'linkedInvoices']);
        });

        // Leads & Marketing Acquisition
        Route::prefix('leads')->group(function () {
            Route::get('/', [LeadApiController::class, 'index']);
            Route::post('/', [LeadApiController::class, 'store']);
            Route::get('{lead}', [LeadApiController::class, 'show']);
            Route::put('{lead}', [LeadApiController::class, 'update']);
            Route::delete('{lead}', [LeadApiController::class, 'destroy']);
        });

        // Staff Attendance & HR
        Route::prefix('attendance')->group(function () {
            Route::post('check-in', [AttendanceApiController::class, 'checkIn']);
            Route::post('check-out', [AttendanceApiController::class, 'checkOut']);
            Route::get('my', [AttendanceApiController::class, 'myAttendance']);
            Route::get('settings', [AttendanceApiController::class, 'settings']);
            Route::put('settings', [AttendanceApiController::class, 'updateSettings']);
            Route::post('manual', [AttendanceApiController::class, 'storeManual']);
            Route::put('{attendance}/adjust', [AttendanceApiController::class, 'adjust']);
            Route::get('report', [AttendanceApiController::class, 'report']);
            Route::get('/', [AttendanceApiController::class, 'index']);
        });

        // VFS Checklists
        Route::prefix('vfs-checklists')->group(function () {
            Route::get('/', [VfsChecklistApiController::class, 'index']);
            Route::get('overview', [VfsChecklistApiController::class, 'overview']);
            Route::get('templates', [VfsChecklistApiController::class, 'templates']);
            Route::post('templates', [VfsChecklistApiController::class, 'storeTemplate']);
            Route::put('templates/{template}', [VfsChecklistApiController::class, 'updateTemplate']);
            Route::delete('templates/{template}', [VfsChecklistApiController::class, 'deleteTemplate']);
            Route::post('{application}/items', [VfsChecklistApiController::class, 'storeItem']);
            Route::delete('items/{item}', [VfsChecklistApiController::class, 'deleteItem']);
            Route::post('{application}/bulk-check', [VfsChecklistApiController::class, 'bulkCheck']);
            Route::post('{application}/bulk-uncheck', [VfsChecklistApiController::class, 'bulkUncheck']);
            Route::post('{application}/reset-templates', [VfsChecklistApiController::class, 'resetToTemplates']);
            Route::post('{application}/sync-templates', [VfsChecklistApiController::class, 'syncWithTemplates']);
            Route::get('{application}', [VfsChecklistApiController::class, 'show']);
            Route::put('{application}', [VfsChecklistApiController::class, 'update']);
        });

        // Master Configuration & Admin Utilities
        Route::prefix('admin')->group(function () {
            Route::get('course-intakes', [AdminUtilityApiController::class, 'courseIntakes']);
            Route::post('course-intakes', [AdminUtilityApiController::class, 'storeCourseIntake']);
            Route::put('course-intakes/{intake}', [AdminUtilityApiController::class, 'updateCourseIntake']);
            Route::delete('course-intakes/{intake}', [AdminUtilityApiController::class, 'destroyCourseIntake']);

            Route::get('roles', [AdminUtilityApiController::class, 'roles']);
            Route::post('roles', [AdminUtilityApiController::class, 'storeRole']);
            Route::put('roles/{role}', [AdminUtilityApiController::class, 'updateRole']);
            Route::delete('roles/{role}', [AdminUtilityApiController::class, 'destroyRole']);
            Route::get('roles/{role}/mobile-menus', [AdminUtilityApiController::class, 'roleMobileMenus']);
            Route::put('roles/{role}/mobile-menus', [AdminUtilityApiController::class, 'updateRoleMobileMenus']);
            Route::get('privileges', [AdminUtilityApiController::class, 'privileges']);

            Route::get('currencies', [AdminUtilityApiController::class, 'currencies']);
            Route::post('currencies', [AdminUtilityApiController::class, 'storeCurrency']);
            Route::put('currencies/{currency}', [AdminUtilityApiController::class, 'updateCurrency']);
            Route::delete('currencies/{currency}', [AdminUtilityApiController::class, 'destroyCurrency']);

            Route::get('country-remarks', [AdminUtilityApiController::class, 'countryRemarks']);
            Route::post('country-remarks', [AdminUtilityApiController::class, 'storeCountryRemark']);
            Route::put('country-remarks/{countryRemark}', [AdminUtilityApiController::class, 'updateCountryRemark']);
            Route::delete('country-remarks/{countryRemark}', [AdminUtilityApiController::class, 'destroyCountryRemark']);
            Route::post('country-remarks/{countryRemark}/toggle-status', [AdminUtilityApiController::class, 'toggleCountryRemarkStatus']);

            Route::get('application-settings', [AdminUtilityApiController::class, 'applicationSettings']);
            Route::post('application-settings', [AdminUtilityApiController::class, 'storeApplicationSetting']);
            Route::put('application-settings/{item}', [AdminUtilityApiController::class, 'updateApplicationSetting']);
            Route::post('application-settings/{item}/toggle-status', [AdminUtilityApiController::class, 'toggleApplicationSettingStatus']);
            Route::delete('application-settings/{item}', [AdminUtilityApiController::class, 'destroyApplicationSetting']);

            Route::get('student-payment-statuses', [AdminUtilityApiController::class, 'studentPaymentStatuses']);
            Route::post('student-payment-statuses', [AdminUtilityApiController::class, 'storeStudentPaymentStatus']);
            Route::put('student-payment-statuses/{studentPaymentStatus}', [AdminUtilityApiController::class, 'updateStudentPaymentStatus']);
            Route::delete('student-payment-statuses/{studentPaymentStatus}', [AdminUtilityApiController::class, 'destroyStudentPaymentStatus']);
            Route::post('student-payment-statuses/{studentPaymentStatus}/toggle-status', [AdminUtilityApiController::class, 'toggleStudentPaymentStatus']);

            Route::get('program-levels', [AdminUtilityApiController::class, 'programLevels']);
            Route::post('program-levels', [AdminUtilityApiController::class, 'storeProgramLevel']);
            Route::delete('program-levels/{programLevel}', [AdminUtilityApiController::class, 'destroyProgramLevel']);

            Route::get('program-requirements', [AdminUtilityApiController::class, 'programRequirements']);
            Route::post('program-requirements', [AdminUtilityApiController::class, 'storeProgramRequirement']);
            Route::delete('program-requirements/{programRequirement}', [AdminUtilityApiController::class, 'destroyProgramRequirement']);

            Route::get('settings', [AdminUtilityApiController::class, 'settings']);
            Route::put('settings', [AdminUtilityApiController::class, 'updateSettings']);

            Route::get('audit-logs', [AdminUtilityApiController::class, 'auditLogs']);
            Route::post('users/{user}/reset-2fa', [AdminUtilityApiController::class, 'resetUserTwoFactor']);
        });

        // Digital Marketing Workflow (Count Down, Videos, Budget Requests)
        Route::prefix('marketing')->group(function () {
            Route::get('countdown', [MarketingWorkflowApiController::class, 'countdown']);
            Route::get('videos', [MarketingWorkflowApiController::class, 'videos']);
            Route::post('videos', [MarketingWorkflowApiController::class, 'storeVideo']);
            Route::put('videos/{video}', [MarketingWorkflowApiController::class, 'updateVideo']);
            Route::get('budget-requests', [MarketingWorkflowApiController::class, 'budgetRequests']);
            Route::post('budget-requests', [MarketingWorkflowApiController::class, 'storeBudgetRequest']);
            Route::put('budget-requests/{budgetRequest}', [MarketingWorkflowApiController::class, 'updateBudgetRequest']);
        });
    });
});
