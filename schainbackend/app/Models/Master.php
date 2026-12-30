<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * A master console account (2026-12-30): the team that builds and runs the
 * system. It adds companies and their admins, and belongs to no company, so
 * it can't read any company's users, gold or cash. Created with
 * `php artisan master:create`.
 */
class Master extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'masters';

    protected $fillable = ['name', 'user_name', 'password_hash', 'is_active', 'last_login_at', 'password_changed_at'];

    protected $hidden = ['password_hash', 'remember_token'];

    protected $casts = [
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
        'password_changed_at' => 'datetime',
    ];

    public function getAuthPassword()
    {
        return $this->password_hash;
    }
}
