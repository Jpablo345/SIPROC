{{--
    Campo de texto. Con :invalid="true" marca el error para la vista (fondo y borde rojos) y para los
    lectores de pantalla (aria-invalid). describedby apunta al id del mensaje de error o de ayuda.
--}}
@props(['disabled' => false, 'invalid' => false, 'describedby' => null])

<input @disabled($disabled)
    @if ($invalid) aria-invalid="true" @endif
    @if ($describedby) aria-describedby="{{ $describedby }}" @endif
    {{ $attributes->merge(['class' => 'field'.($invalid ? ' field-error' : '')]) }}>
