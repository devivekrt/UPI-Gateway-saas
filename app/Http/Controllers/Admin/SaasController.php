<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingMoney;
use App\Services\SubscriptionManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SaasController extends Controller
{
    public function plans()
    {
        return view('admin.saas-plans', ['plans' => Plan::with('prices', 'entitlements')->orderBy('sort_order')->get()]);
    }

    public function savePlan(Request $request, ?Plan $plan = null)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'slug' => ['required', 'alpha_dash', 'max:80', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:2000'], 'monthly_price' => ['required', 'string', 'regex:/^(0|[1-9][0-9]{0,12})(?:\.[0-9]{1,2})?$/'],
            'yearly_price' => ['required', 'string', 'regex:/^(0|[1-9][0-9]{0,12})(?:\.[0-9]{1,2})?$/'], 'trial_eligible' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'], 'sort_order' => ['required', 'integer', 'min:0'],
            'monthly_orders' => ['nullable', 'integer', 'min:0'], 'active_accounts' => ['nullable', 'integer', 'min:0'],
            'api_requests_per_minute' => ['required', 'integer', 'min:1', 'max:10000'], 'webhook_history_days' => ['required', 'integer', 'min:1'],
            'analytics' => ['required', 'boolean'], 'sandbox' => ['required', 'boolean'], 'team_members' => ['required', 'integer', 'min:1'],
        ]);
        DB::transaction(function () use ($request, $data, $plan) {
            if ($plan?->exists) {
                $plan = Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            }
            $plan = $plan ?? new Plan;
            $plan->fill(collect($data)->only(['name', 'slug', 'description', 'trial_eligible', 'is_active', 'sort_order'])->all());
            $plan->save();
            foreach (['monthly', 'yearly'] as $interval) {
                $amount = BillingMoney::paise($data[$interval.'_price']);
                $current = $plan->prices()->where('interval', $interval)->where('is_current', true)->first();
                if (! $current || $current->amount_minor !== $amount) {
                    $plan->prices()->where('interval', $interval)->where('is_current', true)->update(['is_current' => false]);
                    $plan->prices()->create(['interval' => $interval, 'amount_minor' => $amount, 'currency' => 'INR', 'is_current' => true]);
                }
            }
            foreach (['monthly_orders', 'active_accounts', 'api_requests_per_minute', 'webhook_history_days', 'analytics', 'sandbox', 'team_members'] as $key) {
                $plan->entitlements()->updateOrCreate(['feature_key' => $key], ['value' => $data[$key] ?? null]);
            }
            $this->audit($request, 'plan_saved', 'plan', $plan->id, ['slug' => $plan->slug]);
        });

        return redirect()->route('admin.saas.plans')->with('status', 'Plan saved.');
    }

    public function togglePlan(Request $request, Plan $plan)
    {
        $plan->update(['is_active' => ! $plan->is_active]);
        $this->audit($request, 'plan_toggled', 'plan', $plan->id, ['active' => $plan->is_active]);

        return back()->with('status', 'Plan status updated.');
    }

    public function subscriptions(Request $request)
    {
        $query = Subscription::with('merchant', 'plan')->latest('id');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('plan_id')) {
            $query->where('plan_id', $request->integer('plan_id'));
        }
        $legacy = User::where('role', 'merchant')->where('approval_status', 'approved')->whereDoesntHave('subscriptions')->orderBy('id')->limit(100)->get();

        return view('admin.saas-subscriptions', ['subscriptions' => $query->paginate(25), 'plans' => Plan::orderBy('sort_order')->get(), 'unbackfilledLegacy' => $legacy]);
    }

    public function subscription(User $merchant)
    {
        abort_if($merchant->isAdmin(), 404);

        return view('admin.saas-subscription', ['merchant' => $merchant, 'subscription' => $merchant->subscriptions()->with('plan', 'events')->latest('id')->first(), 'plans' => Plan::where('is_active', true)->get()]);
    }

    public function changeSubscription(Request $request, User $merchant, SubscriptionManager $manager)
    {
        abort_if($merchant->isAdmin(), 403);
        $data = $request->validate(['action' => ['required', Rule::in(['activate', 'suspend', 'cancel', 'extend', 'plan', 'past_due'])], 'reason' => ['required', 'string', 'min:10', 'max:500'], 'plan_id' => [Rule::requiredIf($request->input('action') === 'plan'), 'nullable', 'exists:plans,id'], 'ends_at' => [Rule::requiredIf(in_array($request->input('action'), ['extend', 'past_due'], true)), 'nullable', 'date', 'after:now']]);
        $plan = isset($data['plan_id']) ? Plan::findOrFail($data['plan_id']) : null;
        $sub = $manager->transition($merchant, $request->user(), $data['action'], $data['reason'], $plan, $data['ends_at'] ?? null);
        $this->audit($request, 'subscription_'.$data['action'], 'subscription', $sub->id, ['merchant_user_id' => $merchant->id, 'reason' => $data['reason']]);

        return back()->with('status', 'Subscription updated.');
    }

    private function audit(Request $request, string $action, string $type, int $id, array $meta): void
    {
        AdminAuditLog::create(['admin_id' => $request->user()->id, 'action' => $action, 'subject_type' => $type, 'subject_id' => $id, 'meta' => $meta, 'ip' => $request->ip()]);
    }
}
