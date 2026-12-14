<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Policies\OwnedRecordPolicy;
use App\Policies\PublicationTypePolicy;
use App\Policies\UserPolicy;
use App\Support\DashboardCache;
use App\Models\{
    Publication,
    Event,
    Researcher,
    ResearchGroup,
    Institution,
    Journal,
    PublicationType,
    BookType,
    User
};
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Component;

use function Livewire\on;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([
            Publication::class,
            Event::class,
            Researcher::class,
            ResearchGroup::class,
            Institution::class,
            Journal::class,
            BookType::class
        ] as $model) {
            Gate::policy($model, OwnedRecordPolicy::class);
        }

        Gate::policy(PublicationType::class, PublicationTypePolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        DashboardCache::invalidateOnWrites();

        on('exception', function ($target, $e, $stopPropagation) {
            if ($e instanceof AuthorizationException && $target instanceof Component) {
                $target->dispatch(
                    'permission-denied',
                    message: 'No tienes los permisos suficientes para realizar esta acción.'
                );

                $stopPropagation();
            }
        });
    }
}
