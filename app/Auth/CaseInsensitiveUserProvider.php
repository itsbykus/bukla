<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;

/**
 * E-mails are stored lowercase (User::email mutator), so look-ups lowercase the typed
 * address too. Covers sign-in, MFA checks and password resets, which all use this method.
 */
class CaseInsensitiveUserProvider extends EloquentUserProvider
{
    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        if (isset($credentials['email']) && is_string($credentials['email'])) {
            $credentials['email'] = Str::lower(trim($credentials['email']));
        }

        return parent::retrieveByCredentials($credentials);
    }
}
