<?php

namespace App\Livewire\Reports;

use App\Enums\Permission;
use App\Enums\SaleStatus;
use App\Models\SaleItem;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Component;

class SalesByPeriod extends Component
{
    use AuthorizesRequests;

    public string $period = 'last_30_days';

    public function rules(): array
    {
        return [
            'period' => [
                'required',
                'in:today,yesterday,last_7_days,last_week,last_30_days,this_month,last_month,last_6_months,this_year,last_year',
            ],
        ];
    }

    public array $chartDataArray = [];

    public function mount(): void
    {
        $this->authorize(Permission::ViewReport->value);
        $this->updateChartData();
    }

    public function updatedPeriod(): void
    {
        $this->validate();
        $this->updateChartData();
    }

    public function updateChartData(): void
    {
        [$startDate, $endDate, $groupBy] = $this->getPeriodConfig();

        $metrics = SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->selectRaw($this->getSelectRaw($groupBy))
            ->where('sales.created_at', '>=', $startDate)
            ->where('sales.created_at', '<=', $endDate)
            ->where('sales.status', '!=', SaleStatus::Cancelled)
            ->groupBy('period_label', 'sort_key')
            ->orderBy('sort_key')
            ->get();

        $this->chartDataArray = [
            'labels' => $metrics->pluck('period_label')->toArray(),
            'sales'  => $metrics->pluck('total_sales')->map(fn ($val) => round($val / 100, 2))->toArray(),
            'profit' => $metrics->pluck('total_profit')->map(fn ($val) => round($val / 100, 2))->toArray(),
        ];
    }

    public function placeholder(): View
    {
        return view('livewire.reports.placeholders.sales-by-period');
    }

    public function render(): View
    {
        return view('livewire.reports.sales-by-period');
    }

    private function getPeriodConfig(): array
    {
        return match ($this->period) {
            'today' => [
                Carbon::today()->startOfDay(),
                Carbon::today()->endOfDay(),
                'hour',
            ],
            'yesterday' => [
                Carbon::yesterday()->startOfDay(),
                Carbon::yesterday()->endOfDay(),
                'hour',
            ],
            'last_7_days' => [
                Carbon::now()->subDays(6)->startOfDay(),
                Carbon::now()->endOfDay(),
                'day',
            ],
            'last_week' => [
                Carbon::now()->subWeek()->startOfWeek()->startOfDay(),
                Carbon::now()->subWeek()->endOfWeek()->endOfDay(),
                'day',
            ],
            'last_30_days' => [
                Carbon::now()->subDays(29)->startOfDay(),
                Carbon::now()->endOfDay(),
                'day',
            ],
            'this_month' => [
                Carbon::now()->startOfMonth()->startOfDay(),
                Carbon::now()->endOfMonth()->endOfDay(),
                'day',
            ],
            'last_month' => [
                Carbon::now()->subMonth()->startOfMonth()->startOfDay(),
                Carbon::now()->subMonth()->endOfMonth()->endOfDay(),
                'day',
            ],
            'last_6_months' => [
                Carbon::now()->subMonths(5)->startOfMonth()->startOfDay(),
                Carbon::now()->endOfMonth()->endOfDay(),
                'month',
            ],
            'this_year' => [
                Carbon::now()->startOfYear()->startOfDay(),
                Carbon::now()->endOfYear()->endOfDay(),
                'month',
            ],
            'last_year' => [
                Carbon::now()->subYear()->startOfYear()->startOfDay(),
                Carbon::now()->subYear()->endOfYear()->endOfDay(),
                'month',
            ],
            default => [
                Carbon::now()->subDays(29)->startOfDay(),
                Carbon::now()->endOfDay(),
                'day',
            ],
        };
    }

    private function getSelectRaw(string $groupBy): string
    {
        $totalSales = 'SUM(CASE WHEN sales.is_gift = 1 THEN 0 ELSE sale_items.subtotal END) as total_sales';
        $totalProfit = 'SUM((CASE WHEN sales.is_gift = 1 THEN 0 ELSE sale_items.subtotal END) - (sale_items.unit_cost * sale_items.quantity)) as total_profit';

        return match ($groupBy) {
            'hour'  => "DATE_FORMAT(sales.created_at, '%H:00') as period_label, DATE_FORMAT(sales.created_at, '%H') as sort_key, {$totalSales}, {$totalProfit}",
            'day'   => "DATE_FORMAT(sales.created_at, '%d/%m') as period_label, DATE(sales.created_at) as sort_key, {$totalSales}, {$totalProfit}",
            default => "DATE_FORMAT(sales.created_at, '%m/%Y') as period_label, DATE_FORMAT(sales.created_at, '%Y-%m') as sort_key, {$totalSales}, {$totalProfit}",
        };
    }
}
