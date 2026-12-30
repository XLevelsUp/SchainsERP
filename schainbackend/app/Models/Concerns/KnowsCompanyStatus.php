<?php

namespace App\Models\Concerns;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sign-in accounts (AuthUser, Admin): the company's status comes with the
 * account's own query, so checking it on every request costs no extra trip
 * to the database.
 */
trait KnowsCompanyStatus
{
    public static function bootKnowsCompanyStatus(): void
    {
        static::addGlobalScope('company_status', function (Builder $query) {
            $table = $query->getModel()->getTable();
            if ($query->getQuery()->columns === null) {
                $query->select("{$table}.*");
            }
            $query->selectSub(
                Company::query()->select('is_active')->whereColumn('companies.id', "{$table}.company_id")->toBase(),
                'company_is_active',
            );
        });
    }

    public function initializeKnowsCompanyStatus(): void
    {
        $this->makeHidden('company_is_active');
        $this->mergeCasts(['company_is_active' => 'boolean']);
    }

    public function hasActiveCompany(): bool
    {
        return (bool) ($this->company_is_active ?? Company::whereKey($this->company_id)->value('is_active'));
    }
}
