<?php

namespace Bytezoro\Notify\Tenancy;

use Bytezoro\Notify\Contracts\TenantResolver;

class NullTenantResolver implements TenantResolver
{
    public function resolveTenantId(): int|string|null
    {
        return null;
    }
}
