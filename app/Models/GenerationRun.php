<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One request to generate an itinerary: queued → processing → completed, failed or cancelled. */
class GenerationRun extends Model
{
    public const QUEUED = 'queued';

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /** States that still expect work. The other three are final. */
    public const PENDING = [self::QUEUED, self::PROCESSING];

    /** Names of the steps the planner reports while it works. */
    public const STAGES = [
        'planning_routes' => 'Planning routes',
        'selecting_activities' => 'Selecting activities',
        'scheduling' => 'Scheduling the itinerary',
        'validating' => 'Checking the plan',
        'saving' => 'Saving the itinerary',
    ];

    protected $guarded = ['id'];

    public function isPending(): bool
    {
        return in_array($this->status, self::PENDING, true);
    }

    /** The planner finished, but no plan can meet the trip's limits. */
    public function isInfeasible(): bool
    {
        return $this->status === self::FAILED && ($this->diagnostics['outcome'] ?? null) === 'infeasible';
    }

    public function stageLabel(): ?string
    {
        return self::STAGES[$this->stage ?? ''] ?? null;
    }

    protected function casts(): array
    {
        return [
            'input_revision' => 'integer',
            'input_snapshot' => 'array',
            'diagnostics' => 'array',
            'attempts' => 'integer',
            'lease_until' => 'datetime',
            'queued_at' => 'datetime',
            'started_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'finished_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
