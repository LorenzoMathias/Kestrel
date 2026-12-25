<?php

namespace App\Enums;

enum AlertChannel: string
{
    case Webhook = 'webhook';
    case Email = 'email';
}
