@props(['value'])
<span class="billing-state" data-state="{{ $value }}">{{ match ($value) {
    'trialing' => 'On trial',
    'legacy_grandfathered' => 'Legacy access',
    'requires_review' => 'Needs review',
    default => ucfirst(str_replace('_', ' ', $value)),
} }}</span>
