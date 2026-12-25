<?php

namespace App\Events;

use App\Models\Monitor;
use App\Models\Snapshot;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MonitorChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Monitor $monitor,
        public readonly Snapshot $snapshot,
    ) {}
}
