<?php declare(strict_types = 1);

namespace App\Traffic;

enum Comparison: string
{
    case PreviousPeriod = 'previous_period';
    case PreviousYear = 'previous_year';
    case None = 'none';
}
