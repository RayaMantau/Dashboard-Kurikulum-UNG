<?php

namespace App\Console\Commands;

use App\Services\Curriculum\MonevReminderService;
use Illuminate\Console\Command;

class SendMonevReminders extends Command
{
    protected $signature = 'curriculum:send-monev-reminders';

    protected $description = 'Kirim pengingat Monev Minor dan Rekonstruksi kurikulum yang jatuh tempo';

    public function handle(MonevReminderService $reminders): int
    {
        $ambiguous = 0;
        $sent = $reminders->send(function (int $count) use (&$ambiguous): void {
            $ambiguous += $count;
        });
        $this->info($sent.' notifikasi Monev dikirim.');
        if ($ambiguous > 0) {
            $this->warn($ambiguous.' pengingat ditahan karena pemetaan notifikasi lama perlu ditinjau.');
        }

        return self::SUCCESS;
    }
}
