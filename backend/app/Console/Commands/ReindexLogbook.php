<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Logbook\ReindexVault;
use App\Models\Project;
use Illuminate\Console\Command;

class ReindexLogbook extends Command
{
    protected $signature = 'logbook:reindex {project? : Project ID; all projects when omitted}';

    protected $description = 'Sync the Logbook search index with the Markdown files on disk (after editing files outside DevPilot).';

    public function handle(ReindexVault $action): int
    {
        $query = Project::query()->orderBy('id');

        if ($this->argument('project') !== null) {
            $query->whereKey((int) $this->argument('project'));
        }

        $projects = $query->get();

        if ($projects->isEmpty()) {
            $this->warn('No matching project.');

            return self::FAILURE;
        }

        foreach ($projects as $project) {
            $stats = $action->handle($project);
            $this->line(sprintf(
                '#%d %s: %d indexed, %d unchanged, %d removed, %d skipped',
                $project->id, $project->name, $stats['indexed'], $stats['unchanged'], $stats['removed'], $stats['skipped'],
            ));
        }

        return self::SUCCESS;
    }
}
