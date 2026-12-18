<?php

use App\Http\Controllers\AgentReportController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Livewire\Admin\Index as AdminIndex;
use App\Livewire\Agent\Index as AgentIndex;
use App\Livewire\Banners\Index as BannersIndex;
use App\Livewire\Banners\Studio as BannersStudio;
use App\Livewire\BillsPayable\Index as BillsPayableIndex;
use App\Livewire\Categories\Index as CategoriesIndex;
use App\Livewire\Changelog\History as ChangelogHistory;
use App\Livewire\Customers\Index as CustomersIndex;
use App\Livewire\Customers\Show as CustomersShow;
use App\Livewire\Dashboard\Index;
use App\Livewire\Login;
use App\Livewire\MobileSales\Index as MobileSalesIndex;
use App\Livewire\Orders\Index as OrdersIndex;
use App\Livewire\Products\Index as ProductsIndex;
use App\Livewire\RecentActivities\Index as RecentActivitiesIndex;
use App\Livewire\Reports\Index as ReportsIndex;
use App\Livewire\Sales\Create as SalesCreate;
use App\Livewire\Sales\Index as SalesIndex;
use App\Livewire\Settings\Index as SettingsIndex;
use App\Models\Banner;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', Login::class)->middleware('guest')->name('login');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', Index::class)->name('dashboard');
    Route::get('/agent', AgentIndex::class)->name('agent.index');
    Route::get('/agent/conversations', [ChatController::class, 'index'])->name('agent.conversations.index');
    Route::get('/agent/conversations/{id}', [ChatController::class, 'show'])->whereAlphaNumeric('id')->name('agent.conversations.show');
    Route::post('/agent/conversations/{id}', [ChatController::class, 'send'])->where('id', '[A-Za-z0-9]{16,36}')->middleware('throttle:10,1')->name('agent.conversations.send');
    Route::patch('/agent/conversations/{id}', [ChatController::class, 'update'])->where('id', '[A-Za-z0-9]{16,36}')->name('agent.conversations.update');
    Route::delete('/agent/conversations/{id}', [ChatController::class, 'destroy'])->where('id', '[A-Za-z0-9]{16,36}')->name('agent.conversations.destroy');
    Route::get('/agent/reports/{reportId}', AgentReportController::class)->whereUuid('reportId')->name('agent.reports.download');
    Route::get('/customers', CustomersIndex::class)->name('customers.index');
    Route::get('/customers/{customer}', CustomersShow::class)->name('customers.show');
    Route::get('/products', ProductsIndex::class)->name('products.index');
    Route::get('/categories', CategoriesIndex::class)->name('categories.index');
    Route::get('/sales', SalesIndex::class)->name('sales.index');
    Route::get('/sales/create', SalesCreate::class)->name('sales.create');
    Route::get('/orders', OrdersIndex::class)->name('orders.index');
    Route::get('/mobile-sales', MobileSalesIndex::class)->name('mobile-sales.index');
    Route::get('/bills-payable', BillsPayableIndex::class)->name('bills-payable.index');
    Route::get('/recent-activities', RecentActivitiesIndex::class)->name('recent-activities.index');
    Route::get('/banners', BannersIndex::class)->name('banners.index');
    Route::get('/banners/{banner}', BannersStudio::class)->name('banners.studio');
    Route::get('/banners/{banner}/background', function (Banner $banner) {
        abort_if($banner->background_path === null, 404);

        return Storage::response($banner->background_path);
    })->middleware('can:view banner')->name('banners.background');
    Route::get('/reports', ReportsIndex::class)->name('reports.index');
    Route::get('/changelog', ChangelogHistory::class)->name('changelog.index');
    Route::get('/settings', SettingsIndex::class)->name('settings.index');
    Route::get('/admin', AdminIndex::class)->name('admin.index');
});
