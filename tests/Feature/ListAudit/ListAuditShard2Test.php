<?php

declare(strict_types=1);

namespace Tests\Feature\ListAudit;

final class ListAuditShard2Test extends ListAuditWalk
{
    protected function shard(): int
    {
        return 2;
    }
}
