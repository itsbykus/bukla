<?php

namespace App\Tenancy;

use LogicException;

final class CrossTenantWrite extends LogicException
{
    public static function forModel(string $model): self
    {
        return new self("Refusing to write {$model} for a tenant other than the current one.");
    }
}
