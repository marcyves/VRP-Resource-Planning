<?php

use App\Http\Controllers\BankController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingNavController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CalendarFileController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DateSelectionController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ElectronicInvoiceWebhookController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LandingTrafficController;
use App\Http\Controllers\LandingVisitCtaController;
use App\Http\Controllers\LoginStatisticsController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\SchoolController;
use App\Http\Controllers\TreasuryController;
use App\Http\Middleware\SetTerminologyLocale;
use App\Models\BankStatementImport;
use Illuminate\Support\Facades\Route;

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

Route::get('/', [\App\Http\Controllers\WelcomeController::class, 'index'])
    ->middleware('landing.traffic')
    ->name('welcome');

Route::middleware('landing.traffic')->group(function () {
    Route::get('/fonctionnalites', [\App\Http\Controllers\WelcomeController::class, 'product'])
        ->name('marketing.product');
    Route::get('/tarifs', [\App\Http\Controllers\WelcomeController::class, 'pricing'])
        ->name('marketing.pricing');
    Route::get('/a-propos', [\App\Http\Controllers\WelcomeController::class, 'about'])
        ->name('marketing.about');
    Route::get('/mentions-legales', [\App\Http\Controllers\WelcomeController::class, 'legal'])
        ->name('marketing.legal');
});

Route::get('/langue/{locale}', [\App\Http\Controllers\WelcomeController::class, 'locale'])
    ->whereIn('locale', ['fr', 'en', 'it'])
    ->name('locale.switch');

