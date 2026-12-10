<?php

use App\Http\Controllers\Auth\EmailVerificationOtpController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Finance\EligibilityController;
use App\Http\Controllers\Finance\GpmController;
use App\Http\Controllers\Finance\SizeChangeEventController;
use App\Http\Controllers\Finance\StockOpnameController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\Inventory\StockBalanceController;
use App\Http\Controllers\Inventory\StockMovementController;
use App\Http\Controllers\Master\DistributionScheduleController;
use App\Http\Controllers\Master\EntitlementController;
use App\Http\Controllers\Master\FacultyController;
use App\Http\Controllers\Master\ItemCategoryController;
use App\Http\Controllers\Master\ItemController;
use App\Http\Controllers\Master\ItemDepartmentController;
use App\Http\Controllers\Master\ItemPriceController;
use App\Http\Controllers\Master\ItemSizeController;
use App\Http\Controllers\Master\ItemTypeController;
use App\Http\Controllers\Master\ItemVariantController;
use App\Http\Controllers\Master\PickupReminderController;
use App\Http\Controllers\Master\SizeMonitorController;
use App\Http\Controllers\Master\StockReceiveController;
use App\Http\Controllers\Master\StudentController;
use App\Http\Controllers\Master\StudentGenerationController;
use App\Http\Controllers\Master\StudentLevelController;
use App\Http\Controllers\Master\StudyProgramController;
use App\Http\Controllers\Master\VendorController;
use App\Http\Controllers\Profile\EmailController as ProfileEmailController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Retail\PosController;
use App\Http\Controllers\Staff\ScanController;
use App\Http\Controllers\Student\SizeController;
use App\Http\Controllers\System\SmtpSettingController;
use App\Http\Controllers\System\UserController;
use App\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'password.changed'])->name('dashboard');

Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->middleware('throttle:auth-sensitive')->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:auth-sensitive')->name('profile.destroy');

    Route::middleware('role:student')->prefix('profile/email')->name('profile.email.')->group(function () {
        Route::get('/change', [ProfileEmailController::class, 'showChangeForm'])->name('change');
        Route::post('/verify-password', [ProfileEmailController::class, 'verifyPassword'])->middleware('throttle:auth-sensitive')->name('verify-password');
        Route::get('/input-email', [ProfileEmailController::class, 'showEmailForm'])->name('input-email');
        Route::post('/send-otp', [ProfileEmailController::class, 'sendOtp'])->middleware('throttle:mail-otp')->name('send-otp');
        Route::get('/verify', [ProfileEmailController::class, 'showOtpForm'])->name('verify-otp');
        Route::post('/verify', [ProfileEmailController::class, 'verifyOtp'])->middleware('throttle:auth-sensitive')->name('verify-otp.post');
    });
});

Route::middleware(['auth', 'password.changed', 'role:super_admin|admin'])->prefix('master-data')->name('master-data.')->group(function () {
    Route::resource('faculty', FacultyController::class);
    Route::resource('study-program', StudyProgramController::class);
    Route::resource('student-generation', StudentGenerationController::class);

    Route::resource('item-category', ItemCategoryController::class);
    Route::resource('item-type', ItemTypeController::class);
    Route::resource('item-department', ItemDepartmentController::class);
    Route::resource('item-size', ItemSizeController::class);
    Route::put('item-size/{item_size}/tag', [ItemSizeController::class, 'toggleTag'])->name('item-size.tag');

    Route::get('item/sizes-types-by-category', [ItemController::class, 'sizesTypesByCategory'])->name('item.sizes-types-by-category');
    Route::resource('item', ItemController::class);
    Route::post('item/{item}/variant', [ItemVariantController::class, 'store'])->name('item.variant.store');
    Route::delete('item/{item}/variant/{variant}', [ItemVariantController::class, 'destroy'])->name('item.variant.destroy');

    Route::resource('vendor', VendorController::class);
    Route::resource('item-price', ItemPriceController::class);
    Route::resource('student-level', StudentLevelController::class)->only(['index', 'show']);
});

