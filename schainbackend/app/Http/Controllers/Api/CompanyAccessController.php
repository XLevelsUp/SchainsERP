<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * The company group's password check (agreed 2026-12-02), for its pages
 * that load nothing yet (Customers, Employees, Retailers, Customer FITEM).
 * The password itself is checked by the route's middleware: company.password
 * in the app, special.password in the console. Pages that load data send
 * the password with each load instead.
 */
class CompanyAccessController extends Controller
{
    public function verify(): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Special password accepted.', 'data' => null], 200);
    }
}
