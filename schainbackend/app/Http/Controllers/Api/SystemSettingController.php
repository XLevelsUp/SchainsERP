<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SystemSetting;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class SystemSettingController extends Controller
{
    /** The company's name; the companies table is its only source (2026-12-30). */
    private const COMPANY_NAME = 'company_name';

    /**
     * Settings changed only from their own screen: Closing Stock's Per Gram
     * Price (2026-12-02, where the special password is asked) and which items
     * open the lot picker (2026-12-23, the console's Items page). Key => where.
     */
    private const MANAGED_ELSEWHERE = [
        self::COMPANY_NAME => 'the master console',
        \App\Services\ClosingStockReportService::PER_GRAM_PRICE_KEY => 'the Closing Stock page',
        \App\Support\LotPickerItems::KEY => "the admin console's Items page (Opens Lot Picker)",
    ];

    private function managedElsewhere(string $key): ?JsonResponse
    {
        if (! array_key_exists($key, self::MANAGED_ELSEWHERE)) {
            return null;
        }

        $message = 'This setting is changed from ' . self::MANAGED_ELSEWHERE[$key] . '.';

        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => ['setting_key' => [$message]],
        ], 422);
    }

    /**
     * Display a listing of all system settings.
     */
    public function index(): JsonResponse
    {
        try {
            $settings = SystemSetting::where('setting_key', '<>', self::COMPANY_NAME)->get();
            return response()->json([
                'success' => true,
                'data' => $settings,
                'message' => 'System settings retrieved successfully',
            ], 200);
        } catch (\Exception $e) {
            Log::error('SystemSettingController@index failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve system settings',
            ], 500);
        }
    }

    /**
     * Store a newly created system setting.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'setting_key' => ['required', 'string', 'unique:system_settings,setting_key', 'max:255', \Illuminate\Validation\Rule::notIn(array_keys(self::MANAGED_ELSEWHERE))],
                'setting_value' => 'required|array',
                'description' => 'nullable|string',
            ]);

            $setting = SystemSetting::create($validated);

            return response()->json([
                'success' => true,
                'data' => $setting,
                'message' => 'System setting created successfully',
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('SystemSettingController@store failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create system setting',
            ], 500);
        }
    }

    /**
     * Display the specified system setting by key.
     */
    public function show(string $key): JsonResponse
    {
        // Menus and print headings read the name here, as before.
        if ($key === self::COMPANY_NAME) {
            return response()->json([
                'success' => true,
                'data' => ['setting_key' => $key, 'setting_value' => Company::findOrFail(CompanyContext::id())->name],
                'message' => 'System setting retrieved successfully',
            ], 200);
        }

        try {
            $setting = SystemSetting::where('setting_key', $key)->firstOrFail();
            return response()->json([
                'success' => true,
                'data' => $setting,
                'message' => 'System setting retrieved successfully',
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'System setting not found'
            ], 404);
        } catch (\Exception $e) {
            Log::error('SystemSettingController@show failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve system setting',
            ], 500);
        }
    }

    /**
     * Update the specified system setting.
     */
    public function update(Request $request, string $key): JsonResponse
    {
        if ($blocked = $this->managedElsewhere($key)) {
            return $blocked;
        }

        try {
            $setting = SystemSetting::where('setting_key', $key)->firstOrFail();

            $validated = $request->validate([
                'setting_value' => 'sometimes|required|array',
                'description' => 'nullable|string',
            ]);

            $setting->update($validated);

            return response()->json([
                'success' => true,
                'data' => $setting,
                'message' => 'System setting updated successfully',
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'System setting not found'
            ], 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('SystemSettingController@update failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update system setting',
            ], 500);
        }
    }

    /**
     * Remove the specified system setting.
     */
    public function destroy(string $key): JsonResponse
    {
        if ($blocked = $this->managedElsewhere($key)) {
            return $blocked;
        }

        try {
            $setting = SystemSetting::where('setting_key', $key)->firstOrFail();
            $setting->delete();

            return response()->json([
                'success' => true,
                'message' => 'System setting deleted successfully',
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'System setting not found'
            ], 404);
        } catch (\Exception $e) {
            Log::error('SystemSettingController@destroy failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete system setting',
            ], 500);
        }
    }
}