Route::middleware(['auth', 'password.changed'])->prefix('distribution')->name('distribution.')->group(function () {
    Route::middleware('role:super_admin|admin')->group(function () {
        Route::resource('entitlement', EntitlementController::class);
        Route::get('distribution-schedule/fetch-items', [DistributionScheduleController::class, 'fetchItems'])->name('distribution-schedule.fetch-items');
        Route::get('distribution-schedule/{distributionSchedule}/transactions', [DistributionScheduleController::class, 'transactions'])->name('distribution-schedule.transactions');
        Route::resource('distribution-schedule', DistributionScheduleController::class);
        Route::get('size-monitor', [SizeMonitorController::class, 'index'])->name('size-monitor.index');
        Route::resource('size-events', SizeChangeEventController::class)->except('show');
        Route::get('pickup-reminder', [PickupReminderController::class, 'index'])->name('pickup-reminder.index');
        Route::post('pickup-reminder/blast', [PickupReminderController::class, 'blast'])->middleware('throttle:mail-bulk')->name('pickup-reminder.blast');
        Route::post('pickup-reminder/{student}/send', [PickupReminderController::class, 'sendSingle'])->middleware('throttle:mail-resend')->name('pickup-reminder.send');
    });

    Route::middleware('role:super_admin|admin|staff')->group(function () {
        Route::get('/scan', [ScanController::class, 'index'])->name('scan.index');
        Route::get('/student/{nim}', [ScanController::class, 'showByNim'])->name('scan.student');
        Route::get('/student/{nim}/select-schedule', [ScanController::class, 'selectSchedule'])->name('scan.select-schedule');
        Route::post('/search', [ScanController::class, 'search'])->middleware('throttle:operational')->name('search');
        Route::get('/search', [ScanController::class, 'searchByQuery'])->middleware('throttle:operational')->name('search.get');
        Route::post('/process', [ScanController::class, 'process'])->middleware('throttle:operational')->name('process');
    });
});

Route::middleware(['auth', 'password.changed', 'role:super_admin|admin|staff'])->prefix('retail/pos')->name('retail.pos.')->group(function () {
    Route::get('/', [PosController::class, 'index'])->name('index');
    Route::get('/search-items', [PosController::class, 'searchItems'])->middleware('throttle:operational')->name('search-items');
    Route::post('/checkout', [PosController::class, 'checkout'])->middleware('throttle:operational')->name('checkout');
    Route::get('/history', [PosController::class, 'history'])->name('history');
    Route::get('/receipt/{retailSale}', [PosController::class, 'receipt'])->name('receipt');
});

Route::middleware(['auth', 'password.changed', 'role:super_admin|admin'])->prefix('inventory')->name('inventory.')->group(function () {
    Route::get('stock-receive/search-items', [StockReceiveController::class, 'searchItems'])->name('stock-receive.search-items');
    Route::get('stock-receive/variants-by-item/{item}', [StockReceiveController::class, 'variantsByItem'])->name('stock-receive.variants-by-item');
    Route::get('stock-receive/variants-by-base-code/{baseCode}', [StockReceiveController::class, 'variantsByBaseCode'])->name('stock-receive.variants-by-base-code')->where('baseCode', '.*');
    Route::resource('stock-receive', StockReceiveController::class)->except(['edit', 'update']);
    Route::patch('stock-receive/{stockReceive}/reference', [StockReceiveController::class, 'updateReference'])->middleware('throttle:operational')->name('stock-receive.update-reference');
    Route::get('stock-balance', [StockBalanceController::class, 'index'])->name('stock-balance.index');
    Route::get('stock-movement', [StockMovementController::class, 'index'])->name('stock-movement.index');
    Route::resource('stock-opname', StockOpnameController::class)->except(['edit', 'update', 'destroy']);
    Route::patch('stock-opname/{stockOpname}/reference', [StockOpnameController::class, 'updateReference'])->middleware('throttle:operational')->name('stock-opname.update-reference');
    Route::post('stock-opname/{stockOpname}/upload', [StockOpnameController::class, 'upload'])->middleware('throttle:heavy-action')->name('stock-opname.upload');
    Route::post('stock-opname/{stockOpname}/approve', [StockOpnameController::class, 'approve'])->middleware('throttle:heavy-action')->name('stock-opname.approve');
});

