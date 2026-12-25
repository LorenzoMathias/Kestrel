<?php

namespace App\Enums;

enum AlertStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
}
