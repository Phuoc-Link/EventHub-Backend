<?php

namespace App\Enums;

enum ScheduleStatus: string
{
    case OpenForRegistration = 'mo_dang_ky';
    case ClosedForRegistration = 'dong_dang_ky';
    case InProgress = 'dang_dien_ra';
    case Finished = 'da_ket_thuc';
}
