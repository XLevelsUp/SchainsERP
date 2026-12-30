<?php

namespace App\Models\Concerns;

use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * A company's rows only: every query of the model is limited to the current
 * company (App\Support\CompanyContext), and throws when there is none.
 */
trait BelongsToCompany
{
    use AssignsCompany;

    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query) {
            $query->where($query->getModel()->getTable() . '.company_id', CompanyContext::id());
        });
    }
}
