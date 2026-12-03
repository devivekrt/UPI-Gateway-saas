<form method="POST" action="{{ $plan ? route('admin.saas.plans.update', $plan) : route('admin.saas.plans.store') }}" class="card editor">
    @csrf
    <fieldset>
        <legend>Plan details</legend>
        <div class="field-grid">
            <label>Name<input class="input" name="name" value="{{ old('name', $plan?->name) }}"></label>
            <label>Slug<input class="input" name="slug" value="{{ old('slug', $plan?->slug) }}"></label>
            <label class="wide">Description<textarea class="input" name="description" rows="2">{{ old('description', $plan?->description) }}</textarea></label>
            <label>Display order<input class="input" type="number" min="0" name="sort_order" value="{{ old('sort_order', $plan?->sort_order) }}"></label>
        </div>
    </fieldset>
    <fieldset>
        <legend>Pricing</legend>
        <div class="field-grid">
            @foreach (['monthly', 'yearly'] as $interval)
                @php $price = $plan?->prices->where('is_current', true)->firstWhere('interval', $interval); @endphp
                <label>{{ ucfirst($interval) }} price (INR)<input class="input" inputmode="decimal" name="{{ $interval }}_price" value="{{ old($interval.'_price', $plan ? \App\Services\Billing\BillingMoney::display($price?->amount_minor ?? 0) : '') }}"></label>
            @endforeach
        </div>
    </fieldset>
    <fieldset>
        <legend>Usage limits</legend>
        <div class="field-grid">
            @foreach ($limits as $key => $label)
                <label>{{ $label }}<input class="input" type="number" name="{{ $key }}" min="{{ in_array($key, ['monthly_orders', 'active_accounts']) ? 0 : 1 }}" value="{{ old($key, $plan?->limit($key)) }}" @if(in_array($key, ['monthly_orders', 'active_accounts'])) placeholder="Unlimited if blank" @endif></label>
            @endforeach
        </div>
    </fieldset>
    <fieldset>
        <legend>Availability and features</legend>
        <div class="field-grid">
            @foreach (['is_active' => 'Active plan', 'trial_eligible' => 'Trial eligible', 'analytics' => 'Analytics', 'sandbox' => 'Sandbox access'] as $key => $label)
                @php $value = old($key, $plan ? (int) (in_array($key, ['trial_eligible', 'is_active']) ? $plan->$key : $plan->limit($key)) : 1); @endphp
                <label>{{ $label }}<select class="input" name="{{ $key }}"><option value="1" @selected((string) $value === '1')>Yes</option><option value="0" @selected((string) $value === '0')>No</option></select></label>
            @endforeach
        </div>
    </fieldset>
    <div class="editor-actions"><a href="{{ route('admin.saas.plans') }}" class="btn btn-secondary">Cancel</a><button class="btn btn-primary">{{ $plan ? 'Save plan' : 'Create plan' }}</button></div>
</form>
