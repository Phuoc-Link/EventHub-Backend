<?php

namespace App\Enums;

enum RegistrationStatus: string
{
    case Registered = 'da_dang_ky';
    case Cancelled = 'da_huy_dang_ky';
}
