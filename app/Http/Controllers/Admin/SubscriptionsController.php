<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Role;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SubscriptionsController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $this->authorize('plan_access');
        $roles = Role::where('id', '!=', config('quickadmin.can_see_all_records_role_id'))->whereNotNull('price')->orderBy('price', 'asc')->get();
        $user_role = Auth::user()->role_id;

        return view('admin.subscriptions.index', compact(
            'roles',
            'user_role'
        ));
    }

    public function update($id)
    {
        $this->authorize('plan_access');
        $plan = Role::whereNotNull('price')->findOrFail($id);
        abort_if(Auth::user()->isAdministrator() || $plan->id == config('quickadmin.can_see_all_records_role_id'), 403);
        try {
            $payment = SubscriptionService::savePayment($plan->id);
        } catch (\Stripe\Error\Base $e) {
            return redirect()->back()->withErrors('Stripe API Error: '.$e->getJsonBody()['error']['message']);
        }

        if ($payment) {
            $user = Auth::user();
            $user->role()->associate($plan);
            $user->role_until = Carbon::now()->addMonth();
            $user->save();

        }

        return redirect()->route('admin.subscriptions.index');
    }

    public function destroy($id)
    {
        $this->authorize('plan_access');
        abort_if(Auth::user()->isAdministrator(), 403);
        try {
            $subscription = SubscriptionService::cancelSub();
        } catch (\Stripe\Error\Base $e) {
            return redirect()->back()->withErrors('SubscriptionService: '.$e->getJsonBody()['error']['message']);
        }

        if ($subscription) {
            $user = Auth::user();
            $user->role()->associate(Role::findOrFail(config('quickadmin.default_role_id')));
            $user->role_until = null;
            $user->save();

        }

        return redirect()->route('admin.subscriptions.index');
    }
}
