<?php

namespace Boca\Sms\Console;

use Boca\Sms\Services\Automations;
use Illuminate\Console\Command;

class RunAutomations extends Command
{
    protected $signature = 'sms:run-automations {--loop : Keep running (Ctrl+C to stop)} {--every=60 : Seconds between runs with --loop}';
    protected $description = 'Send automated texts: ready for pickup, not-picked-up reminders and scheduled texts';

    public function handle(Automations $automations): int
    {
        do {
            $r = $automations->run();
            $this->line(sprintf('[%s] ready=%d reminders=%d scheduled=%d skipped=%d%s', now()->format('H:i:s'),
                $r['ready'], $r['reminders'], $r['scheduled'], $r['skipped'], $r['quiet'] ? ' (quiet hours)' : ''));
            if ($this->option('loop')) {
                sleep(max(5, (int) $this->option('every')));
            }
        } while ($this->option('loop'));

        return self::SUCCESS;
    }
}
