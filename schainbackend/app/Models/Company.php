<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A company using the system (2026-12-30), e.g. NIHAA JEWELS. Its users,
 * roles, items and entries carry its id and are only ever seen by its own
 * accounts. Managed in the master console (/master).
 */
class Company extends Model
{
    protected $fillable = ['name', 'code', 'phone_no', 'address', 'logo', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** One admin per company. */
    public function admin(): HasOne
    {
        return $this->hasOne(Admin::class);
    }

    public function logoUrl(): ?string
    {
        return $this->logo ? asset('storage/' . $this->logo) : null;
    }

    /** What the app and the admin console know about their company. */
    public function summary(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'code' => $this->code, 'logo_url' => $this->logoUrl()];
    }
}
