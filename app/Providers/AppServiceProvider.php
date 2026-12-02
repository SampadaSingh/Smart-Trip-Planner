<?php

namespace App\Providers;

use App\Models\AttractionCategory;
use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Models\TransportRate;
use App\Policies\CatalogReferencePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        foreach ([AttractionCategory::class, InterestTag::class, TransportMode::class, TransportRate::class] as $model) {
            Gate::policy($model, CatalogReferencePolicy::class);
        }
    }
}
