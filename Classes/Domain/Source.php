<?php

declare(strict_types=1);

namespace Ps14\Crawler\Domain;

/**
 * What made a URL due: the trigger of a run.
 */
enum Source: string
{
    case Sync = 'sync';
    case Deploy = 'deploy';
    case Flush = 'flush';
    case Change = 'change';
    case Manual = 'manual';
}
