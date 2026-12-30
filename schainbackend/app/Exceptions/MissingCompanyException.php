<?php

namespace App\Exceptions;

use LogicException;

/** A company's data was asked for without saying which company (App\Support\CompanyContext). */
class MissingCompanyException extends LogicException
{
    public function __construct()
    {
        parent::__construct('No company is set. Sign in, or wrap the work in CompanyContext::run($companyId, ...).');
    }
}
