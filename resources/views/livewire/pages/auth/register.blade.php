<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Spatie\OneTimePasswords\Enums\ConsumeOneTimePasswordResult;

new #[Layout('layouts.guest')] #[Title('Crear cuenta')]
    class extends Component {
    /** Minutos que dura el código enviado al correo (el paquete trae 2 por defecto, muy poco desde un celular). */
    public const MINUTOS = 10;

    public string $user_type = 'student';
    public string $name = '';
    // En sesión: si la persona recarga la página en el paso del código, sigue en ese paso.
    #[Session]
    public string $email = '';
    public string $code = '';
    public string $password = '';
    public string $password_confirmation = '';

    // Paso del registro: 'form' (datos) u 'otp' (verificación del correo)
    #[Session]
    public string $step = 'form';
    public string $otp = '';
    public string $notice = '';

    #[Locked]
    #[Session]
    public ?int $pendingUserId = null;

    public function mount(): void
    {
        // Un paso guardado en sesión cuyo registro ya no existe (o ya se verificó) vuelve al formulario.
        if ($this->step === 'otp' && ! $this->pendingUser()) {
            $this->backToForm();
        }
    }

    /**
     * Cambia entre estudiante y docente/investigador.
     */
    public function setType(string $type): void
    {
        if (!in_array($type, ['student', 'teacher'], true)) {
            return;
        }

        $this->user_type = $type;
        $this->code = '';
        $this->resetValidation('code');
    }

    /**
     * Handle an incoming registration request.
     */
    public function register(): void
    {
        $isStudent = $this->user_type === 'student';
        $length = $isStudent ? 7 : 5;
        $label = $isStudent ? 'de estudiante' : 'docente';

        $validated = $this->validate([
            'user_type' => ['required', 'in:student,teacher'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'ends_with:@ufpso.edu.co', Rule::unique('users', 'email')->whereNotNull('email_verified_at')],
            'code' => ['required', 'digits:' . $length, Rule::unique('users', 'code')->whereNotNull('email_verified_at')],
            'password' => ['required', 'string', Rules\Password::defaults()],
            // La confirmación se valida en su propio campo para que el error aparezca debajo de él.
            'password_confirmation' => ['required', 'same:password'],
        ], [
            'email.ends_with' => 'Debes usar tu correo institucional (@ufpso.edu.co).',
            'email.unique' => 'Ese correo ya está registrado.',
            'code.required' => "Ingresa el código $label.",
            'code.digits' => "El código $label no es válido.",
            'password_confirmation.required' => 'Repite la contraseña.',
            'password_confirmation.same' => 'Las contraseñas no coinciden.',
            'code.unique' => "Ese código $label ya está registrado.",
        ]);

        // Límite de envíos: 5 registros por IP cada 10 minutos y un código por correo cada minuto.
        $ipKey = $this->registerIpKey();

        if (RateLimiter::tooManyAttempts($ipKey, 5)) {
            $this->addError('email', 'Demasiados intentos de registro. Espera ' . ceil(RateLimiter::availableIn($ipKey) / 60) . ' minutos e inténtalo de nuevo.');

            return;
        }

        $emailKey = $this->resendKey($validated['email']);

        if (RateLimiter::tooManyAttempts($emailKey, 1)) {
            $this->addError('email', 'Espera ' . RateLimiter::availableIn($emailKey) . ' segundos para pedir otro código.');

            return;
        }

        unset($validated['password_confirmation']);
        $validated['password'] = Hash::make($validated['password']);

        try {
            $user = DB::transaction(function () use ($validated) {
                // Un registro sin verificar no bloquea el correo ni el código: se reemplaza.
                User::whereNull('email_verified_at')
                    ->whereNotNull('user_type')
                    ->where(fn($q) => $q->where('email', $validated['email'])->orWhere('code', $validated['code']))
                    ->delete();

                return User::create($validated);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Dos registros simultáneos con el mismo correo/código, o una cuenta antigua sin tipo de usuario.
            $this->addError('email', 'Ese correo o código ya está en uso. Si ya tienes cuenta, inicia sesión.');

            return;
        }

        try {
            $user->sendOneTimePassword(self::MINUTOS);
        } catch (\Throwable $e) {
            report($e);
            $user->delete();
            $this->addError('email', 'No pudimos enviar el código de verificación. Inténtalo de nuevo en unos minutos.');

            return;
        }

        RateLimiter::hit($emailKey, 60);
        RateLimiter::hit($ipKey, 600);

        $this->pendingUserId = $user->id;
        $this->otp = '';
        $this->notice = '';
        $this->step = 'otp';
        $this->dispatch('codigo-enviado');
    }

    /**
     * Verifica el código enviado al correo y completa el registro.
     */
    public function verifyOtp(): void
    {
        $length = (int) config('one-time-passwords.password_length', 6);

        $this->validate([
            'otp' => ['required', 'digits:' . $length],
        ], [
            'otp.required' => 'Escribe el código que te enviamos.',
            'otp.digits' => "El código tiene $length dígitos.",
        ]);

        $user = $this->pendingUser();

        if (!$user) {
            $this->backToForm();

            return;
        }

        $result = $user->consumeOneTimePassword($this->otp);

        if (!$result->isOk()) {
            $this->addError('otp', $this->otpErrorMessage($result));

            return;
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        $user->assignRole($user->user_type === 'student' ? 'Estudiante' : 'Docente');

        event(new Registered($user));

        Auth::login($user);
        session()->regenerate();

        // Registro terminado: el paso guardado en sesión ya no hace falta.
        $this->backToForm();

        $this->redirect(route('dashboard', absolute: false), navigate: false);
    }

    /**
     * Envía un código nuevo (máximo uno por minuto).
     */
    public function resend(): void
    {
        $user = $this->pendingUser();

        if (!$user) {
            $this->backToForm();

            return;
        }

        $key = $this->resendKey($user->email);

        if (RateLimiter::tooManyAttempts($key, 1)) {
            $this->addError('otp', 'Espera ' . RateLimiter::availableIn($key) . ' segundos para pedir otro código.');

            return;
        }

        try {
            $user->sendOneTimePassword(self::MINUTOS);
        } catch (\Throwable $e) {
            report($e);
            $this->addError('otp', 'No pudimos reenviar el código. Inténtalo de nuevo en unos minutos.');

            return;
        }

        RateLimiter::hit($key, 60);

        $this->otp = '';
        $this->resetValidation();
        $this->notice = 'Te enviamos un código nuevo.';
        $this->dispatch('codigo-enviado');
    }

    /**
     * Vuelve al formulario para corregir el correo u otros datos.
     */
    public function backToForm(): void
    {
        $this->step = 'form';
        $this->pendingUserId = null;
        $this->otp = '';
        $this->notice = '';
        $this->resetValidation();
    }

    protected function pendingUser(): ?User
    {
        $user = $this->pendingUserId ? User::find($this->pendingUserId) : null;

        return ($user && !$user->email_verified_at) ? $user : null;
    }

    // Por correo (no por id): al re-registrarse se crea un usuario nuevo y el límite por id se evadía.
    protected function resendKey(string $email): string
    {
        return 'register-otp-resend:' . sha1(strtolower($email));
    }

    protected function registerIpKey(): string
    {
        return 'register-ip:' . request()->ip();
    }

    protected function otpErrorMessage(ConsumeOneTimePasswordResult $result): string
    {
        return match ($result) {
            ConsumeOneTimePasswordResult::OneTimePasswordExpired => 'El código expiró. Solicita uno nuevo.',
            ConsumeOneTimePasswordResult::NoOneTimePasswordsFound => 'No hay un código activo. Solicita uno nuevo.',
            ConsumeOneTimePasswordResult::RateLimitExceeded => 'Demasiados intentos. Espera un momento e inténtalo de nuevo.',
            ConsumeOneTimePasswordResult::DifferentOrigin => 'Escribe el código en el mismo navegador donde te registraste.',
            default => 'El código es incorrecto.',
        };
    }
}; ?>

<div class="w-full">
    @if ($step === 'form')
        <p class="text-sm font-semibold text-gray-600">Paso 1 de 2</p>
        <h1 class="font-display text-2xl font-bold">Crear cuenta</h1>
        <p class="mt-1 text-sm text-gray-600">Regístrate con tu correo institucional. Te enviaremos un código para verificarlo.</p>

        <form wire:submit="register" class="mt-6 space-y-5" novalidate>
            <div class="grid grid-cols-2 gap-1 rounded-xl border border-gray-200 bg-gray-50 p-1" role="group" aria-label="Tipo de cuenta">
                <button type="button" wire:click="setType('student')" aria-pressed="{{ $user_type === 'student' ? 'true' : 'false' }}"
                    class="min-h-11 rounded-lg text-sm font-semibold transition {{ $user_type === 'student' ? 'bg-siproc-red text-white shadow' : 'text-gray-700 hover:bg-white' }}">
                    Estudiante
                </button>
                <button type="button" wire:click="setType('teacher')" aria-pressed="{{ $user_type === 'teacher' ? 'true' : 'false' }}"
                    class="min-h-11 rounded-lg text-sm font-semibold transition {{ $user_type === 'teacher' ? 'bg-siproc-red text-white shadow' : 'text-gray-700 hover:bg-white' }}">
                    Docente / Investigador
                </button>
            </div>

            <div>
                <x-input-label for="name" value="Nombre completo" class="font-semibold text-gray-700" />
                <x-text-input wire:model="name" id="name" class="mt-1 block w-full" type="text" name="name"
                    required autofocus autocomplete="name"
                    :invalid="$errors->has('name')" describedby="name-error" />
                <x-input-error id="name-error" :messages="$errors->get('name')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="email" value="Correo institucional" class="font-semibold text-gray-700" />
                <x-text-input wire:model="email" id="email" class="mt-1 block w-full" type="email" name="email"
                    placeholder="nombre@ufpso.edu.co" required autocomplete="email"
                    :invalid="$errors->has('email')" describedby="email-error" />
                <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="code" :value="$user_type === 'student' ? 'Código estudiantil' : 'Código docente'" class="font-semibold text-gray-700" />
                <x-text-input wire:model="code" id="code" class="mt-1 block w-full" type="text" name="code"
                    inputmode="numeric" pattern="[0-9]*" :maxlength="$user_type === 'student' ? 7 : 5" autocomplete="off"
                    x-on:input="$el.value = $el.value.replace(/\D/g, '')" required
                    :invalid="$errors->has('code')" describedby="code-error" />
                <x-input-error id="code-error" :messages="$errors->get('code')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="password" value="Contraseña" class="font-semibold text-gray-700" />
                <x-password-input wire:model="password" id="password" class="mt-1" name="password"
                    required autocomplete="new-password"
                    :invalid="$errors->has('password')" describedby="password-help password-error" />
                <p id="password-help" class="mt-1 text-xs text-gray-600">Mínimo 8 caracteres.</p>
                <x-input-error id="password-error" :messages="$errors->get('password')" class="mt-1" />
            </div>

            <div>
                <x-input-label for="password_confirmation" value="Confirmar contraseña" class="font-semibold text-gray-700" />
                <x-password-input wire:model="password_confirmation" id="password_confirmation" class="mt-1" name="password_confirmation"
                    required autocomplete="new-password"
                    :invalid="$errors->has('password_confirmation')" describedby="password_confirmation-error" />
                <x-input-error id="password_confirmation-error" :messages="$errors->get('password_confirmation')" class="mt-1" />
            </div>

            <div class="flex flex-col gap-3 pt-2">
                <button type="submit" wire:loading.attr="disabled" wire:target="register" class="btn btn-primary w-full py-3 text-base">
                    <span wire:loading.remove wire:target="register">Crear cuenta</span>
                    <span wire:loading wire:target="register">Enviando código…</span>
                </button>

                <p class="pt-2 text-center text-sm text-gray-600">
                    ¿Ya tienes cuenta?
                    <a class="font-semibold text-siproc-red-dark underline-offset-4 hover:underline" href="{{ route('login') }}" wire:navigate>Inicia sesión</a>
                </p>
            </div>
        </form>
    @else
        <p class="text-sm font-semibold text-gray-600">Paso 2 de 2</p>
        <h1 class="font-display text-2xl font-bold">Verifica tu correo</h1>
        <p class="mt-1 text-sm text-gray-600">
            Te enviamos un código de 6 dígitos a <b class="text-gray-900">{{ $email }}</b>. Escríbelo aquí para terminar el registro.
            Vence en {{ $this::MINUTOS }} minutos. Revisa también la carpeta de spam.
        </p>

        @if ($notice)
            <div role="status" class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ $notice }}</div>
        @endif

        <form wire:submit="verifyOtp" class="mt-6 space-y-5" novalidate
            x-data="{ espera: 60 }" x-init="setInterval(() => { if (espera > 0) espera-- }, 1000)"
            x-on:codigo-enviado.window="espera = 60">
            <div>
                <x-input-label for="otp" value="Código que te enviamos por correo" class="font-semibold text-gray-700" />
                {{-- pl-[0.5em] compensa el espacio que deja el tracking después del último dígito --}}
                <x-text-input wire:model="otp" id="otp" class="mt-1 block w-full pl-[0.5em] text-center text-2xl tracking-[0.5em]"
                    type="text" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6"
                    x-on:input="$el.value = $el.value.replace(/\D/g, '')" x-init="$nextTick(() => $el.focus())" required
                    :invalid="$errors->has('otp')" describedby="otp-error" />
                <x-input-error id="otp-error" :messages="$errors->get('otp')" class="mt-1" />
            </div>

            <div class="flex flex-col gap-3 pt-2">
                <button type="submit" wire:loading.attr="disabled" wire:target="verifyOtp" class="btn btn-primary w-full py-3 text-base">
                    <span wire:loading.remove wire:target="verifyOtp">Verificar y crear cuenta</span>
                    <span wire:loading wire:target="verifyOtp">Verificando…</span>
                </button>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                    <button type="button" wire:click="resend" x-bind:disabled="espera > 0"
                        class="min-h-11 text-sm font-semibold text-siproc-red-dark underline-offset-4 hover:underline disabled:cursor-not-allowed disabled:text-gray-500 disabled:no-underline">
                        <span x-show="espera === 0">Reenviar código</span>
                        <span x-show="espera > 0" x-cloak>Reenviar código en <span x-text="espera"></span> s</span>
                    </button>
                    <button type="button" wire:click="backToForm" class="min-h-11 text-sm font-semibold text-gray-600 hover:text-gray-900">
                        Cambiar correo
                    </button>
                </div>
            </div>
        </form>
    @endif
</div>
