<?php
declare(strict_types=1);

namespace KycIran\Events;

final class LevelChanged
{
    public function __construct(public readonly int $userId, public readonly int $from, public readonly int $to)
    {
    }
}
