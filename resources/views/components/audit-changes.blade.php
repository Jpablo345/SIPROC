{{-- Cambios de un movimiento de auditoría (App\Support\Audit\AuditEntry): antes → después, o los datos de un alta o un borrado. --}}
@props(['entry'])

@if ($entry->note)
    <p class="max-w-prose text-slate-500">{{ $entry->note }}</p>
@elseif ($entry->action === 'U')
    <dl class="space-y-2">
        @foreach ($entry->changes as $change)
            <div class="grid gap-x-3 gap-y-1 sm:grid-cols-[8rem_1fr]">
                <dt class="text-slate-500">{{ $change['label'] }}</dt>
                <dd class="min-w-0 break-words leading-relaxed">
                    <del class="rounded bg-siproc-rose px-1.5 py-0.5 text-siproc-red-dark decoration-siproc-red/60 [box-decoration-break:clone]">{{ $change['before'] ?? 'vacío' }}</del>
                    <x-icon name="arrow-right" class="mx-1 inline h-3.5 w-3.5 text-gray-400" />
                    <ins class="rounded bg-emerald-50 px-1.5 py-0.5 text-emerald-800 no-underline [box-decoration-break:clone] dark:bg-emerald-500/15 dark:text-emerald-300">{{ $change['after'] ?? 'vacío' }}</ins>
                </dd>
            </div>
        @endforeach
    </dl>
@elseif ($entry->changes !== [])
    <details class="group">
        <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 rounded font-semibold text-slate-600 hover:text-siproc-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-siproc-red">
            <x-icon name="chevron-down" class="h-3.5 w-3.5 transition-transform group-open:rotate-180" />
            {{ $entry->action === 'D' ? 'Datos que tenía' : 'Datos iniciales' }}
        </summary>
        <dl class="mt-2 space-y-1.5">
            @foreach ($entry->changes as $change)
                <div class="grid gap-x-3 sm:grid-cols-[8rem_1fr]">
                    <dt class="text-slate-500">{{ $change['label'] }}</dt>
                    <dd class="min-w-0 break-words text-slate-700">{{ $change['before'] ?? $change['after'] }}</dd>
                </div>
            @endforeach
        </dl>
    </details>
@endif
