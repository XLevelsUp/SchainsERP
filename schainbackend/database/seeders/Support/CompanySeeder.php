<?php

namespace Database\Seeders\Support;

use App\Models\Company;
use App\Support\CompanyContext;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * A seeder that fills one company: SEED_COMPANY's code, e.g.
 * `SEED_COMPANY=NIHAA php artisan db:seed --class=ItemSeeder`, or the first
 * company when it isn't set.
 */
abstract class CompanySeeder extends Seeder
{
    public function __invoke(array $parameters = [])
    {
        if (CompanyContext::current() !== null) {
            return parent::__invoke($parameters);
        }

        $code = getenv('SEED_COMPANY') ?: null;
        $id = Company::when($code, fn ($q) => $q->where('code', strtoupper($code)))->orderBy('id')->value('id')
            ?? throw new RuntimeException("No company has the code {$code}.");

        return CompanyContext::run((int) $id, fn () => parent::__invoke($parameters));
    }
}
