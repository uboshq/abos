<?php

declare(strict_types=1);

namespace Tests\Feature\ListAudit;

final class ListAuditShard1Test extends ListAuditWalk
{
    protected function shard(): int
    {
        return 1;
    }

    protected function kinds(): array
    {
        return [['salon', 'DEMOPARLOUR'], ['restaurant', 'DEMOREST'], ['pharmacy', 'DEMOPHAR']];
    }
}
