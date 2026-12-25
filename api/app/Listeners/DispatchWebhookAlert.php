<?php

namespace App\Listeners;

use App\Events\MonitorChanged;
use App\Jobs\SendWebhookAlertJob;

class DispatchWebhookAlert
{
    public function handle(MonitorChanged $event): void
    {
        if (blank($event->monitor->webhook_url)) {
            return;
        }

        SendWebhookAlertJob::dispatch($event->monitor, $event->snapshot);
    }
}
