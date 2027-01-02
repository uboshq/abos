<?php

declare(strict_types=1);

namespace Tests\Feature\ListAudit;

final class ListAuditShard0Test extends ListAuditWalk
{
    protected function shard(): int
    {
        return 0;
    }

    protected function kinds(): array
    {
        return [['ecommerce', 'DEMOSHOPBD'], ['factory', 'DEMOFACTORY'], ['main', 'DEMOUNIVER']];
    }
}