Route::middleware(['auth', 'password.changed', 'role:super_admin|admin'])->prefix('report')->name('report.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::permanentRedirect('sales-dashboard', '/dashboard');
    Route::get('distribution', [ReportController::class, 'distribution'])->middleware('throttle:export')->name('distribution');
    Route::get('distribution-recap', [ReportController::class, 'distributionRecap'])->middleware('throttle:export')->name('distribution-recap');
    Route::get('inventory', [ReportController::class, 'inventory'])->middleware('throttle:export')->name('inventory');
    Route::get('gpm', [ReportController::class, 'gpm'])->middleware('throttle:export')->name('gpm');
    Route::get('stock', [ReportController::class, 'stock'])->middleware('throttle:export')->name('stock');
    Route::get('stock-opname', [ReportController::class, 'stockOpname'])->middleware('throttle:export')->name('stock-opname');
    Route::get('stock-card', [ReportController::class, 'stockCard'])->middleware('throttle:export')->name('stock-card');
    Route::get('loss', [ReportController::class, 'loss'])->middleware('throttle:export')->name('loss');
    Route::get('gpm-cost', [GpmController::class, 'index'])->name('gpm-cost');
    Route::get('size-recap', [ReportController::class, 'sizeRecap'])->middleware('throttle:export')->name('size-recap');
    Route::get('stock-out-by-size', [ReportController::class, 'stockOutBySize'])->middleware('throttle:export')->name('stock-out-by-size');
    Route::get('student-checklist', [ReportController::class, 'studentChecklist'])->middleware('throttle:export')->name('student-checklist');
});

Route::middleware(['auth', 'password.changed', 'role:super_admin|admin'])->group(function () {
    Route::get('/templates/{type}/download', [TemplateController::class, 'download'])->middleware('throttle:export')->name('templates.download');
});

Route::middleware(['auth', 'password.changed', 'role:super_admin|admin'])->prefix('import')->name('import.')->group(function () {
    Route::get('/', [ImportController::class, 'index'])->name('index');
    Route::get('/{importBatch}', [ImportController::class, 'result'])->name('result');
    Route::post('/', [ImportController::class, 'store'])->middleware('throttle:heavy-action')->name('store');
    Route::post('/preview', [ImportController::class, 'preview'])->middleware('throttle:heavy-action')->name('preview');
});

Route::middleware(['auth', 'password.changed', 'role:super_admin|admin'])->prefix('student')->name('finance.eligibility.')->group(function () {
    Route::get('/eligibility', [EligibilityController::class, 'index'])->name('index');
    Route::post('/eligibility/{student}/toggle', [EligibilityController::class, 'toggle'])->middleware('throttle:operational')->name('toggle');
});

