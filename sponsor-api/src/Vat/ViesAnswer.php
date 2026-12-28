<?php declare(strict_types = 1);

namespace App\Vat;

enum ViesAnswer
{
    case Registered;
    case NotRegistered;
    case Unavailable;
}
