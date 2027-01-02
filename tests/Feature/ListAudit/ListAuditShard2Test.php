<?php

declare(strict_types=1);

namespace Tests\Feature\ListAudit;

final class ListAuditShard2Test extends ListAuditWalk
{
    protected function shard(): int
    {
        return 2;
    }

    protected function kinds(): array
    {
        return [['service', 'DEMOSERVICE'], ['depot', 'DEMOFMCG'], ['supershop', 'DEMOSUPER']];
    }
}
