<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        $admin = fn ($user) => $user->isAdministrator();
        $member = fn ($user) => $user->role !== null;

        Gate::define('user_management_access', $admin);
        foreach (['access', 'create', 'edit', 'view', 'delete'] as $action) {
            Gate::define("role_{$action}", $admin);
            Gate::define("user_{$action}", $admin);
            Gate::define("folder_{$action}", $member);
            Gate::define("file_{$action}", $member);
        }

        Gate::define('plan_access', $member);
        Gate::define('payment_access', $member);
    }
}
