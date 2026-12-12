{{-- Insignia del rol. "Sin rol" es un aviso: esa cuenta no puede usar SIPROC hasta que se le asigne uno. --}}
@props(['role' => null])

@php
    $clase = match ($role) {
        'Administrador' => 'bg-siproc-red text-white',
        'Docente' => 'bg-fac-ing/10 text-fac-ing dark:bg-sky-500/15 dark:text-sky-300',
        null, '' => 'border border-dashed border-fac-edu-dark/60 text-orange-800 dark:border-orange-400/50 dark:text-orange-300',
        default => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold $clase"]) }}>{{ $role ?: 'Sin rol' }}</span>
