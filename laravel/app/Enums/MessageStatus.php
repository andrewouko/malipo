<?php

namespace App\Enums;

enum MessageStatus: string
{
    case Waiting = 'waiting';
    case Done = 'done';
    case NeedsReview = 'needs_review';
}
