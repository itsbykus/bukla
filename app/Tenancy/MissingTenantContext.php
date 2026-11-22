<?php

namespace App\Tenancy;

use LogicException;

final class MissingTenantContext extends LogicException
{
    public static function forModel(string $model): self
    {
        return new self("No current tenant while creating {$model}.");
    }
}
