<?php

namespace App\Enums;

enum CrashReportActionType: string
{
    case MERGE = 'merge';
    case SPLIT = 'split';
}
