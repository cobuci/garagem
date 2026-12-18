<?php

namespace App\Livewire\Layout;

use App\Enums\MobileSaleStatus;
use App\Enums\Permission as PermissionEnum;
use App\Models\Changelog;
use App\Models\MobileSale;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

/** @property-read int $pendingMobileSalesCount */
class Sidebar extends Component
{
    public function switchUser(int $userId): void
    {
        if (app()->isProduction()) {
            abort(403, 'User switching is disabled in production.');
        }

        Auth::loginUsingId($userId);
        $this->redirect(request()->header('Referer', route('dashboard')));
    }

    #[Computed]
    public function hasUnseenChangelogs(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user === null) {
            return false;
        }

        return Changelog::query()->unseenBy($user)->exists();
    }

    #[Computed]
    public function availableUsers(): Collection
    {
        return User::query()->limit(5)->get();
    }

    #[Computed]
    public function pendingMobileSalesCount(): int
    {
        return MobileSale::query()->where('status', MobileSaleStatus::Pending)->count();
    }

    #[Computed]
    public function menuGroups(): array
    {
        $user = Auth::user();

        /** @var list<array{title: string, items: list<array{label: string, icon: string, route: string, active: bool, permission: ?string, badge?: int|null}>}> $groups */
        $groups = [
            [
                'title' => __('sidebar.general'),
                'items' => [
                    [
                        'label'      => __('sidebar.dashboard'),
                        'icon'       => 'home',
                        'route'      => 'dashboard',
                        'active'     => request()->routeIs('dashboard'),
                        'permission' => null,
                    ],
                    [
                        'label'      => __('sidebar.agent'),
                        'icon'       => 'sparkles',
                        'route'      => 'agent.index',
                        'active'     => request()->routeIs('agent.*'),
                        'permission' => null,
                    ],
                    [
                        'label'      => __('sidebar.recent_activities'),
                        'icon'       => 'list-bullet',
                        'route'      => 'recent-activities.index',
                        'active'     => request()->routeIs('recent-activities.*'),
                        'permission' => PermissionEnum::ViewFinancialTransaction->value,
                    ],
                ],
            ],
            [
                'title' => __('sidebar.customers_category'),
                'items' => [
                    [
                        'label'      => __('sidebar.customers'),
                        'icon'       => 'users',
                        'route'      => 'customers.index',
                        'active'     => request()->routeIs('customers.*'),
                        'permission' => PermissionEnum::ViewCustomer->value,
                    ],
                ],
            ],
            [
                'title' => __('sidebar.inventory'),
                'items' => [
                    [
                        'label'      => __('sidebar.products'),
                        'icon'       => 'tag',
                        'route'      => 'products.index',
                        'active'     => request()->routeIs('products.*'),
                        'permission' => PermissionEnum::ViewProduct->value,
                    ],
                    [
                        'label'      => __('sidebar.categories'),
                        'icon'       => 'squares-2x2',
                        'route'      => 'categories.index',
                        'active'     => request()->routeIs('categories.*'),
                        'permission' => PermissionEnum::ViewCategory->value,
                    ],
                ],
            ],
            [
                'title' => __('sidebar.finance'),
                'items' => [
                    [
                        'label'      => __('sidebar.pos'),
                        'icon'       => 'shopping-bag',
                        'route'      => 'sales.create',
                        'active'     => request()->routeIs('sales.create'),
                        'permission' => PermissionEnum::CreateSale->value,
                    ],
                    [
                        'label'      => __('sidebar.orders'),
                        'icon'       => 'shopping-cart',
                        'route'      => 'sales.index',
                        'active'     => request()->routeIs('sales.index'),
                        'permission' => PermissionEnum::ViewSale->value,
                    ],
                    [
                        'label'      => __('sidebar.mobile_sales'),
                        'icon'       => 'device-phone-mobile',
                        'route'      => 'mobile-sales.index',
                        'active'     => request()->routeIs('mobile-sales.*'),
                        'permission' => PermissionEnum::ViewSale->value,
                        'badge'      => $this->pendingMobileSalesCount ?: null,
                    ],
                    [
                        'label'      => __('sidebar.bills_payable'),
                        'icon'       => 'banknotes',
                        'route'      => 'bills-payable.index',
                        'active'     => request()->routeIs('bills-payable.*'),
                        'permission' => PermissionEnum::ViewFinancialTransaction->value,
                    ],
                ],
            ],
            [
                'title' => __('sidebar.marketing'),
                'items' => [
                    [
                        'label'      => __('sidebar.banners'),
                        'icon'       => 'photo',
                        'route'      => 'banners.index',
                        'active'     => request()->routeIs('banners.*'),
                        'permission' => PermissionEnum::ViewBanner->value,
                    ],
                ],
            ],
            [
                'title' => __('sidebar.reports_category'),
                'items' => [
                    [
                        'label'      => __('sidebar.reports'),
                        'icon'       => 'chart-bar',
                        'route'      => 'reports.index',
                        'active'     => request()->routeIs('reports.*'),
                        'permission' => PermissionEnum::ViewReport->value,
                    ],
                ],
            ],
        ];

        return collect($groups)->map(function ($group) use ($user) {
            $group['items'] = collect($group['items'])->filter(function ($item) use ($user) {
                if (empty($item['permission'])) {
                    return true;
                }

                return $user?->can($item['permission']);
            })->values()->all();

            return $group;
        })->filter(fn ($group) => ! empty($group['items']))->values()->all();
    }

    public function logout(): void
    {
        Auth::logout();
        $this->redirect(route('login'), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.layout.sidebar');
    }
}
