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
use App\Services\Planning\PlannerWorker;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(GeocodingProviderInterface::class, GeocodingService::class);
        $this->app->bind(RoutingProviderInterface::class, RoutingService::class);
        $this->app->bind(DistanceMatrixProviderInterface::class, DistanceMatrixService::class);
        $this->app->singleton(PlannerWorker::class);
        $this->app->bind(ScheduleOptimizer::class, fn () => new ScheduleOptimizer(
            maxDays: (int) config('planner.max_days'), maxVisits: 12 * (int) config('planner.max_days'),
            // A meal, time to explore and map suggestions are all timed blocks.
            maxBreaksPerDay: 6));
    }

    public function boot(): void
    {
        // Signs of life from the itineraries worker, so a waiting traveller can be told when nothing is running.
        Event::listen(function (Looping $event): void {
            if ($event->connectionName === 'itineraries') {
                app(PlannerWorker::class)->seen();
            }
        });
        Event::listen(fn (WorkerStopping $event) => app(PlannerWorker::class)->gone());
        foreach ([AttractionCategory::class, InterestTag::class, TransportMode::class, TransportRate::class] as $model) {
            Gate::policy($model, CatalogReferencePolicy::class);
        }
    }
}
