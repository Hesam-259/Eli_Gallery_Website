<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Runs the database queue worker once until the queue is empty.
 *
 * A non-blocking flock() on storage/framework/queue-worker.lock guarantees that
 * overlapping cron executions on shared hosting never run two workers at once.
 * This is meant to be called by cron/scheduler every minute, not as a daemon.
 */
class EliQueueWorkCommand extends Command
{
    protected $signature = 'eli:queue-work {--max-jobs=0 : Stop after this many jobs (0 = until queue empty)}';

    protected $description = 'Run the database queue worker once under a file lock (shared hosting cron)';

    public function handle(): int
    {
        $lockPath = storage_path('framework/queue-worker.lock');
        if (! is_dir(dirname($lockPath))) {
            @mkdir(dirname($lockPath), 0775, true);
        }
        $handle = @fopen($lockPath, 'c');
        if (! $handle) {
            $this->error('Could not open queue lock file: '.$lockPath);

            return self::FAILURE;
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            $this->info('Another queue worker is already running; skipping.');

            return self::SUCCESS;
        }

        try {
            $options = [
                'connection' => 'database',
                '--stop-when-empty' => true,
                '--tries' => 3,
                '--timeout' => 120,
                '--sleep' => 1,
            ];
            $maxJobs = (int) $this->option('max-jobs');
            if ($maxJobs > 0) {
                $options['--max-jobs'] = $maxJobs;
            }
            $exit = Artisan::call('queue:work', $options);
            $output = trim(Artisan::output());
            if ($output !== '') {
                $this->line($output);
            }

            return $exit === 0 ? self::SUCCESS : self::FAILURE;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
