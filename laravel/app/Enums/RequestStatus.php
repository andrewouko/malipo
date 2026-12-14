<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Waiting = 'waiting';
    case Paid = 'paid';
    case Failed = 'failed';
}
