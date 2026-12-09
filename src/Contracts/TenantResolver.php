<?php

namespace Bytezoro\Notify\Contracts;

interface TenantResolver
{
    public function resolveTenantId(): int|string|null;
}
