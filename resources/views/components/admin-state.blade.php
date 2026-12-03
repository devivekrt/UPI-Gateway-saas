@props(['value'])
<span class="admin-state" data-state="{{ $value }}">{{ ucfirst(str_replace('_', ' ', $value)) }}</span>
