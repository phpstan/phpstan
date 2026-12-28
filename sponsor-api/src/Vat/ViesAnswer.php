<?php declare(strict_types = 1);

namespace App\Vat;

enum ViesAnswer: string
{
    case Registered = 'registered';
    case NotRegistered = 'not-registered';
    case Unavailable = 'unavailable';
}
