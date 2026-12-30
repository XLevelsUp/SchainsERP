<?php

namespace App\Support;

/** The master console's tokens: `masters` provider, `master` scope (see AdminAccess for the pattern). */
final class MasterAccess
{
    public const SCOPE = 'master';

    public const TOKEN_NAME = 'master_token';
}