Route::post('/landing-visits/cta', [LandingVisitCtaController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('landing-visits.cta');

Route::middleware('guest')->group(function () {
    Route::get('/demande-acces', [\App\Http\Controllers\AccountRequestController::class, 'create'])
        ->middleware('landing.traffic')
        ->name('account-request.create');
    Route::post('/demande-acces', [\App\Http\Controllers\AccountRequestController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('account-request.store');
});

Route::get('/home', [SchoolController::class, 'index'])
    ->middleware(['auth', 'verified', 'tenant', SetTerminologyLocale::class])
    ->name('home');

Route::get('/dashboard', function () {
    return redirect()->route('home');
})->middleware(['auth', 'verified', 'tenant', SetTerminologyLocale::class])->name('dashboard');

Route::middleware(['auth', 'superadmin'])->prefix('super-admin')->name('super-admin.')->group(function () {
    Route::get('/companies', [\App\Http\Controllers\SuperAdmin\CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/create', [\App\Http\Controllers\SuperAdmin\CompanyController::class, 'create'])->name('companies.create');
    Route::post('/companies', [\App\Http\Controllers\SuperAdmin\CompanyController::class, 'store'])->name('companies.store');
    Route::get('/companies/{company}', [\App\Http\Controllers\SuperAdmin\CompanyController::class, 'show'])->name('companies.show');
    Route::patch('/companies/{company}', [\App\Http\Controllers\SuperAdmin\CompanyController::class, 'update'])->name('companies.update');
    Route::delete('/companies/{company}', [\App\Http\Controllers\SuperAdmin\CompanyController::class, 'destroy'])->name('companies.destroy');
    Route::post('/companies/{company}/users', [\App\Http\Controllers\SuperAdmin\CompanyUserController::class, 'store'])->name('companies.users.store');
    Route::get('/electronic-invoicing', [\App\Http\Controllers\SuperAdmin\ElectronicInvoicingSettingsController::class, 'edit'])->name('electronic-invoicing.edit');
    Route::patch('/electronic-invoicing', [\App\Http\Controllers\SuperAdmin\ElectronicInvoicingSettingsController::class, 'update'])->name('electronic-invoicing.update');
    Route::get('/login-stats', [LoginStatisticsController::class, 'index'])->name('login-stats.index');
    Route::get('/landing-traffic', [LandingTrafficController::class, 'index'])->name('landing-traffic.index');
});

Route::post('/webhooks/e-invoice/{platform}', ElectronicInvoiceWebhookController::class)
    ->name('webhooks.e-invoice');

Route::middleware(['auth', 'tenant', SetTerminologyLocale::class])->group(function () {
    Route::get('/facturer', [BillingNavController::class, 'index'])->name('billing.prepare');
    Route::get('/facturer/previous', [BillingNavController::class, 'previous'])->name('billing.prepare.previous');
    Route::get('/facturer/next', [BillingNavController::class, 'next'])->name('billing.prepare.next');
    Route::get('/nav/billing', fn () => redirect()->route('billing.prepare'))->name('nav.billing');
    Route::get('/admin/login-stats', [LoginStatisticsController::class, 'index'])->name('login-stats.index');

    //    Route::get('/calendar/import/{calendar_id}', [CalendarController::class, 'readICSFile'])->name('ics.read');
    Route::prefix('admin/calendars')->middleware(['auth'])->group(function () {
        Route::get('/', [CalendarFileController::class, 'index'])->name('calendar.index');
        Route::post('/upload', [CalendarFileController::class, 'upload'])->name('calendar.upload');
        Route::get('/upload', function () {
            return redirect()->route('calendar.index');
        });
        Route::post('/import', [CalendarFileController::class, 'import'])->name('calendar.import');
        Route::post('/reimport/{source}', [CalendarFileController::class, 'reimport'])->name('calendar.reimport');
        Route::delete('/delete/{source}', [CalendarFileController::class, 'destroy'])->name('calendar.destroy');
    });
    Route::post('/select', [DateSelectionController::class, 'index'])->name('date.select');
    Route::get('/school/list', [SchoolController::class, 'list'])->name('school.list');
    Route::get('/school/{school_id}/add', [SchoolController::class, 'add'])->name('school.add');
    Route::post('/school/{school_id}/document', [DocumentController::class, 'store'])->name('document.store');
    Route::post('/school/semester', [SchoolController::class, 'index'])->name('school.semester');
    Route::post('/school/year', [SchoolController::class, 'dashboard'])->name('school.year');
    Route::get('/school/year', [SchoolController::class, 'dashboard'])->name('school.default_year');
    Route::get('/school/dashboard', [SchoolController::class, 'dashboard'])->name('school.dashboard');
    Route::resource('/school', SchoolController::class);

    Route::get('/course/{school_id}/create', [CourseController::class, 'create'])->name('course.create');
    Route::post('/course/{school_id}', [CourseController::class, 'store'])->name('course.store');
    Route::get('/course/{course_id}', [CourseController::class, 'show'])->name('course.show');
    Route::get('/course/{course_id}/edit', [CourseController::class, 'edit'])->name('course.edit');
    Route::put('/course/{course_id}', [CourseController::class, 'update'])->name('course.update');
    Route::delete('/course/{course_id}', [CourseController::class, 'destroy'])->name('course.destroy');

    Route::get('/group', [GroupController::class, 'index'])->name('group.index');
    Route::get('/group/{course_id}/create', [GroupController::class, 'create'])->name('group.new');
    Route::get('/group/link/{group_id}', [GroupController::class, 'link'])->name('group.link');
    Route::get('/group/switch/{group_id}', [GroupController::class, 'switch'])->name('group.switch');
    Route::delete('/group/unlink/{group_id}', [GroupController::class, 'unlink'])->name('group.unlink');
    Route::post('/group/{course_id}', [GroupController::class, 'store'])->name('group.save')->whereNumber('course_id');
    Route::resource('/group', GroupController::class)
        ->except(['create', 'store'])
        ->whereNumber('group');

    Route::get('/planning/schools', [PlanningController::class, 'schools'])->name('planning.schools');
    Route::post('/planning/context/school', [PlanningController::class, 'selectSchool'])->name('planning.selectSchool');
    Route::post('/planning/context/course', [PlanningController::class, 'selectCourse'])->name('planning.selectCourse');
    Route::get('/planning', [PlanningController::class, 'index'])->name('planning.index');
    Route::get('/planning/previous', [PlanningController::class, 'previous'])->name('planning.previous');
    Route::get('/planning/next', [PlanningController::class, 'next'])->name('planning.next');
    Route::post('/planning/period', [PlanningController::class, 'index'])->name('planning.period');
    Route::get('/planning/create', [PlanningController::class, 'create'])->name('planning.create');
    Route::post('/planning/create', [PlanningController::class, 'startCreate'])->name('planning.create.start');
    Route::post('/planning/store', [PlanningController::class, 'store'])->name('planning.store');
    Route::post('/planning/{id}/duplicate', [PlanningController::class, 'duplicate'])->name('planning.duplicate')->whereNumber('id');
    Route::get('/planning/{id}', [PlanningController::class, 'edit'])->name('planning.edit')->whereNumber('id');
    Route::put('/planning/{id}', [PlanningController::class, 'update'])->name('planning.update')->whereNumber('id');
    Route::delete('/planning/{id}', [PlanningController::class, 'destroy'])->name('planning.delete')->whereNumber('id');

    Route::get('/school/{school}/billing/previous', [BillingController::class, 'previous'])->name('school.billing.previous');
    Route::get('/school/{school}/billing/next', [BillingController::class, 'next'])->name('school.billing.next');
    Route::get('/school/{school}/billing/by-date', [BillingController::class, 'toggleByDate'])->name('school.billing.byDate');
    Route::get('/school/{school}/billing/jump-unbilled', [BillingController::class, 'jumpToUnbilled'])->name('school.billing.jumpUnbilled');
    Route::post('/school/{school}/billing/set-bill', [BillingController::class, 'setBill'])->name('school.billing.setBill');

    Route::get('/billing', [BillingController::class, 'billing'])->name('billing.index');
    Route::get('/billing/previous', [BillingController::class, 'legacyPrevious'])->name('billing.previous');
    Route::get('/billing/next', [BillingController::class, 'legacyNext'])->name('billing.next');
    Route::get('/billing/byDate', [BillingController::class, 'byDate'])->name('billing.byDate');
    Route::post('/billing/set_bill', [BillingController::class, 'legacySetBill'])->name('billing.setBill');

    Route::resource('/program', ProgramController::class);

    Route::get('/invoice/schools', [InvoiceController::class, 'schools'])->name('invoice.schools');
    Route::post('/invoice/context/school', [InvoiceController::class, 'selectSchool'])->name('invoice.selectSchool');
    Route::get('/invoice/payed/{invoice_id}', [InvoiceController::class, 'payed'])->name('invoice.payed');
    Route::post('/invoice/{invoice}/submit-electronic', [InvoiceController::class, 'submitElectronic'])
        ->name('invoice.submitElectronic');
    Route::resource('/invoice', InvoiceController::class);
    Route::resource('/documents', DocumentController::class);

    Route::get('/treasury/invoices', [TreasuryController::class, 'invoices'])->name('treasury.invoices.index');
    Route::get('/treasury', [TreasuryController::class, 'index'])->name('treasury.index');
    Route::get('/treasury/reports/{expenseReport}', [TreasuryController::class, 'showReport'])->name('treasury.reports.show');
    Route::post('/treasury/reports/{expenseReport}/validate', [TreasuryController::class, 'validateReport'])->name('treasury.reports.validate');
    Route::post('/treasury/reports/{expenseReport}/pay', [TreasuryController::class, 'payReport'])->name('treasury.reports.pay');
    Route::get('/treasury/reports/{expenseReport}/pdf', [TreasuryController::class, 'downloadReportPdf'])->name('treasury.reports.pdf');
    Route::get('/treasury/expenses', [TreasuryController::class, 'expenses'])->name('treasury.expenses.index');
    Route::get('/treasury/expenses/categories', [ExpenseCategoryController::class, 'index'])->name('treasury.expenses.categories');
    Route::post('/treasury/expenses/categories', [ExpenseCategoryController::class, 'store'])->name('treasury.expenses.categories.store');
    Route::post('/treasury/expenses/categories/{category}/move', [ExpenseCategoryController::class, 'move'])->name('treasury.expenses.categories.move');
    Route::put('/treasury/expenses/categories/{category}', [ExpenseCategoryController::class, 'update'])->name('treasury.expenses.categories.update');
    Route::delete('/treasury/expenses/categories/{category}', [ExpenseCategoryController::class, 'destroy'])->name('treasury.expenses.categories.destroy');
    Route::post('/treasury/expenses/category-folders', [ExpenseCategoryController::class, 'storeFolder'])->name('treasury.expenses.category-folders.store');
    Route::post('/treasury/expenses/category-folders/{folder}/move', [ExpenseCategoryController::class, 'moveFolder'])->name('treasury.expenses.category-folders.move');
    Route::put('/treasury/expenses/category-folders/{folder}', [ExpenseCategoryController::class, 'updateFolder'])->name('treasury.expenses.category-folders.update');
    Route::delete('/treasury/expenses/category-folders/{folder}', [ExpenseCategoryController::class, 'destroyFolder'])->name('treasury.expenses.category-folders.destroy');
    Route::get('/treasury/expenses/create', [TreasuryController::class, 'createExpense'])->name('treasury.expenses.create');
    Route::post('/treasury/expenses', [TreasuryController::class, 'storeExpense'])->name('treasury.expenses.store');
    Route::get('/treasury/expenses/{expense}/edit', [TreasuryController::class, 'editExpense'])->name('treasury.expenses.edit');
    Route::put('/treasury/expenses/{expense}', [TreasuryController::class, 'updateExpense'])->name('treasury.expenses.update');
    Route::delete('/treasury/expenses/{expense}', [TreasuryController::class, 'destroyExpense'])->name('treasury.expenses.destroy');

    Route::get('/treasury/bank', [BankController::class, 'index'])->name('treasury.bank.index');
    Route::post('/treasury/bank/banks', [BankController::class, 'storeBank'])->name('treasury.bank.banks.store');
    Route::put('/treasury/bank/banks/{bank}', [BankController::class, 'updateBank'])->name('treasury.bank.banks.update');
    Route::delete('/treasury/bank/banks/{bank}', [BankController::class, 'destroyBank'])->name('treasury.bank.banks.destroy');
    Route::post('/treasury/bank/accounts', [BankController::class, 'storeAccount'])->name('treasury.bank.accounts.store');
    Route::put('/treasury/bank/accounts/{account}', [BankController::class, 'updateAccount'])->name('treasury.bank.accounts.update');
    Route::delete('/treasury/bank/accounts/{account}', [BankController::class, 'destroyAccount'])->name('treasury.bank.accounts.destroy');
    Route::put('/treasury/bank/billing-account', [BankController::class, 'updateBillingAccount'])->name('treasury.bank.billing-account.update');
    Route::post('/treasury/bank/accounts/{account}/make-billing', [BankController::class, 'makeBillingAccount'])->name('treasury.bank.accounts.make-billing');
    Route::post('/treasury/bank/import', [BankController::class, 'storeImport'])->name('treasury.bank.import');
    Route::get('/treasury/bank/imports/{import}', [BankController::class, 'show'])->name('treasury.bank.imports.show');
    Route::delete('/treasury/bank/imports/{import}', [BankController::class, 'destroyImport'])->name('treasury.bank.imports.destroy');
    Route::post('/treasury/bank/imports/{import}/match', [BankController::class, 'matchMany'])->name('treasury.bank.imports.match-bulk');
    Route::post('/treasury/bank/imports/{import}/lines/{line}/match', [BankController::class, 'match'])->name('treasury.bank.imports.match');
    Route::delete('/treasury/bank/imports/{import}/matches/{reconciliation}', [BankController::class, 'unmatch'])->name('treasury.bank.imports.unmatch');

    Route::redirect('/treasury/reconciliation', '/treasury/bank')->name('treasury.reconciliation.index');
    Route::get('/treasury/reconciliation/{import}', fn (BankStatementImport $import) => redirect()->route('treasury.bank.imports.show', $import));

    Route::get('/company/', [CompanyController::class, 'show'])->name('company.show');
    Route::get('/company/edit', [CompanyController::class, 'edit'])->name('company.edit');
    Route::put('/company', [CompanyController::class, 'update'])->name('company.update');
    Route::get('/company/{company_id}', [CompanyController::class, 'show'])->name('company.show_any');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/profile/switch', [ProfileController::class, 'switch'])->name('profile.switch');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
