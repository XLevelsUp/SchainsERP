<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** A new row gets the current company, and no row ever changes company. */
trait AssignsCompany
{
    public static function bootAssignsCompany(): void
    {
        static::creating(function ($model) {
            if ($model->company_id === null) {
                $model->company_id = static::companyIsOptional() ? CompanyContext::current() : CompanyContext::id();
            }
        });

        static::updating(function ($model) {
            if ($model->isDirty('company_id')) {
                throw new LogicException(class_basename($model) . ' rows never move to another company.');
            }
        });
    }

    protected static function companyIsOptional(): bool
    {
        return false;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
