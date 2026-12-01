<?php

declare(strict_types=1);

namespace Ps14\Crawler\Domain;

enum Status: string
{
    case Idle = 'idle';
    case Running = 'running';
}
