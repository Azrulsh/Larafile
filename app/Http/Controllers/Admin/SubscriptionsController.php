<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Role;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Stripe\Exception\ApiErrorException;

class SubscriptionsController extends Controller
{
    private function plans()
    {
        return Role::whereNotIn('id', [
            config('quickadmin.can_see_all_records_role_id'),
            config('quickadmin.default_role_id'),
        ])->where('price', '>', 0)->whereNotNull('stripe_plan_id')->where('stripe_plan_id', '!=', '');
    }

    public function index()
    {
        $this->authorize('plan_access');
        $roles = $this->plans()->orderBy('price')->get();
        $user_role = Auth::user()->role_id;

        return view('admin.subscriptions.index', compact('roles', 'user_role'));
    }

    public function update(Request $request, $id, SubscriptionService $service)
    {
        $this->authorize('plan_access');
        abort_if(Auth::user()->isAdministrator() || $id == config('quickadmin.can_see_all_records_role_id'), 403);
        $plan = $this->plans()->findOrFail($id);
        $request->validate(['stripeToken' => ['required', 'string', 'max:255', 'regex:/^tok_[a-zA-Z0-9_]+$/']]);

        return $this->process(fn () => $service->subscribe(Auth::user(), $plan, $request->input('stripeToken')));
    }

    public function destroy($id, SubscriptionService $service)
    {
        $this->authorize('plan_access');
        abort_if(Auth::user()->isAdministrator() || $id != Auth::user()->role_id, 403);
        $plan = $this->plans()->findOrFail($id);

        return $this->process(fn () => $service->cancel(Auth::user(), $plan));
    }

    private function process(callable $operation)
    {
        try {
            $operation();
        } catch (ApiErrorException $e) {
            return redirect()->back()->withErrors('Stripe could not confirm the request. Check your subscription before retrying.');
        }

        return redirect()->route('admin.subscriptions.index');
    }
}
