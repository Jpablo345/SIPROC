<?php

namespace App\Http\Middleware;

use App\Livewire\Actions\Logout;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra la sesión de una cuenta que el administrador desactivó mientras estaba en uso.
 */
class EnsureAccountIsActive
{
    public function __construct(private readonly Logout $logout) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isDeactivated()) {
            ($this->logout)();

            return redirect()->route('login')->withErrors(['email' => trans('auth.deactivated')]);
        }

        return $next($request);
    }
}
