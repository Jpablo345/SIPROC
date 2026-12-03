<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::middleware('guest')->group(function () {
    Volt::route('register', 'pages.auth.register')
        ->name('register');

    Volt::route('login', 'pages.auth.login')
        ->name('login');

    Volt::route('forgot-password', 'pages.auth.forgot-password')
        ->name('password.request');

    // La contraseña ahora se restablece con un código por correo. Los enlaces enviados antes llevan a esa pantalla.
    Route::redirect('reset-password/{token}', '/forgot-password')
        ->name('password.reset');
});

// Sin pantallas de verificación por enlace ni de confirmar contraseña: el correo se verifica con un
// código durante el registro, y el modelo User no implementa MustVerifyEmail, así que el middleware
// 'verified' de routes/web.php nunca redirige a una pantalla de verificación.
