<?php

namespace App\Services;

use App\Models\User;
use App\Payment;
use App\Role;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\StripeClient;
use Stripe\Subscription;

class SubscriptionService
{
    private function client(): StripeClient
    {
        $secret = config('services.stripe.secret');
        if (!$secret) {
            throw ValidationException::withMessages(['subscription' => 'Subscriptions are currently unavailable.']);
        }

        return new StripeClient(['api_key' => $secret, 'stripe_version' => '2024-06-20']);
    }

    private function verify(bool $valid): void
    {
        if (!$valid) {
            throw ValidationException::withMessages(['subscription' => 'Could not confirm this subscription. Please check your billing details.']);
        }
    }

    private function current(StripeClient $stripe, User $user): ?Subscription
    {
        $list = $stripe->subscriptions->all([
            'customer' => $user->stripe_customer_id, 'limit' => 2,
            'expand' => ['data.latest_invoice'],
        ]);
        $this->verify(!$list->has_more && count($list->data) <= 1);
        $subscription = $list->data[0] ?? null;
        if ($subscription) {
            $this->verify($subscription->customer === $user->stripe_customer_id
                && count($subscription->items->data) === 1
                && !$subscription->items->has_more);
            $owner = $subscription->metadata->larafile_user_id ?? null;
            // Legacy subscriptions had no metadata. Require the locally assigned plan.
            $this->verify($owner === null
                ? $subscription->items->data[0]->price->id === $user->role->stripe_plan_id
                : (string) $owner === (string) $user->id);
        }

        return $subscription;
    }

    public function subscribe(User $actor, Role $plan, string $token): void
    {
        $stripe = $this->client();
        DB::transaction(function () use ($stripe, $actor, $plan, $token) {
            // Serialize checkout and cancellation for this account.
            $user = User::lockForUpdate()->findOrFail($actor->id);
            $this->verify(!$user->isAdministrator() && $user->role_id !== $plan->id);
            $price = $stripe->prices->retrieve($plan->stripe_plan_id);
            $this->verify($price->id === $plan->stripe_plan_id && $price->active && $price->currency === 'usd'
                && ($price->recurring->interval ?? null) === 'month' && $price->recurring->interval_count === 1
                && $price->unit_amount === (int) round($plan->price * 100));

            if (!$user->stripe_customer_id) {
                $customer = $stripe->customers->create([
                    'email' => $user->email, 'metadata' => ['user_id' => $user->id],
                ], ['idempotency_key' => 'larafile-customer-'.$user->id]);
                $user->stripe_customer_id = $customer->id;
            }
            $current = $this->current($stripe, $user);
            if ($current && $current->items->data[0]->price->id === $price->id) {
                // Recover a successful Stripe operation after a local rollback.
                $subscription = $current;
            } else {
                $key = hash('sha256', $user->id.'|'.$price->id.'|'.$token);
                $source = $stripe->customers->createSource($user->stripe_customer_id,
                    ['source' => $token], ['idempotency_key' => 'source-'.$key]);
                $params = [
                    'default_source' => $source->id,
                    'payment_behavior' => 'error_if_incomplete',
                    'metadata' => ['larafile_user_id' => $user->id],
                    'items' => [['price' => $price->id, 'quantity' => 1]],
                    'expand' => ['latest_invoice'],
                ];
                $options = ['idempotency_key' => 'subscription-'.$key];
                if ($current) {
                    $params['items'][0]['id'] = $current->items->data[0]->id;
                    $params['proration_behavior'] = 'always_invoice';
                    $subscription = $stripe->subscriptions->update($current->id, $params, $options);
                } else {
                    $params['customer'] = $user->stripe_customer_id;
                    $subscription = $stripe->subscriptions->create($params, $options);
                }
            }

            $invoice = $subscription->latest_invoice;
            $this->verify($subscription->status === 'active'
                && (!$current || $current->id === $subscription->id)
                && $subscription->customer === $user->stripe_customer_id
                && $subscription->items->data[0]->price->id === $price->id
                && $subscription->current_period_end > time()
                && !empty($invoice->id) && $invoice->status === 'paid'
                && $invoice->subscription === $subscription->id
                && $invoice->customer === $user->stripe_customer_id
                && $invoice->currency === 'usd' && is_int($invoice->amount_paid) && $invoice->amount_paid >= 0);

            $this->verify(!Payment::where('stripe_invoice_id', $invoice->id)->exists());
            $payment = new Payment([
                'user_id' => $user->id, 'role_id' => $plan->id,
                'payment_amount' => $invoice->amount_paid / 100,
            ]);
            $payment->stripe_invoice_id = $invoice->id;
            $payment->save();
            $user->role()->associate($plan);
            $user->role_until = Carbon::createFromTimestamp($subscription->current_period_end, config('app.timezone'));
            $user->save();
        });
    }

    public function cancel(User $actor, Role $plan): void
    {
        $stripe = $this->client();
        DB::transaction(function () use ($stripe, $actor, $plan) {
            $user = User::lockForUpdate()->findOrFail($actor->id);
            $this->verify($user->role_id === $plan->id && !empty($user->stripe_customer_id));
            $default = Role::findOrFail(config('quickadmin.default_role_id'));
            $current = $this->current($stripe, $user);
            $this->verify($current && $current->items->data[0]->price->id === $plan->stripe_plan_id);
            $result = $stripe->subscriptions->cancel($current->id);
            $this->verify($result->id === $current->id && $result->status === 'canceled'
                && $result->customer === $user->stripe_customer_id);

            $user->role()->associate($default);
            $user->role_until = null;
            $user->save();
        });
    }
}
