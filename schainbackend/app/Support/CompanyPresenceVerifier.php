<?php

namespace App\Support;

use Illuminate\Validation\DatabasePresenceVerifier;

/**
 * Makes every `exists:` and `unique:` rule look only at the current
 * company's rows: another company's id doesn't exist, and its names and
 * phone numbers are free to use here.
 */
class CompanyPresenceVerifier extends DatabasePresenceVerifier
{
    protected function table($table)
    {
        $query = parent::table($table);

        return CompanyContext::covers($table)
            ? $query->where('company_id', CompanyContext::id())
            : $query;
    }
}
