<?php

namespace App\Providers;

use App\Algorithms\ScheduleOptimizer;
use App\Contracts\Geographic\DistanceMatrixProviderInterface;
use App\Contracts\Geographic\GeocodingProviderInterface;
use App\Contracts\Geographic\RoutingProviderInterface;
use App\Models\AttractionCategory;
use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Models\TransportRate;
use App\Policies\CatalogReferencePolicy;
use App\Services\Geographic\DistanceMatrixService;
use App\Services\Geographic\GeocodingService;
use App\Services\Geographic\RoutingService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(GeocodingProviderInterface::class, GeocodingService::class);
        $this->app->bind(RoutingProviderInterface::class, RoutingService::class);
        $this->app->bind(DistanceMatrixProviderInterface::class, DistanceMatrixService::class);
        $this->app->bind(ScheduleOptimizer::class, fn () => new ScheduleOptimizer(
            maxDays: (int) config('planner.max_days'), maxVisits: 12 * (int) config('planner.max_days')));
    }

    public function boot(): void
    {
        foreach ([AttractionCategory::class, InterestTag::class, TransportMode::class, TransportRate::class] as $model) {
            Gate::policy($model, CatalogReferencePolicy::class);
        }
    }
}
