<?php

namespace App\Console\Commands;

use App\Models\AdminActivityLog;
use App\Models\TravelPackage;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Marks every imported travel package as reviewed and publishes it, on the owner's decision. Packages without
 * a day-by-day itinerary are skipped. No reviewer is recorded, because nobody checked each package.
 */
class PublishTravelPackages extends Command
{
    protected $signature = 'catalog:publish-packages
        {--admin= : Email of the administrator the change is logged under; optional when there is only one}
        {--dry-run : Show what would change and write nothing}';

    protected $description = 'Mark all imported travel packages as reviewed and publish them for travellers';

    public function handle(): int
    {
        $admins = User::where('role', 'admin')->where('is_active', true)
            ->when($this->option('admin'), fn ($query, $email) => $query->where('email', $email))->limit(2)->get();
        if ($admins->count() !== 1) {
            $this->error('Name one active administrator with --admin=email.');

            return self::INVALID;
        }
        $hidden = fn () => TravelPackage::where(fn ($query) => $query->where('is_published', false)->orWhere('review_status', '!=', 'reviewed'));
        $skipped = $hidden()->doesntHave('days')->count();
        $packages = $hidden()->has('days')->orderBy('id')->get();
        $this->line($packages->count().' to publish, '.$skipped.' skipped without an itinerary.');
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($packages, $admins) {
            $fields = ['review_status', 'is_published', 'reviewed_at', 'reviewed_by_user_id'];
            foreach ($packages as $package) {
                $before = $package->only($fields);
                $package->forceFill(['review_status' => 'reviewed', 'is_published' => true, 'reviewed_at' => $package->reviewed_at ?? now()])->save();
                AdminActivityLog::create([
                    'admin_user_id' => $admins->first()->id, 'action' => 'travel.package.bulk_published', 'entity_type' => TravelPackage::class, 'entity_id' => $package->id,
                    'description' => 'Bulk published travel package '.$package->name.' without an individual review',
                    'old_values' => $before, 'new_values' => $package->only($fields), 'created_at' => now(),
                ]);
            }
        });
        $this->info(TravelPackage::visible()->count().' packages are now visible to travellers.');

        return self::SUCCESS;
    }
}
