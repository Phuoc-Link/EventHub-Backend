<?php

namespace App\Enums;

enum EventStatus: string
{
    case OpenForRegistration = 'mo_dang_ky';
    case ClosedForRegistration = 'dong_dang_ky';
    case Finished = 'da_ket_thuc';
    case Cancelled = 'da_huy';
}
