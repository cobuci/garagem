<?php

namespace App\Livewire\Admin;

use App\Enums\Permission;
use App\Models\AgentUsage as UsageRecord;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AgentUsage extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    #[Url]
    public string $period = '30';

    public function mount(): void
    {
        $this->authorize(Permission::ViewAdmin->value);
    }

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    /** @return object{requests: int, input_tokens: int, output_tokens: int, total_cost_brl: string, unpriced_requests: int, usd_brl_rate: float} */
    #[Computed]
    public function summary(): object
    {
        $summary = $this->usageQuery()->toBase()
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw('COALESCE(SUM(input_tokens), 0) as input_tokens')
            ->selectRaw('COALESCE(SUM(output_tokens), 0) as output_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost_brl), 0) as total_cost_brl')
            ->selectRaw('SUM(CASE WHEN estimated_cost_brl IS NULL THEN 1 ELSE 0 END) as unpriced_requests')
            ->first();

        return (object) [
            'requests'          => (int) $summary->requests,
            'input_tokens'      => (int) $summary->input_tokens,
            'output_tokens'     => (int) $summary->output_tokens,
            'total_cost_brl'    => number_format((float) $summary->total_cost_brl, 9, '.', ''),
            'unpriced_requests' => (int) $summary->unpriced_requests,
            'usd_brl_rate'      => (float) config('ai.agents.garagem.usd_brl_rate', 0),
        ];
    }

    /** @return LengthAwarePaginator<int, object{user_id: ?int, user_name: ?string, requests: int, input_tokens: int, output_tokens: int, estimated_cost_brl: ?string}> */
    #[Computed]
    public function userTotals(): LengthAwarePaginator
    {
        return $this->usageQuery()->toBase()
            ->leftJoin('users', 'agent_usages.user_id', '=', 'users.id')
            ->select(['agent_usages.user_id', 'users.name as user_name'])
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw('SUM(agent_usages.input_tokens) as input_tokens')
            ->selectRaw('SUM(agent_usages.output_tokens) as output_tokens')
            ->selectRaw('SUM(agent_usages.estimated_cost_brl) as estimated_cost_brl')
            ->groupBy('agent_usages.user_id', 'users.name')
            ->orderByDesc('estimated_cost_brl')
            ->paginate(20);
    }

    private function usageQuery(): Builder
    {
        $periodDays = match ($this->period) {
            '7'     => 7,
            '90'    => 90,
            'all'   => null,
            default => 30,
        };

        return UsageRecord::query()
            ->when($periodDays !== null, fn (Builder $query): Builder => $query->where('agent_usages.created_at', '>=', now()->subDays($periodDays)));
    }

    public function render(): View
    {
        return view('livewire.admin.agent-usage');
    }
}
