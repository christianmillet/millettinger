<?php

namespace App\Enums;

/** Where a batch of photos is: still coming in and being looked at, ready for its owner to go over, or in the album. */
enum BatchStatus: string
{
    case Open = 'open';
    case Ready = 'ready';
    case Published = 'published';
}
