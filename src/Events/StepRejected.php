<?php
declare(strict_types=1);

namespace KycIran\Events;

use KycIran\Models\KycStep;

final class StepRejected
{
    public function __construct(public readonly KycStep $step)
    {
    }
}
