<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Company;
use App\Services\CompanySetupService;
use App\Services\SystemLogService;
use App\Support\AdminPasswordPolicy;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Master console — Companies (agreed 2026-12-30): add a company with its
 * admin, edit it, switch it on or off, and change its admin's sign-in.
 *
 * It shows nothing from inside a company (no users, gold or cash). There is
 * no delete: a company's entries hang off it, so it is switched off instead.
 */
class CompanyController extends Controller
{
    private static function present(Company $company): array
    {
        $admin = $company->admin;

        return [
            ...$company->summary(),
            'phone_no' => $company->phone_no,
            'address' => $company->address,
            'is_active' => $company->is_active,
            'created_at' => $company->created_at?->toIso8601String(),
            'admin' => $admin ? [
                'id' => $admin->id,
                'name' => $admin->name,
                'user_name' => $admin->user_name,
                'is_active' => $admin->is_active,
                'last_login_at' => $admin->last_login_at?->toIso8601String(),
            ] : null,
        ];
    }

    private static function saved(Request $request, Company $company, string $action, string $message, int $status = 200): JsonResponse
    {
        $master = $request->user();
        SystemLogService::log(
            'MASTER',
            $action,
            null,
            $company->id,
            'companies',
            "Master {$master->name}: {$message} ({$company->name})",
            $request->except(array_keys($request->allFiles())),
            masterId: $master->id,
        );

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => self::present($company->fresh('admin')),
        ], $status);
    }

    /** Trims the text fields; codes are kept in capitals. */
    private static function tidy(Request $request): void
    {
        foreach (['name', 'code', 'phone_no', 'address', 'admin_name', 'admin_user_name'] as $field) {
            if (is_string($request->input($field))) {
                $value = trim($request->input($field));
                $request->merge([$field => $field === 'code' ? strtoupper($value) : ($value === '' ? null : $value)]);
            }
        }
    }

    private static function companyRules(?Company $company = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('companies', 'name')->ignore($company?->id)],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('companies', 'code')->ignore($company?->id)],
            'phone_no' => ['nullable', 'regex:/^[0-9]{10}$/'],
            'address' => ['nullable', 'string', 'max:400'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_logo' => ['sometimes', 'boolean'],
        ];
    }

    private static function messages(): array
    {
        return [
            'code.regex' => 'The code may only have letters, digits, - and _.',
            'phone_no.regex' => 'Phone number must be exactly 10 digits.',
            'admin_special_password.different' => 'The special password must be different from the login password.',
        ];
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Companies retrieved.',
            'data' => Company::with('admin')->orderBy('id')->get()->map(fn (Company $c) => self::present($c))->all(),
        ]);
    }

    public function store(Request $request, CompanySetupService $setup): JsonResponse
    {
        self::tidy($request);
        $data = $request->validate([
            ...self::companyRules(),
            'copy_from' => ['required', 'integer', Rule::exists('companies', 'id')],
            'admin_name' => ['required', 'string', 'max:100'],
            'admin_user_name' => ['required', 'string', 'max:50', Rule::unique('admins', 'user_name')],
            'admin_password' => AdminPasswordPolicy::passwordRules(),
            'admin_special_password' => [...AdminPasswordPolicy::specialPasswordRules(), 'different:admin_password'],
        ], self::messages());

        $logo = $request->hasFile('logo') ? $request->file('logo')->store('company_logos', 'public') : null;

        try {
            $company = DB::transaction(function () use ($data, $logo, $setup) {
                $company = Company::create([
                    'name' => $data['name'],
                    'code' => $data['code'],
                    'phone_no' => $data['phone_no'] ?? null,
                    'address' => $data['address'] ?? null,
                    'logo' => $logo,
                    'is_active' => true,
                ]);
                $setup->copy(Company::findOrFail($data['copy_from']), $company);
                self::createAdmin($company, $data['admin_name'], $data['admin_user_name'], $data['admin_password'], $data['admin_special_password']);

                return $company;
            });
        } catch (\Throwable $e) {
            if ($logo) {
                Storage::disk('public')->delete($logo);
            }
            throw $e;
        }

        return self::saved($request, $company, 'COMPANY_CREATE', 'Company created.', 201);
    }

    public function update(Request $request, int $company): JsonResponse
    {
        $company = Company::findOrFail($company);
        self::tidy($request);
        $data = $request->validate(self::companyRules($company), self::messages());

        $oldLogo = $company->logo;
        $newLogo = $oldLogo;
        if ($request->hasFile('logo')) {
            $newLogo = $request->file('logo')->store('company_logos', 'public');
        } elseif ($request->boolean('remove_logo')) {
            $newLogo = null;
        }

        $company->update([
            'name' => $data['name'],
            'code' => $data['code'],
            'phone_no' => $data['phone_no'] ?? null,
            'address' => $data['address'] ?? null,
            'logo' => $newLogo,
        ]);
        if ($oldLogo && $oldLogo !== $newLogo) {
            Storage::disk('public')->delete($oldLogo);
        }

        return self::saved($request, $company, 'COMPANY_UPDATE', 'Company saved.');
    }

    /** Off locks out the company's users and its admin; needs the master's own password. */
    public function status(Request $request, int $company): JsonResponse
    {
        $company = Company::findOrFail($company);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $company->update(['is_active' => $data['is_active']]);

        return self::saved($request, $company, 'COMPANY_STATUS_CHANGE', $data['is_active'] ? 'Company switched on.' : 'Company switched off.');
    }

    /**
     * The company's one admin: created if it has none, otherwise edited. An
     * empty password keeps the current one; a new one ends the admin's open
     * sessions. Needs the master's own password.
     */
    public function admin(Request $request, int $company): JsonResponse
    {
        $company = Company::with('admin')->findOrFail($company);
        $admin = $company->admin;
        self::tidy($request);

        $optional = fn (array $rules) => $admin ? ['nullable', ...array_slice($rules, 1)] : $rules;
        $data = $request->validate([
            'admin_name' => ['required', 'string', 'max:100'],
            'admin_user_name' => ['required', 'string', 'max:50', Rule::unique('admins', 'user_name')->ignore($admin?->id)],
            'admin_is_active' => ['sometimes', 'boolean'],
            'admin_password' => $optional(AdminPasswordPolicy::passwordRules()),
            'admin_special_password' => [...$optional(AdminPasswordPolicy::specialPasswordRules()), 'different:admin_password'],
        ], self::messages());

        if (!$admin) {
            self::createAdmin($company, $data['admin_name'], $data['admin_user_name'], $data['admin_password'], $data['admin_special_password']);

            return self::saved($request, $company, 'COMPANY_ADMIN_CREATE', 'Admin created.');
        }

        // Only one of the two may be new, so it's checked against the saved other.
        $password = $data['admin_password'] ?? null;
        $special = $data['admin_special_password'] ?? null;
        if ($password && !$special && AdminPasswordPolicy::checkSpecialPassword($admin, $password)) {
            throw ValidationException::withMessages(['admin_password' => 'The login password must be different from the special password.']);
        }
        if ($special && !$password && AdminPasswordPolicy::checkPassword($admin, $special)) {
            throw ValidationException::withMessages(['admin_special_password' => 'The special password must be different from the login password.']);
        }

        DB::transaction(function () use ($admin, $data, $password, $special) {
            $admin->update([
                'name' => $data['admin_name'],
                'user_name' => $data['admin_user_name'],
                'is_active' => $data['admin_is_active'] ?? $admin->is_active,
            ]);
            if ($password) {
                AdminPasswordPolicy::setPassword($admin, $password);
                $admin->tokens()->update(['revoked' => true]);
            }
            if ($special) {
                AdminPasswordPolicy::setSpecialPassword($admin, $special);
            }
        });

        return self::saved($request, $company, 'COMPANY_ADMIN_UPDATE', 'Admin saved.');
    }

    private static function createAdmin(Company $company, string $name, string $userName, string $password, string $special): Admin
    {
        return CompanyContext::run($company->id, fn () => Admin::create([
            'name' => $name,
            'user_name' => $userName,
            'password_hash' => Hash::make($password),
            'special_password_hash' => Hash::make($special),
            'is_active' => true,
            'password_changed_at' => now(),
            'special_password_changed_at' => now(),
        ]));
    }
}
