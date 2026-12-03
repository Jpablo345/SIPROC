{{--
    Mensajes de error de un campo. Se anuncian a los lectores de pantalla (role="alert") y se ocultan
    mientras el formulario se vuelve a enviar, para que no quede a la vista un error que quizá ya se corrigió.
    Pásale un id (por ejemplo id="email-error") y úsalo en describedby del campo.
--}}
@props(['messages'])

@if ($messages)
    <ul role="alert" wire:loading.remove {{ $attributes->merge(['class' => 'text-sm text-red-700 dark:text-red-400 space-y-1']) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
