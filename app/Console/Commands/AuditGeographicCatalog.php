<?php

namespace App\Console\Commands;

use App\Services\Geographic\DataQualityAuditService;
use Illuminate\Console\Command;

class AuditGeographicCatalog extends Command
{
    protected $signature = 'catalog:audit
        {--save : Persist a non-destructive audit snapshot record in data_quality_audits}
        {--json : Output full JSON report}
        {--output= : Save JSON report to a local file path}';

    protected $description = 'Audit destination, attraction, and imported place data without making destructive changes';

    public function handle(DataQualityAuditService $auditor): int
    {
        $report = $auditor->run((bool) $this->option('save'));

        if ($path = $this->option('output')) {
            file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $this->info("Audit report written to {$path}");
        }

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->info(sprintf('Geographic Data Quality Audit (%d ms)', $report['duration_ms']));
        $this->table(
            ['Metric', 'Value'],
            collect($report['totals'])->map(fn ($value, $key) => [$key, (string) $value])->values()->all()
        );

        $this->info('Severity Totals: '.collect($report['severity_totals'])->map(fn ($v, $k) => strtoupper($k)."={$v}")->implode(' · '));

        if ($report['issues'] !== []) {
            $this->table(
                ['Severity', 'Code', 'Count', 'Suggested Action'],
                collect($report['issues'])->map(fn ($i) => [
                    strtoupper($i['severity']),
                    $i['code'],
                    (string) $i['count'],
                    $i['suggested_action'],
                ])->all()
            );
        } else {
            $this->info('No data quality issues detected.');
        }

        return self::SUCCESS;
    }
}
