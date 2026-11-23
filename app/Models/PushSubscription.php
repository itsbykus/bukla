<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A browser (or installed panel app) that accepts Web Push for a user. Not tenant data: it follows the user. */
class PushSubscription extends Model
{
    protected $fillable = ['user_id', 'endpoint', 'public_key', 'auth_token'];
}
