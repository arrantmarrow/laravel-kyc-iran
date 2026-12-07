<?php
declare(strict_types=1);

namespace KycIran\Services;

use KycIran\Models\KycAudit;

final class Audit
{
    public function record(string $action, ?int $userId = null, ?string $step = null, ?int $actorId = null, array $meta = []): void
    {
        KycAudit::create([
            'actor_id' => $actorId, 'action' => $action, 'user_id' => $userId, 'step' => $step,
            'ip' => app()->bound('request') ? request()->ip() : null, 'meta' => $meta ?: null,
        ]);
    }
}
