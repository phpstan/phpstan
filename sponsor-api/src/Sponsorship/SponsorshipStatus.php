<?php declare(strict_types = 1);

namespace App\Sponsorship;

enum SponsorshipStatus: string
{
    /** The form was submitted and the first payment has not arrived. */
    case Started = 'started';
    case Active = 'active';
    /** A renewal payment failed. */
    case Overdue = 'overdue';
    /** Runs until the end of the paid period. */
    case Cancelled = 'cancelled';
    case Ended = 'ended';
    /** The first payment was never completed. */
    case Abandoned = 'abandoned';
}
