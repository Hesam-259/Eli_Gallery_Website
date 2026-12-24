<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class EliCacheCommand extends Command
{
    protected $signature = 'eli:cache';

    protected $description = 'Rebuild configuration, route and view caches for Eli Gallery';

    public function handle(): int
    {
        $ok = true;
        foreach (['config:cache', 'route:cache', 'view:cache'] as $command) {
            try {
                $exit = Artisan::call($command);
                $this->line('> '.$command.': '.trim(Artisan::output()));
                if ($exit !== 0) {
                    $ok = false;
                }
            } catch (\Throwable $e) {
                $ok = false;
                $this->error($command.' failed: '.$e->getMessage());
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
