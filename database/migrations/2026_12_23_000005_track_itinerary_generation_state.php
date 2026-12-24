<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RENAMED = ['running' => 'processing', 'succeeded' => 'completed'];

    public function up(): void
    {
        Schema::table('generation_runs', function (Blueprint $table) {
            $table->string('job_id', 64)->nullable()->after('algorithm_version');
            $table->string('stage', 40)->nullable()->after('status');
            $table->string('failure_reason', 60)->nullable()->after('diagnostics');
            $table->timestamp('queued_at')->nullable()->after('lease_until');
            $table->timestamp('heartbeat_at')->nullable()->after('started_at');
            $table->timestamp('failed_at')->nullable()->after('finished_at');
        });
        Schema::table('generation_runs', fn (Blueprint $table) => $table->string('status', 20)->change());

        // Updates keep updated_at, which the recovery checks read.
        foreach (self::RENAMED as $old => $new) {
            DB::table('generation_runs')->where('status', $old)->update(['status' => $new]);
        }
        DB::table('generation_runs')->whereIn('status', ['failed', 'infeasible'])->orderBy('id')->get(['id', 'status', 'diagnostics', 'finished_at'])->each(function ($run) {
            $diagnostics = json_decode($run->diagnostics ?? '{}', true) ?: [];
            if ($run->status === 'infeasible') {
                $diagnostics['outcome'] = 'infeasible';
            }
            DB::table('generation_runs')->where('id', $run->id)->update(['status' => 'failed', 'failed_at' => $run->finished_at,
                'failure_reason' => $diagnostics['reasons'][0]['code'] ?? 'unknown', 'diagnostics' => json_encode($diagnostics)]);
        });
        DB::table('generation_runs')->where('status', 'queued')->update(['queued_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        DB::table('generation_runs')->where('status', 'failed')->orderBy('id')->get(['id', 'diagnostics'])->each(function ($run) {
            if ((json_decode($run->diagnostics ?? '{}', true)['outcome'] ?? null) === 'infeasible') {
                DB::table('generation_runs')->where('id', $run->id)->update(['status' => 'infeasible']);
            }
        });
        foreach (self::RENAMED + ['failed' => 'cancelled'] as $old => $new) {
            DB::table('generation_runs')->where('status', $new)->update(['status' => $old]);
        }
        Schema::table('generation_runs', fn (Blueprint $table) => $table->enum('status', ['queued', 'running', 'succeeded', 'infeasible', 'failed'])->change());
        Schema::table('generation_runs', fn (Blueprint $table) => $table->dropColumn(['job_id', 'stage', 'failure_reason', 'queued_at', 'heartbeat_at', 'failed_at']));
    }
};
