@props(['status'])

@if ($status)
    <div role="status" {{ $attributes->merge(['class' => 'rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300']) }}>
        {{ $status }}
    </div>
@endif
