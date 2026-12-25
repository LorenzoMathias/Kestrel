<?php

namespace App\Enums;

enum MonitorStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Failing = 'failing';
}
