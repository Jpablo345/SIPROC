<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Cada pantalla pone su título (#[Title] en el componente): "Iniciar sesión · SIPROC" --}}
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'SIPROC') }}</title>
    <link rel="icon" href="{{ asset('img/logoufps.png') }}?v=1" type="image/png">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=open-sans:400,500,600,700&display=swap" rel="stylesheet" />

    <x-recargar-historial />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

{{--
    Pantallas de acceso (login, registro, recuperar contraseña).
    Siempre en modo claro: el logo a color del manual UFPSO va sobre fondo blanco.
--}}
@php
    $foto = config('siproc.foto_login');
    $hayFoto = $foto && is_file(public_path($foto));
    $cifras = [
        ['valor' => \App\Models\Publication::count(), 'texto' => 'publicaciones'],
        ['valor' => \App\Models\Researcher::count(), 'texto' => 'investigadores'],
        ['valor' => \App\Models\ResearchGroup::count(), 'texto' => 'grupos'],
    ];
@endphp

{{-- data-tema-fijo: el script del tema no aplica el modo oscuro aquí, aunque se llegue sin recargar (wire:navigate). --}}
<body class="bg-white font-sans text-siproc-ink antialiased" data-tema-fijo="claro">
    <script>document.documentElement.classList.remove('dark');</script>
    <div class="grid min-h-screen lg:grid-cols-[1.1fr_1fr]">

        {{--
            Panel institucional, fijo en pantallas grandes: solo se desplaza el formulario.
            Lleva el nombre del sistema; el de la universidad ya lo dice el logo del formulario.
            El manual no permite el logo sobre rojo, por eso aquí no va.
        --}}
        {{-- Fondo: degradado con la escala de rojos del manual (#A51F22 → #801418 → #640611) --}}
        <aside class="relative hidden flex-col overflow-hidden bg-siproc-red-deep p-12 text-white lg:sticky lg:top-0 lg:flex lg:h-screen"
            style="background-image: radial-gradient(130% 90% at 0% 0%, #A51F22 0%, #801418 48%, #640611 100%)">
            {{-- Curvas de nivel (public/img/patron-login.svg) en el rojo secundario del manual, #D72128,
                 como las montañas de Ocaña. La intensidad se ajusta con la clase opacity-*. --}}
            <img src="{{ asset('img/patron-login.svg') }}" alt="" aria-hidden="true"
                class="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-60">
            <div class="relative my-auto max-w-lg">
                @if ($hayFoto)
                    <img src="{{ asset($foto) }}" alt="Campus de la UFPS Seccional Ocaña"
                        class="mb-10 aspect-[16/9] max-h-[40vh] w-full rounded-2xl object-cover shadow-2xl">
                @endif
                {{-- El título de cada pantalla (h1) está en el formulario; aquí va el nombre del sistema --}}
                <p class="font-display text-4xl font-bold leading-tight">Sistema de Producción Científica</p>
                <p class="mt-4 text-lg text-white/80">
                    Registro y seguimiento de artículos, libros, eventos y demás productos de investigación de la Seccional Ocaña.
                </p>
            </div>

            <div class="relative grid grid-cols-3 gap-6 border-t border-white/20 pt-6">
                @foreach ($cifras as $cifra)
                    <div>
                        <p class="font-display text-3xl font-bold">{{ number_format($cifra['valor'], 0, ',', '.') }}</p>
                        <p class="text-sm text-white/70">{{ $cifra['texto'] }}</p>
                    </div>
                @endforeach
            </div>
        </aside>

        {{-- Formulario --}}
        {{-- En celular el contenido empieza arriba, para que el logo quede en el mismo lugar en todas las pantallas --}}
        <main class="flex flex-col items-center justify-start px-6 py-10 sm:px-10 lg:justify-center">
            <div class="w-full max-w-md">
                {{-- Logo oficial a 80 px de alto: el mínimo digital del manual --}}
                @if (request()->routeIs('login'))
                    <img src="{{ asset('img/logo_horizontal_full_color.png') }}"
                        alt="Universidad Francisco de Paula Santander Ocaña" class="h-20 w-auto">
                @else
                    <a href="{{ route('login') }}" wire:navigate class="inline-block" aria-label="Volver a iniciar sesión">
                        <img src="{{ asset('img/logo_horizontal_full_color.png') }}"
                            alt="Universidad Francisco de Paula Santander Ocaña" class="h-20 w-auto">
                    </a>
                @endif

                {{-- Solo en pantallas pequeñas, donde no se ve el panel rojo con el nombre del sistema --}}
                <p class="mt-6 text-sm text-gray-600 lg:hidden">
                    <b class="font-display font-bold text-siproc-ink">SIPROC</b> · Sistema de Producción Científica
                </p>

                <div class="mt-8">
                    {{ $slot }}
                </div>

                @if (config('siproc.correo_soporte'))
                    <p class="mt-10 border-t border-gray-200 pt-4 text-center text-sm text-gray-600">
                        ¿Problemas para entrar? Escribe a
                        <a href="mailto:{{ config('siproc.correo_soporte') }}" class="font-semibold text-siproc-red-dark underline-offset-4 hover:underline">{{ config('siproc.correo_soporte') }}</a>.
                    </p>
                @endif
            </div>
        </main>
    </div>
</body>

</html>
