<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Role;
use App\Models\UserDetail;
use App\Rules\HeadUser;
use App\Services\SystemLogService;
use App\Support\PhoneBookSync;
use App\Support\UserFormProfiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| Add User on the Stocks page (agreed 2026-12-24)
|--------------------------------------------------------------------------
| POST /api/v1/user-details/quick-add. A head (or a user who may act as
| one) adds a user with four fields: role, name, phone and Head lists. The
| admin fills in everything else later in the console.
|
|  - Roles: every role but ADMIN and HEAD (heads stay console-only).
|  - Head lists: HEAD users, at least one; the signed-in user is always
|    added, so the new user shows in their own Users dropdown at once.
|  - No sign-in until the admin sets one: the name is the user name and the
|    password is random.
|  - The role's profile defaults apply, as on the console's form: category,
|    primary item, starting permissions, joining date today.
|  - Added to the Phone Book and written to the system log.
|
| The user row itself is made by UserDetailController::store, so it gets
| exactly the console's create (mappings, item rows, flags).
*/
class QuickAddUserController extends Controller
{
    private const REFUSED_ROLES = ['ADMIN', 'HEAD'];

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|integer|exists:roles,id',
            'name' => 'required|string|max:55',
            'phone_no' => [
                'required',
                'string',
                'regex:/^[0-9]{10}$/',
                'unique:user_details,phone_no',
                'unique:user_details,additional_phone_no',
            ],
            'head_ids' => 'required|array|min:1|max:50',
            'head_ids.*' => 'integer|distinct',
        ], [
            'phone_no.regex' => 'Phone number must be exactly 10 digits.',
            'phone_no.unique' => 'Another user already has this phone number.',
            'head_ids.required' => 'Choose at least one head.',
            'head_ids.min' => 'Choose at least one head.',
        ]);

        $selfId = (int) $request->user()->user_id;

        $validator->after(function ($validator) use ($request, $selfId) {
            $role = Role::find($request->input('role_id'));
            if ($role && in_array(strtoupper(trim((string) $role->role)), self::REFUSED_ROLES, true)) {
                $validator->errors()->add('role_id', 'Heads and the admin are created in the admin console.');
            }
            if ($role && !$role->is_active) {
                $validator->errors()->add('role_id', 'This role is switched off.');
            }

            // The signed-in user is added anyway (they may act as head
            // without being a HEAD user); every other choice must be a head.
            $rule = new HeadUser();
            foreach ((array) $request->input('head_ids', []) as $i => $headId) {
                if ((int) $headId === $selfId) {
                    continue;
                }
                $rule->validate("head_ids.{$i}", $headId, function (string $message) use ($validator, $i) {
                    $validator->errors()->add("head_ids.{$i}", $message);
                });
            }

            $name = trim((string) $request->input('name'));
            if ($name !== '' && UserDetail::where('user_name', $name)->exists()) {
                $validator->errors()->add('name', 'A user with this name already exists.');
            }
            (new \App\Rules\FreeSignInName($request->input('role_id')))->validate('name', $name, function (string $message) use ($validator) {
                $validator->errors()->add('name', $message);
            });
        });

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $role = Role::findOrFail($request->input('role_id'));
        $profile = UserFormProfiles::forRoleName($role->role);
        $name = trim((string) $request->input('name'));

        $headIds = collect((array) $request->input('head_ids'))
            ->map(fn ($id) => (int) $id)
            ->push($selfId)
            ->unique()
            ->values();

        $itemMappings = [];
        if ($profile['default_primary_item']) {
            $itemId = Item::whereRaw('UPPER(item_name) = ?', [strtoupper($profile['default_primary_item'])])->value('item_id');
            if ($itemId) {
                $itemMappings[] = ['item_id' => $itemId, 'is_primary' => 1];
            }
        }

        $payload = [
            'name' => $name,
            'user_name' => $name,
            'password' => Str::random(40),
            'address' => '-',
            'signature' => '-',
            'code' => '-',
            'phone_no' => (string) $request->input('phone_no'),
            'remarks' => '',
            'proff' => '-',
            'role_id' => $role->id,
            'customer_commants' => '',
            'mailing_name' => $name,
            'category_name' => $profile['default_category'] ?? 'BOTH',
            'system_id' => 'QUICK-' . now()->format('YmdHisv') . '-' . Str::lower(Str::random(4)),
            'is_active' => true,
            'is_delete' => false,
            'is_billable' => false,
            'item_mappings' => $itemMappings,
            'head_mappings' => $headIds->map(fn (int $id) => ['head_id' => $id])->all(),
            'cash_head_mappings' => [],
        ];
        foreach ($profile['default_flags'] as $flag) {
            $payload[$flag] = true;
        }
        if ($profile['joining_date_defaults_to_today']) {
            $payload['joining_date'] = now()->toDateString();
        }

        $inner = Request::create($request->getPathInfo(), 'POST', $payload);
        $inner->setUserResolver(fn () => $request->user());
        $response = app(UserDetailController::class)->store($inner);

        if ($response->getStatusCode() !== 201) {
            return $response;
        }

        $user = UserDetail::find(data_get($response->getData(true), 'data.user.user_id'));
        if ($user) {
            PhoneBookSync::addUser($user);
            SystemLogService::log(
                'USER',
                'USER_QUICK_ADD',
                $selfId,
                $user->user_id,
                'user_details',
                "Add User on the Stocks page: {$user->name} ({$role->role})",
                ['role' => $role->role, 'phone_no' => $user->phone_no, 'head_ids' => $headIds->all()],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'User added. The admin fills in the rest in the console.',
            'data' => ['user' => $user],
        ], 201);
    }
}
