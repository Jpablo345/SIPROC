<?php

use Illuminate\Support\Facades\Route;
use App\Livewire\Publicaciones\IndexPublicaciones;
use App\Livewire\Publicaciones\TiposPublicacion;
use App\Livewire\Publicaciones\ConfigurarCamposTipo;
use App\Livewire\Publicaciones\Journals;
use App\Livewire\Publicaciones\TiposLibro;
use App\Http\Controllers\GoogleAuthController;
use App\Livewire\Administracion\Auditoria;
use App\Livewire\Administracion\GestionUsuarios;
use App\Livewire\Fichas\FichaGrupo;
use App\Livewire\Fichas\FichaInvestigador;
use App\Livewire\Fichas\FichaPublicacion;

Route::redirect('/', '/login');

Route::middleware(['auth', 'verified', 'can:consultar'])->group(function () {
    Route::get('/dashboard', \App\Livewire\Dashboard::class)->name('dashboard');
    Route::view('investigadores', 'investigadores')->name('investigadores');
    // Fichas de solo lectura (investigador, grupo y publicación)
    Route::get('investigadores/{researcher}', FichaInvestigador::class)->whereNumber('researcher')->name('investigadores.show');

    Route::prefix('tipologia')->name('tipologia.')->group(function () {
        Route::prefix('generacion')->name('generacion.')->group(function () {
            Route::view('articulos-cientificos', 'tipologia.generacion.articulos-cientificos')->name('articulos');
            Route::view('libros-investigacion', 'tipologia.generacion.libros-investigacion')->name('libros');
            Route::view('capitulos-libro', 'tipologia.generacion.capitulos-libro')->name('capitulos');
            Route::view('trabajos-eventos', 'tipologia.generacion.trabajos-eventos')->name('trabajos');
            // Pantalla retirada: Registro general cubre todos los tipos. Se conserva para enlaces guardados.
            Route::redirect('otras-publicaciones', '/publicaciones');
        });

        Route::view('desarrollo-tecnologico', 'tipologia.desarrollo-tecnologico')->name('desarrollo');
        Route::view('apropiacion-social', 'tipologia.apropiacion-social')->name('apropiacion');
        Route::view('divulgacion-publica', 'tipologia.divulgacion-publica')->name('divulgacion');
        Route::view('formacion-recurso-humano', 'tipologia.formacion-recurso-humano')->name('formacion');
    });

    Route::prefix('estructura')->name('estructura.')->group(function () {
        Route::view('grupos-investigacion', 'estructura.grupos-investigacion')->name('grupos');
        Route::view('instituciones', 'estructura.instituciones')->name('instituciones');
        Route::get('grupos-investigacion/{group}', FichaGrupo::class)->name('grupos.show');
    });

    Route::prefix('publicaciones')->name('publicaciones.')->group(function () {
        Route::get('/', IndexPublicaciones::class)->name('index');
        Route::get('tipos', TiposPublicacion::class)->name('tipos');
        Route::get('tipos/{type}/campos', ConfigurarCamposTipo::class)->name('tipos.campos');
        Route::get('revistas', Journals::class)->name('journals');
        Route::get('tipos-libro', TiposLibro::class)->name('tipos-libro');
        Route::get('{publication}', FichaPublicacion::class)->whereNumber('publication')->name('show');
    });

    // Solo Administrador
    Route::prefix('administracion')->name('administracion.')->group(function () {
        Route::get('usuarios', GestionUsuarios::class)->middleware('can:gestionar-usuarios')->name('usuarios');
        Route::get('auditoria', Auditoria::class)->middleware('can:ver-auditoria')->name('auditoria');
    });
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');
    // Google OAuth
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');

require __DIR__.'/auth.php';