Route::middleware(['auth', 'password.changed', 'role:super_admin|admin'])->prefix('student')->name('students.')->group(function () {
    Route::get('/students-data', [StudentController::class, 'index'])->name('index');
    Route::get('/students-data/create', [StudentController::class, 'create'])->name('create');
    Route::post('/students-data', [StudentController::class, 'store'])->name('store');
    Route::get('/students-data/{student}', [StudentController::class, 'show'])->name('show');
    Route::get('/students-data/{student}/edit', [StudentController::class, 'edit'])->name('edit');
    Route::put('/students-data/{student}', [StudentController::class, 'update'])->name('update');
    Route::delete('/students-data/{student}', [StudentController::class, 'destroy'])->name('destroy');
    Route::get('/students-data/{student}/entitlement', [StudentController::class, 'entitlement'])->name('entitlement');
    Route::get('/students-data/{student}/received-items', [StudentController::class, 'receivedItems'])->name('received-items');
    Route::get('/students-data/{student}/transactions', [StudentController::class, 'transactions'])->name('transactions');
    Route::patch('/students-data/{student}/toggle-status', [StudentController::class, 'toggleStatus'])->name('toggle-status');
    Route::get('/generate', [StudentController::class, 'generateIndex'])->name('generate-index');
    Route::post('/generate', [StudentController::class, 'generate'])->middleware('throttle:heavy-action')->name('generate');
    Route::post('/generate-all', [StudentController::class, 'generateAll'])->middleware('throttle:heavy-action')->name('generateAll');
    Route::get('/export', [StudentController::class, 'export'])->middleware('throttle:export')->name('export');
    Route::get('/promote', [StudentController::class, 'promoteForm'])->name('promote.form');
    Route::post('/promote', [StudentController::class, 'promote'])->middleware('throttle:heavy-action')->name('promote');
    Route::get('/credentials', [StudentController::class, 'showCredentials'])->name('credentials');
    Route::get('/credentials/{student}/password', [StudentController::class, 'getPassword'])->middleware('throttle:operational')->name('credentials.password');
    Route::get('/credentials/export', [StudentController::class, 'exportCredentials'])->middleware('throttle:export')->name('credentials.export');
    Route::post('/credentials/{student}/reset-password', [StudentController::class, 'resetPassword'])->middleware('throttle:operational')->name('credentials.reset-password');
    Route::post('/credentials/{student}/resend-email', [StudentController::class, 'resendEmail'])->middleware('throttle:mail-resend')->name('credentials.resend-email');
    Route::post('/credentials/resend-all-failed', [StudentController::class, 'resendAllFailed'])->middleware('throttle:mail-bulk')->name('credentials.resend-all-failed');
});

Route::middleware(['auth', 'password.changed', 'role:student'])->prefix('student')->name('student.')->group(function () {
    Route::get('/sizes', [SizeController::class, 'index'])->name('sizes.index');
    Route::get('/sizes/{event}/input', [SizeController::class, 'input'])->name('sizes.input');
    Route::post('/sizes', [SizeController::class, 'store'])->name('sizes.store');
    Route::post('/email/send-otp', [EmailVerificationOtpController::class, 'sendOtp'])->middleware('throttle:mail-otp')->name('email.send-otp');
    Route::get('/email/verify', [EmailVerificationOtpController::class, 'showVerifyForm'])->name('email.verify-form');
    Route::post('/email/verify-otp', [EmailVerificationOtpController::class, 'verifyOtp'])->middleware('throttle:auth-sensitive')->name('email.verify-otp');
    Route::get('/schedules/{schedule}', [SizeController::class, 'scheduleDetail'])->name('schedules.detail');
    Route::get('/qr', [SizeController::class, 'qr'])->name('qr');
    Route::get('/items', [SizeController::class, 'items'])->name('items.index');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/password/change', [PasswordChangeController::class, 'create'])->name('password.change');
    Route::post('/password/change', [PasswordChangeController::class, 'store'])->middleware('throttle:auth-sensitive')->name('password.change.store');
});

Route::middleware(['auth', 'password.changed', 'role:super_admin'])->prefix('system')->name('system.')->group(function () {
    Route::get('/smtp', [SmtpSettingController::class, 'show'])->name('smtp.show');
    Route::put('/smtp', [SmtpSettingController::class, 'store'])->name('smtp.store');
    Route::post('/smtp/test', [SmtpSettingController::class, 'test'])->middleware('throttle:mail-otp')->name('smtp.test');
    Route::post('/smtp/verify', [SmtpSettingController::class, 'verify'])->middleware('throttle:auth-sensitive')->name('smtp.verify');
});

Route::middleware(['auth', 'password.changed', 'role:super_admin|admin'])
    ->prefix('admin/users')->name('admin.user.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
        Route::put('/{user}', [UserController::class, 'update'])->name('update');
        Route::put('/{user}/active', [UserController::class, 'toggleActive'])->name('active');
    });

require __DIR__.'/auth.php';
