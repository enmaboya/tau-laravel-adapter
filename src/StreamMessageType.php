<?php

declare(strict_types=1);

namespace Tau;

enum StreamMessageType: string
{
    case INIT = 'init';
    case RESOLVE = 'resolve';
    case REJECT = 'reject';
    case END = 'end';
}
