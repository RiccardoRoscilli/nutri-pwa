<?php

namespace App\Providers;

use App\Domain\Devices\ScaleProviderInterface;
use App\Domain\Devices\WithingsProvider;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ScaleProviderInterface::class, WithingsProvider::class);
    }

    public function boot(): void
    {
        // Il professionista accede solo ai pazienti di cui è titolare (predisposizione multi-studio).
        Gate::define('manage-patient', fn (User $u, Patient $p) => $u->isProfessional() && $p->owner_id === $u->id);
        Gate::define('manage-menus', fn (User $u) => $u->isProfessional());
        // Catalogo menu e alimenti: ogni professionista vede e modifica solo i propri.
        Gate::define('manage-menu', fn (User $u, \App\Models\Menu $m) => $u->isProfessional() && $m->owner_id === $u->id);
        Gate::define('manage-food', fn (User $u, \App\Models\Food $f) => $u->isProfessional() && $f->owner_id === $u->id);
    }
}
