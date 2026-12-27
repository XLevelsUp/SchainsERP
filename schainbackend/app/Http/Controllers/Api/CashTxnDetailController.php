<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

use App\Models\CashTxnDetail;
use App\Models\CashTxnImage;
use App\Models\UserDetail;
use App\Models\BankDetail;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use App\Http\Resources\CashTxnHistoryResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use App\Http\Requests\StoreCashTxnDetailRequest;
use App\Services\CashTxnDetailService;
use App\Services\CashTxnEditService;
use App\Http\Controllers\Concerns\ScopesRecordAccess;

class CashTxnDetailController extends Controller
{
    use ScopesRecordAccess;

    /**
     * ============================================================
     * GET CASH OUT HISTORY
     * ============================================================
     */
    public function getOutHistory(Request $request): JsonResponse
    {
        if ($denied = $this->forbidOtherUsersRecords($request, ['head_id'])) {
            return $denied;
        }

        try {
            // Without head_id this used to return every user's entries.
            $headId = $request->query('head_id') ?: $this->actingUserId($request);
            $cashUserId = $request->query('cash_user_id');
            $fromDate = $request->query('from_date');
            $toDate = $request->query('to_date');
            $perPage = $request->query('per_page', 15);

            $page = $request->query('page', 1);
            
            $cacheTag = "cash_history_{$headId}_{$cashUserId}";
            $cacheKey = "out_history_v2_{$headId}_{$cashUserId}_{$fromDate}_{$toDate}_page_{$page}_perPage_{$perPage}";

            $rememberClosure = function () use ($headId, $cashUserId, $fromDate, $toDate, $perPage) {
                $query = CashTxnDetail::with([
                    'givenByUser:user_id,name,user_name', 
                    'givenToUser:user_id,name,user_name', 
                    'category:category_id,category_name', 
                    'bank:bank_id,account_name'
                ])
                    // AUTO_ENTRY: the head's own petty expense, head -> user, only the
                    // head's cash moves (2026-12-22; it used to match neither history).
                    ->whereIn('type', ['EXPENSE', 'PURCHASE_GOLD', 'GOLD_TO_CASH', 'OUT_CASH_CONVERTER', 'AUTO_ENTRY'])
                    // A hidden pair (Hide, 2026-12-26) leaves both lists, as on the legacy screen.
                    ->where(fn ($q) => $q->where('is_hide', false)->orWhereNull('is_hide'));

                if ($headId) {
                    $query->where(function($q) use ($headId, $cashUserId) {
                        $q->where('sender_id', $headId);
                        if ($cashUserId) {
                            $q->where('recipient_id', $cashUserId);
                        }
                    });
                }

                if ($fromDate && $toDate) {
                    $query->whereBetween('created_at', [
                        date('Y-m-d 00:00:00', strtotime($fromDate)), 
                        date('Y-m-d 23:59:59', strtotime($toDate))
                    ]);
                }

                // The legacy total above and below the table covers every matching entry, not one page.
                $totalAmount = (clone $query)->sum('amount');
                $outHistory = $query->orderBy('txn_id', 'desc')->paginate($perPage);
                return self::withTotalAmount(CashTxnHistoryResource::collection($outHistory)->response()->getData(true), $totalAmount);
            };

            if (\Illuminate\Support\Facades\Cache::supportsTags()) {
                $outHistoryData = Cache::tags([$cacheTag])->remember($cacheKey, 86400, $rememberClosure);
            } else {
                $outHistoryData = $rememberClosure();
            }

            return response()->json([
                'success' => true,
                'message' => 'Cash OUT history retrieved successfully',
                'data' => $outHistoryData
            ], 200);

        } catch (\Exception $e) {
            Log::error('getOutHistory failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve OUT history',
            ], 500);
        }
    }

    /**
     * ============================================================
     * GET CASH IN HISTORY
     * ============================================================
     */
    public function getInHistory(Request $request): JsonResponse
    {
        if ($denied = $this->forbidOtherUsersRecords($request, ['head_id'])) {
            return $denied;
        }

        try {
            // Without head_id this used to return every user's entries.
            $headId = $request->query('head_id') ?: $this->actingUserId($request);
            $cashUserId = $request->query('cash_user_id');
            $fromDate = $request->query('from_date');
            $toDate = $request->query('to_date');
            $perPage = $request->query('per_page', 15);

            $page = $request->query('page', 1);

            $cacheTag = "cash_history_{$headId}_{$cashUserId}";
            $cacheKey = "in_history_v2_{$headId}_{$cashUserId}_{$fromDate}_{$toDate}_page_{$page}_perPage_{$perPage}";

            $rememberClosure = function () use ($headId, $cashUserId, $fromDate, $toDate, $perPage) {
                $query = CashTxnDetail::with([
                    'givenByUser:user_id,name,user_name', 
                    'givenToUser:user_id,name,user_name', 
                    'category:category_id,category_name', 
                    'bank:bank_id,account_name'
                ])
                    // SALARY: a saved salary period, the salary person -> the head (2026-12-17).
                    ->whereIn('type', ['INCOME', 'SALE_GOLD', 'CASH_TO_GOLD', 'IN_CASH_CONVERTER', \App\Support\SalaryCashLink::TYPE])
                    ->where(fn ($q) => $q->where('is_hide', false)->orWhereNull('is_hide'));

                if ($headId) {
                    $query->where(function($q) use ($headId, $cashUserId) {
                        $q->where('recipient_id', $headId);
                        if ($cashUserId) {
                            $q->where('sender_id', $cashUserId);
                        }
                    });
                }

                if ($fromDate && $toDate) {
                    $query->whereBetween('created_at', [
                        date('Y-m-d 00:00:00', strtotime($fromDate)), 
                        date('Y-m-d 23:59:59', strtotime($toDate))
                    ]);
                }

                $totalAmount = (clone $query)->sum('amount');
                $inHistory = $query->orderBy('txn_id', 'desc')->paginate($perPage);
                return self::withTotalAmount(CashTxnHistoryResource::collection($inHistory)->response()->getData(true), $totalAmount);
            };

            if (\Illuminate\Support\Facades\Cache::supportsTags()) {
                $inHistoryData = Cache::tags([$cacheTag])->remember($cacheKey, 86400, $rememberClosure);
            } else {
                $inHistoryData = $rememberClosure();
            }

            return response()->json([
                'success' => true,
                'message' => 'Cash IN history retrieved successfully',
                'data' => $inHistoryData
            ], 200);

        } catch (\Exception $e) {
            Log::error('getInHistory failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve IN history',
            ], 500);
        }
    }

    /** meta.total_amount: the sum of every matching entry, two decimals. */
    private static function withTotalAmount(array $data, $total): array
    {
        $data['meta']['total_amount'] = bcadd((string) ($total ?? '0'), '0', 2);

        return $data;
    }

    /**
     * ============================================================
     * HIDE A PAIR (legacy "Hidden" tick boxes, 2026-12-26)
     * ============================================================
     * One In entry and one Out entry of the head's Cash Management lists,
     * for the same amount: both are marked is_hide and leave the lists (and
     * their totals). No balance moves; the Cash Transactions Report keeps
     * them, marked "(HIDE)". Legacy: POST cash-txn-details/hide-entry.
     */
    public function hidePair(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'in_id' => 'required|integer',
            'out_id' => 'required|integer|different:in_id',
        ]);

        $in = CashTxnDetail::where('txn_id', $validated['in_id'])
            ->whereIn('type', self::IN_TYPES)->first();
        $out = CashTxnDetail::where('txn_id', $validated['out_id'])
            ->whereIn('type', self::OUT_TYPES)->first();

        if (! $in) {
            return response()->json(['success' => false, 'message' => 'The In entry was not found.', 'errors' => ['in_id' => ['The In entry was not found.']]], 422);
        }
        if (! $out) {
            return response()->json(['success' => false, 'message' => 'The Out entry was not found.', 'errors' => ['out_id' => ['The Out entry was not found.']]], 422);
        }
        // Both come from the same head's lists: In received by it, Out paid by it.
        if ((int) $in->recipient_id !== (int) $out->sender_id) {
            return response()->json(['success' => false, 'message' => 'Both entries must belong to the same head.', 'errors' => ['out_id' => ['Both entries must belong to the same head.']]], 422);
        }
        if ($denied = $this->forbidUnlessParty($request, $in->recipient_id)) {
            return $denied;
        }
        if ($in->is_hide || $out->is_hide) {
            return response()->json(['success' => false, 'message' => 'An entry is already hidden.', 'errors' => ['in_id' => ['An entry is already hidden.']]], 422);
        }
        if (bccomp((string) $in->amount, (string) $out->amount, 2) !== 0) {
            return response()->json(['success' => false, 'message' => 'Amount mismatched.', 'errors' => ['out_id' => ['Amount mismatched.']]], 422);
        }

        DB::transaction(function () use ($in, $out, $request) {
            $in->is_hide = true;
            $in->save();
            $out->is_hide = true;
            $out->save();

            \App\Services\SystemLogService::log(
                'CASH',
                'CASH_HIDE_PAIR',
                $this->actingUserId($request),
                (int) $in->txn_id,
                'cash_txn_details',
                "Hid In #{$in->txn_id} and Out #{$out->txn_id} ({$in->amount})",
                ['in_id' => (int) $in->txn_id, 'out_id' => (int) $out->txn_id, 'amount' => (string) $in->amount],
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'Entries hidden.',
            'data' => ['in_id' => (int) $in->txn_id, 'out_id' => (int) $out->txn_id],
        ]);
    }

    /** The In and Out lists' entry types (getInHistory / getOutHistory). */
    private const IN_TYPES = ['INCOME', 'SALE_GOLD', 'CASH_TO_GOLD', 'IN_CASH_CONVERTER', 'SALARY'];
    private const OUT_TYPES = ['EXPENSE', 'PURCHASE_GOLD', 'GOLD_TO_CASH', 'OUT_CASH_CONVERTER', 'AUTO_ENTRY'];

    /**
     * ============================================================
     * GET SALARY SUMMARY (Cash Management's green box, 2026-12-17)
     * ============================================================
     * The picked salary person's latest saved salary period (dates, total,
     * salary types) and their cash balance (null for a viewer who may not
     * see it). Readable by whoever may read that user's cash records.
     */
    public function getSalarySummary(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => 'required|integer',
        ]);

        if ($denied = $this->forbidOtherUsersRecords($request, ['user_id'])) {
            return $denied;
        }

        $user = UserDetail::where('user_id', (int) $request->query('user_id'))
            ->where('is_delete', false)
            ->first();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'User not found'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Salary summary retrieved successfully',
            'data' => \App\Support\SalaryCashLink::summary($user),
        ], 200);
    }

    /**
     * ============================================================
     * GET CASH PRINT REPORT
     * ============================================================
     */
    public function getPrintReport(Request $request): JsonResponse
    {
        if ($denied = $this->forbidOtherUsersRecords($request, ['head_id'])) {
            return $denied;
        }

        try {
            // Without head_id the bulk branch used to return every user's entries.
            $headId = $request->query('head_id') ?: $this->actingUserId($request);
            $cashUserId = $request->query('cash_user_id');
            $fromDate = $request->query('from_date');
            $toDate = $request->query('to_date');

            $txnId = $request->query('id');

            // Handle Single Transaction Thermal Print
            if ($txnId) {
                $transaction = CashTxnDetail::with(['givenByUser', 'givenToUser'])->find($txnId);

                if (!$transaction) {
                    return response()->json(['success' => false, 'message' => 'Transaction not found'], 404);
                }

                // A non-head may only print an entry they are a party to.
                if ($denied = $this->forbidUnlessParty($request, $transaction->sender_id, $transaction->recipient_id)) {
                    return $denied;
                }

                $heading = $transaction->type === 'INCOME' ? 'CASH IN' : ($transaction->type === 'EXPENSE' ? 'CASH OUT' : $transaction->type);
                $givenByName = $transaction->givenByUser->name ?? 'Unknown';
                $givenToName = $transaction->givenToUser->name ?? 'Unknown';
                
                return response()->json([
                    'success' => true,
                    'message' => 'Thermal print data retrieved successfully',
                    'data' => [
                        'heading' => $heading,
                        'given_by_name' => $givenByName,
                        'given_to_name' => $givenToName,
                        'date' => $transaction->created_at ? $transaction->created_at->format('d-M-Y h:i A') : '',
                        'ob_label' => $givenByName . ' Bal OB',
                        'ob_amount' => $transaction->sender_ob,
                        'bill_no' => $transaction->txn_id,
                        'amount' => $transaction->amount,
                        'cb_label' => $givenByName . ' Ex. CB',
                        'cb_amount' => $transaction->sender_cb,
                        'remarks' => $transaction->remarks
                    ]
                ], 200);
            }

            // Otherwise, Handle Bulk Report
            $query = CashTxnDetail::with(['givenByUser', 'givenToUser', 'category']);

            if ($headId) {
                $query->where(function($q) use ($headId, $cashUserId) {
                    if ($cashUserId) {
                        $q->where(function($sub1) use ($headId, $cashUserId) {
                            $sub1->where('sender_id', $headId)->where('recipient_id', $cashUserId);
                        })->orWhere(function($sub2) use ($headId, $cashUserId) {
                            $sub2->where('sender_id', $cashUserId)->where('recipient_id', $headId);
                        });
                    } else {
                        $q->where('sender_id', $headId)->orWhere('recipient_id', $headId);
                    }
                });
            }

            if ($fromDate && $toDate) {
                $query->whereBetween('created_at', [
                    date('Y-m-d 00:00:00', strtotime($fromDate)), 
                    date('Y-m-d 23:59:59', strtotime($toDate))
                ]);
            }

            $transactions = $query->orderBy('txn_id', 'asc')->get();

            return response()->json([
                'success' => true,
                'message' => 'Print report retrieved successfully',
                'data' => $transactions
            ], 200);

        } catch (\Exception $e) {
            Log::error('getPrintReport failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve print report',
            ], 500);
        }
    }

    protected CashTxnDetailService $service;

    public function __construct(CashTxnDetailService $service)
    {
        $this->service = $service;
    }
    /**
     * ============================================================
     * GET ALL CASH TRANSACTIONS
     * ============================================================
     */
    public function index(Request $request): JsonResponse
    {
        try {

            $query = CashTxnDetail::with([
                'images',
                'bank',
                'givenByUser',
                'givenToUser'
            ]);

            // Heads and users who can act as head see every entry (balances are hidden
            // from the latter by the model); anyone else only entries they are a party to.
            if (!$this->actingUserCanActAsHead($request)) {
                $self = $this->actingUserId($request);
                $query->where(function ($q) use ($self) {
                    $q->where('sender_id', $self)->orWhere('recipient_id', $self);
                });
            }

            $transactions = $query
                ->orderByDesc('txn_id')
                ->get();

            foreach ($transactions as $transaction) {

                $transaction->image_full_url =
                    $transaction->image_url
                        ? asset(
                            'storage/' . $transaction->image_url
                        )
                        : null;

                foreach ($transaction->images as $image) {

                    $image->image_full_url =
                        asset(
                            'storage/' . $image->image_url
                        );
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Cash transactions retrieved successfully',
                'data' => $transactions
            ], 200);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve cash transactions',
            ], 500);
        }
    }


    /**
     * ============================================================
     * CREATE CASH TRANSACTION
     * ============================================================
     *
     * POST
     * /api/v1/cash-txn-details
     *
     * Supports:
     * - Cash transaction
     * - Bank transaction
     * - Automatic closing balance
     * - User rak_cash_balance update
     * - Bank current_balance update
     * - Multiple images
     */
    public function store(Request $request): JsonResponse
    {
        $this->convertNullStringsToNull($request);

        $validator = $this->storeValidator($request);

        if ($validator->fails()) {

            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {

            $result = DB::transaction(function () use (
                $request,
                $validator
            ) {

                $data = $validator->validated();

                unset($data['images']);

                /*
                |--------------------------------------------------------------------------
                | Opening balances
                |--------------------------------------------------------------------------
                */

                $openingAccountBalance =
                    (float) $data['opening_account_balance'];

                $openingUserBalance =
                    (float) $data['opening_user_balance'];

                $openingBankAccountBalance =
                    (float) (
                        $data['opening_bank_account_balance'] ?? 0
                    );

                $openingBankUserBalance =
                    (float) (
                        $data['opening_bank_user_balance'] ?? 0
                    );

                $amount =
                    (float) $data['amount'];


                /*
                |--------------------------------------------------------------------------
                | Calculate closing balances
                |--------------------------------------------------------------------------
                */

                [
                    $closingAccountBalance,
                    $closingUserBalance,
                    $closingBankAccountBalance,
                    $closingBankUserBalance
                ] = $this->calculateBalances(
                    $data['type'],
                    $data['souce_type'],
                    $amount,
                    $openingAccountBalance,
                    $openingUserBalance,
                    $openingBankAccountBalance,
                    $openingBankUserBalance
                );


                /*
                |--------------------------------------------------------------------------
                | Validate given_by user
                |--------------------------------------------------------------------------
                */

                $givenByUser = UserDetail::where(
                    'user_id',
                    $data['given_by']
                )
                    ->lockForUpdate()
                    ->first();

                if (!$givenByUser) {

                    throw new \Exception(
                        'Given by user not found: ' .
                        $data['given_by']
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | Validate given_to user
                |--------------------------------------------------------------------------
                */

                $givenToUser = UserDetail::where(
                    'user_id',
                    $data['given_to']
                )
                    ->first();

                if (!$givenToUser) {

                    throw new \Exception(
                        'Given to user not found: ' .
                        $data['given_to']
                    );
                }


                /*
                |--------------------------------------------------------------------------
                | CREATE / UPDATE BANK
                |--------------------------------------------------------------------------
                | When souce_type = BANK, bank_id, bank_name and
                | opening_bank_account_balance come from the request.
                | If the bank does not exist, create it automatically.
                |--------------------------------------------------------------------------
                */

                $bank = null;

                if ($data['souce_type'] === 'BANK') {

                    $bank = BankDetail::where(
                        'bank_id',
                        $data['bank_id']
                    )
                        ->lockForUpdate()
                        ->first();

                    if (!$bank) {

                        $bank = BankDetail::create([
                            'bank_id' =>
                                $data['bank_id'],

                            'account_name' =>
                                $data['bank_name'],

                            'ledger_balance' =>
                                $openingBankAccountBalance,

                            'is_active' =>
                                true,
                        ]);

                    } else {

                        $bank->update([
                            'account_name' =>
                                $data['bank_name'],
                        ]);
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Create cash transaction
                |--------------------------------------------------------------------------
                */

                $cashTransaction = CashTxnDetail::create([

                    'type' =>
                        $data['type'],

                    'given_to' =>
                        $data['given_to'],

                    'given_by' =>
                        $data['given_by'],

                    'category_id' =>
                        $data['category_id'] ?? null,

                    'amount' =>
                        $amount,

                    /*
                    |--------------------------------------------------------------------------
                    | Balance
                    |--------------------------------------------------------------------------
                    */

                    'balance' =>
                        $closingAccountBalance,

                    /*
                    |--------------------------------------------------------------------------
                    | Opening
                    |--------------------------------------------------------------------------
                    */

                    'opening_account_balance' =>
                        $openingAccountBalance,

                    'opening_user_balance' =>
                        $openingUserBalance,

                    'opening_bank_account_balance' =>
                        $openingBankAccountBalance,

                    'opening_bank_user_balance' =>
                        $openingBankUserBalance,

                    /*
                    |--------------------------------------------------------------------------
                    | Closing
                    |--------------------------------------------------------------------------
                    */

                    'closing_account_balance' =>
                        $closingAccountBalance,

                    'closing_user_balance' =>
                        $closingUserBalance,

                    'closing_bank_account_balance' =>
                        $closingBankAccountBalance,

                    'closing_bank_user_balance' =>
                        $closingBankUserBalance,

                    /*
                    |--------------------------------------------------------------------------
                    | Source
                    |--------------------------------------------------------------------------
                    */

                    'souce_type' =>
                        $data['souce_type'],

                    'bank_id' =>
                        $data['bank_id'] ?? null,

                    /*
                    |--------------------------------------------------------------------------
                    | Other fields
                    |--------------------------------------------------------------------------
                    */

                    'remarks' =>
                        $data['remarks'] ?? null,

                    'remainder' =>
                        $data['remainder'] ?? null,

                    'remainder_at' =>
                        $data['remainder_at'] ?? null,

                    'added_by' =>
                        $data['added_by'],

                    'is_active' =>
                        $data['is_active'] ?? true,

                    'is_hidden' =>
                        $data['is_hidden'] ?? false,

                    'is_show_to_all' =>
                        $data['is_show_to_all'] ?? false,

                    'amount_transfer_id' =>
                        $data['amount_transfer_id'] ?? null,

                    'cash_to_gold_id' =>
                        $data['cash_to_gold_id'] ?? null,

                    'stock_id' =>
                        $data['stock_id'] ?? null,

                    'amnt_transfer_from_head' =>
                        $data['amnt_transfer_from_head'] ?? true,

                    'internal_type' =>
                        $data['internal_type'] ?? null,

                    'retailer_id' =>
                        $data['retailer_id'] ?? null,

                    'retailer_ob_cash_balance' =>
                        $data['retailer_ob_cash_balance'] ?? null,

                    'retailer_ob_rtgs_balance' =>
                        $data['retailer_ob_rtgs_balance'] ?? null,

                    'txn_type' =>
                        $data['txn_type'] ?? 'NORMAL',

                    'bank_entry_date' =>
                        $data['bank_entry_date'] ?? null,

                    'machine_vendor_id' =>
                        $data['machine_vendor_id'] ?? null,

                    'machine_vendor_ob_cash_balance' =>
                        $data['machine_vendor_ob_cash_balance'] ?? null,

                    'machine_vendor_ob_rtgs_balance' =>
                        $data['machine_vendor_ob_rtgs_balance'] ?? null,

                    'is_bill_cash' =>
                        $data['is_bill_cash'] ?? null,

                    'is_payment_cash' =>
                        $data['is_payment_cash'] ?? null,

                    'is_customer_affect' =>
                        $data['is_customer_affect'] ?? null,

                    'is_need_receipt' =>
                        $data['is_need_receipt'] ?? null,

                    'bill_payment_cash_type' =>
                        $data['bill_payment_cash_type'] ?? null,

                    'partial_amount' =>
                        $data['partial_amount'] ?? null,

                    'actual_amount' =>
                        $data['actual_amount'] ?? null,

                    'receipt_cash_txn_id' =>
                        $data['receipt_cash_txn_id'] ?? null,

                    'given_by_arithmetic_operation' =>
                        $data['given_by_arithmetic_operation'] ?? null,

                    'given_to_arithmetic_operation' =>
                        $data['given_to_arithmetic_operation'] ?? null,

                    'cash_loan_type' =>
                        $data['cash_loan_type'] ?? null,

                    'per_gram_cash' =>
                        $data['per_gram_cash'] ?? null,

                    'over_all_bill_id' =>
                        $data['over_all_bill_id'] ?? null,

                    'estimate_retailer_bill_id' =>
                        $data['estimate_retailer_bill_id'] ?? null,

                    'estimate_metal_bill_id' =>
                        $data['estimate_metal_bill_id'] ?? null,

                    'is_admin_head_entry' =>
                        $data['is_admin_head_entry'] ?? false,

                    'admin_head_txn_id' =>
                        $data['admin_head_txn_id'] ?? null,

                    'added_at' =>
                        now(),
                ]);


                /*
                |--------------------------------------------------------------------------
                | UPDATE USER CASH BALANCE
                |--------------------------------------------------------------------------
                |
                | Latest requirement:
                | rak_cash_balance = closing_account_balance
                |
                */

                $givenByUser->update([
                    'rak_cash_balance' =>
                        $closingAccountBalance
                ]);


                /*
                |--------------------------------------------------------------------------
                | UPDATE BANK BALANCE
                |--------------------------------------------------------------------------
                */

                if (
                    $data['souce_type'] === 'BANK'
                ) {

                    $bank->update([
                        'ledger_balance' =>
                            $closingBankAccountBalance
                    ]);
                }


                /*
                |--------------------------------------------------------------------------
                | Upload images
                |--------------------------------------------------------------------------
                */

                $firstImagePath = null;

                if ($request->hasFile('images')) {

                    foreach (
                        $request->file('images')
                        as $image
                    ) {

                        if (!$image->isValid()) {
                            continue;
                        }

                        $path = $image->store(
                            'cash_txn_images',
                            'public'
                        );

                        if ($firstImagePath === null) {
                            $firstImagePath = $path;
                        }

                        CashTxnImage::create([
                            'txn_id' =>
                                $cashTransaction->txn_id,

                            'image_url' =>
                                $path,

                            'added_at' =>
                                now(),
                        ]);
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Save first image path to cash_txn_details
                |--------------------------------------------------------------------------
                */

                if ($firstImagePath !== null) {

                    $cashTransaction->update([
                        'image_url' =>
                            $firstImagePath
                    ]);
                }


                /*
                |--------------------------------------------------------------------------
                | Reload
                |--------------------------------------------------------------------------
                */

                $cashTransaction->refresh();

                $cashTransaction->load([
                    'images',
                    'bank',
                    'givenByUser',
                    'givenToUser'
                ]);

                return $cashTransaction;
            });


            $this->addImageUrls($result);

            return response()->json([
                'success' => true,
                'message' =>
                    'Cash transaction and balances created successfully',
                'data' => $result
            ], 201);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Failed to create cash transaction',
            ], 500);
        }
    }


    /**
     * ============================================================
     * GET SINGLE TRANSACTION
     * ============================================================
     */
    public function show(Request $request, $id): JsonResponse
    {
        try {

            $transaction = CashTxnDetail::with([
                'images',
                'bank',
                'givenByUser',
                'givenToUser'
            ])
                ->where('txn_id', $id)
                ->first();

            if (!$transaction) {

                return response()->json([
                    'success' => false,
                    'message' =>
                        'Cash transaction not found'
                ], 404);
            }

            // A non-head may only open an entry they are a party to.
            if ($denied = $this->forbidUnlessParty($request, $transaction->sender_id, $transaction->recipient_id)) {
                return $denied;
            }

            // Why a head can't edit this entry yet (null when they can), so the
            // screen can offer or explain the Edit action (BACKEND_TODO §17).
            $transaction->setAttribute(
                'edit_blocked_reason',
                CashTxnEditService::notEditableReason($transaction)
            );
            // The numeric wastage line this entry belongs to, as
            // {direction, id} (null otherwise), so a head can correct it there.
            $transaction->setAttribute(
                'numeric_wastage',
                \App\Services\NumericWastageCorrectionService::forCashTxn($transaction)
            );

            $this->addImageUrls($transaction);

            return response()->json([
                'success' => true,
                'message' =>
                    'Cash transaction retrieved successfully',
                'data' => $transaction
            ], 200);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Failed to retrieve cash transaction',
            ], 500);
        }
    }


    /**
     * ============================================================
     * UPDATE CASH TRANSACTION
     * ============================================================
     */
    public function update(
        Request $request,
        $id
    ): JsonResponse {

        $this->convertNullStringsToNull($request);

        try {

            $transaction = CashTxnDetail::where(
                'txn_id',
                $id
            )
                ->first();

            if (!$transaction) {

                return response()->json([
                    'success' => false,
                    'message' =>
                        'Cash transaction not found'
                ], 404);
            }


            $validator = $this->updateValidator(
                $request,
                $id
            );

            if ($validator->fails()) {

                return response()->json([
                    'success' => false,
                    'message' =>
                        'Validation failed',
                    'errors' =>
                        $validator->errors()
                ], 422);
            }


            $result = DB::transaction(
                function () use (
                    $request,
                    $transaction,
                    $validator
                ) {

                    $data =
                        $validator->validated();

                    unset($data['images']);


                    /*
                    |--------------------------------------------------------------------------
                    | OLD VALUES
                    |--------------------------------------------------------------------------
                    */

                    $oldGivenBy =
                        $transaction->given_by;

                    $oldSourceType =
                        $transaction->souce_type;

                    $oldBankId =
                        $transaction->bank_id;

                    $oldOpeningAccountBalance =
                        (float)
                        $transaction->opening_account_balance;

                    $oldOpeningBankBalance =
                        (float)
                        $transaction->opening_bank_account_balance;


                    /*
                    |--------------------------------------------------------------------------
                    | Lock old user
                    |--------------------------------------------------------------------------
                    */

                    $oldUser = UserDetail::where(
                        'user_id',
                        $oldGivenBy
                    )
                        ->lockForUpdate()
                        ->first();


                    /*
                    |--------------------------------------------------------------------------
                    | Lock old bank
                    |--------------------------------------------------------------------------
                    */

                    $oldBank = null;

                    if (
                        $oldSourceType === 'BANK' &&
                        $oldBankId
                    ) {

                        $oldBank = BankDetail::where(
                            'bank_id',
                            $oldBankId
                        )
                            ->lockForUpdate()
                            ->first();
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | NEW VALUES
                    |--------------------------------------------------------------------------
                    */

                    $type =
                        $data['type']
                        ?? $transaction->type;

                    $givenBy =
                        $data['given_by']
                        ?? $transaction->given_by;

                    $sourceType =
                        $data['souce_type']
                        ?? $transaction->souce_type;

                    $bankId =
                        array_key_exists(
                            'bank_id',
                            $data
                        )
                            ? $data['bank_id']
                            : $transaction->bank_id;

                    $amount =
                        array_key_exists(
                            'amount',
                            $data
                        )
                            ? (float) $data['amount']
                            : (float) $transaction->amount;

                    $openingAccountBalance =
                        array_key_exists(
                            'opening_account_balance',
                            $data
                        )
                            ? (float)
                                $data[
                                    'opening_account_balance'
                                ]
                            : (float)
                                $transaction
                                    ->opening_account_balance;

                    $openingUserBalance =
                        array_key_exists(
                            'opening_user_balance',
                            $data
                        )
                            ? (float)
                                $data[
                                    'opening_user_balance'
                                ]
                            : (float)
                                $transaction
                                    ->opening_user_balance;

                    $openingBankAccountBalance =
                        array_key_exists(
                            'opening_bank_account_balance',
                            $data
                        )
                            ? (float)
                                $data[
                                    'opening_bank_account_balance'
                                ]
                            : (float)
                                $transaction
                                    ->opening_bank_account_balance;

                    $openingBankUserBalance =
                        array_key_exists(
                            'opening_bank_user_balance',
                            $data
                        )
                            ? (float)
                                $data[
                                    'opening_bank_user_balance'
                                ]
                            : (float)
                                $transaction
                                    ->opening_bank_user_balance;


                    /*
                    |--------------------------------------------------------------------------
                    | Calculate new closing balances
                    |--------------------------------------------------------------------------
                    */

                    [
                        $closingAccountBalance,
                        $closingUserBalance,
                        $closingBankAccountBalance,
                        $closingBankUserBalance
                    ] = $this->calculateBalances(
                        $type,
                        $sourceType,
                        $amount,
                        $openingAccountBalance,
                        $openingUserBalance,
                        $openingBankAccountBalance,
                        $openingBankUserBalance
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Validate new given_by user
                    |--------------------------------------------------------------------------
                    */

                    $newUser = UserDetail::where(
                        'user_id',
                        $givenBy
                    )
                        ->lockForUpdate()
                        ->first();

                    if (!$newUser) {

                        throw new \Exception(
                            'Given by user not found: ' .
                            $givenBy
                        );
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Validate new bank
                    |--------------------------------------------------------------------------
                    */

                    $newBank = null;

                    if ($sourceType === 'BANK') {

                        $bankName =
                            $data['bank_name']
                            ?? $transaction->bank?->account_name
                            ?? 'Unknown Bank';

                        $newBank = BankDetail::where(
                            'bank_id',
                            $bankId
                        )
                            ->lockForUpdate()
                            ->first();

                        if (!$newBank) {

                            $newBank = BankDetail::create([
                                'bank_id' =>
                                    $bankId,

                                'account_name' =>
                                    $bankName,

                                'ledger_balance' =>
                                    $openingBankAccountBalance,

                                'is_active' =>
                                    true,
                            ]);

                        } else {

                            $newBank->update([
                                'account_name' =>
                                    $bankName,
                            ]);
                        }
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Restore old user balance
                    |--------------------------------------------------------------------------
                    |
                    | Put old user's balance back to the transaction's
                    | opening account balance before applying new values.
                    |
                    */

                    if ($oldUser) {

                        $oldUser->update([
                            'rak_cash_balance' =>
                                $oldOpeningAccountBalance
                        ]);
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Restore old bank balance
                    |--------------------------------------------------------------------------
                    */

                    if ($oldBank) {

                        $oldBank->update([
                            'ledger_balance' =>
                                $oldOpeningBankBalance
                        ]);
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Update transaction
                    |--------------------------------------------------------------------------
                    */

                    $updateData = $data;

                    // bank_name belongs to bank_details, not cash_txn_details.
                    unset($updateData['bank_name']);

                    $updateData['type'] =
                        $type;

                    $updateData['given_by'] =
                        $givenBy;

                    $updateData['amount'] =
                        $amount;

                    $updateData[
                        'opening_account_balance'
                    ] =
                        $openingAccountBalance;

                    $updateData[
                        'opening_user_balance'
                    ] =
                        $openingUserBalance;

                    $updateData[
                        'opening_bank_account_balance'
                    ] =
                        $openingBankAccountBalance;

                    $updateData[
                        'opening_bank_user_balance'
                    ] =
                        $openingBankUserBalance;

                    $updateData[
                        'closing_account_balance'
                    ] =
                        $closingAccountBalance;

                    $updateData[
                        'closing_user_balance'
                    ] =
                        $closingUserBalance;

                    $updateData[
                        'closing_bank_account_balance'
                    ] =
                        $closingBankAccountBalance;

                    $updateData[
                        'closing_bank_user_balance'
                    ] =
                        $closingBankUserBalance;

                    $updateData[
                        'balance'
                    ] =
                        $closingAccountBalance;

                    $transaction->update(
                        $updateData
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Update new user rak_cash_balance
                    |--------------------------------------------------------------------------
                    */

                    $newUser->update([
                        'rak_cash_balance' =>
                            $closingAccountBalance
                    ]);


                    /*
                    |--------------------------------------------------------------------------
                    | Update new bank balance
                    |--------------------------------------------------------------------------
                    */

                    if ($newBank) {

                        $newBank->update([
                            'ledger_balance' =>
                                $closingBankAccountBalance
                        ]);
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Add new images
                    |--------------------------------------------------------------------------
                    */

                    if ($request->hasFile('images')) {

                        foreach (
                            $request->file('images')
                            as $image
                        ) {

                            if (!$image->isValid()) {
                                continue;
                            }

                            $path = $image->store(
                                'cash_txn_images',
                                'public'
                            );

                            CashTxnImage::create([
                                'txn_id' =>
                                    $transaction->txn_id,

                                'image_url' =>
                                    $path,

                                'added_at' =>
                                    now(),
                            ]);
                        }
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Main image
                    |--------------------------------------------------------------------------
                    */

                    $transaction->refresh();

                    if (
                        empty(
                            $transaction->image_url
                        )
                    ) {

                        $firstImage =
                            $transaction
                                ->images()
                                ->orderBy(
                                    'image_id',
                                    'asc'
                                )
                                ->first();

                        if ($firstImage) {

                            $transaction->update([
                                'image_url' =>
                                    $firstImage->image_url
                            ]);
                        }
                    }


                    $transaction->refresh();

                    $transaction->load([
                        'images',
                        'bank',
                        'givenByUser',
                        'givenToUser'
                    ]);

                    return $transaction;
                }
            );


            $this->addImageUrls($result);

            return response()->json([
                'success' => true,
                'message' =>
                    'Cash transaction updated successfully',
                'data' => $result
            ], 200);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Failed to update cash transaction',
            ], 500);
        }
    }


    /**
     * ============================================================
     * ADD IMAGES TO EXISTING TRANSACTION
     * ============================================================
     *
     * POST
     * /api/v1/cash-txn-details/{id}/images
     */
    public function addImages(
        Request $request,
        $id
    ): JsonResponse {

        $validator = Validator::make(
            $request->all(),
            [
                'images' => [
                    'required',
                    'array',
                    'min:1'
                ],

                'images.*' => [
                    'required',
                    'image',
                    'mimes:jpg,jpeg,png,webp',
                    'max:5120'
                ],
            ]
        );

        if ($validator->fails()) {

            return response()->json([
                'success' => false,
                'message' =>
                    'Image validation failed',
                'errors' =>
                    $validator->errors()
            ], 422);
        }

        try {

            $transaction =
                CashTxnDetail::where(
                    'txn_id',
                    $id
                )->first();

            if (!$transaction) {

                return response()->json([
                    'success' => false,
                    'message' =>
                        'Cash transaction not found'
                ], 404);
            }

            // A non-head may only attach images to an entry they are a party to.
            if ($denied = $this->forbidUnlessParty($request, $transaction->sender_id, $transaction->recipient_id)) {
                return $denied;
            }


            DB::transaction(function () use (
                $request,
                $transaction
            ) {

                foreach (
                    $request->file('images')
                    as $image
                ) {

                    if (!$image->isValid()) {
                        continue;
                    }

                    $path = $image->store(
                        'cash_txn_images',
                        'public'
                    );

                    CashTxnImage::create([
                        'txn_id' =>
                            $transaction->txn_id,

                        'image_url' =>
                            $path,

                        'added_at' =>
                            now(),
                    ]);


                    /*
                    |--------------------------------------------------------------------------
                    | If main image is empty, use first uploaded image
                    |--------------------------------------------------------------------------
                    */

                    if (
                        empty(
                            $transaction->image_url
                        )
                    ) {

                        $transaction->update([
                            'image_url' =>
                                $path
                        ]);
                    }
                }
            });


            $transaction->refresh();

            $transaction->load([
                'images',
                'bank',
                'givenByUser',
                'givenToUser'
            ]);

            $this->addImageUrls($transaction);

            return response()->json([
                'success' => true,
                'message' =>
                    'Images added successfully',
                'data' => $transaction
            ], 200);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Failed to add images',
            ], 500);
        }
    }


    /**
     * ============================================================
     * DELETE CASH TRANSACTION
     * ============================================================
     */
    public function destroy($id): JsonResponse
    {
        try {

            $transaction =
                CashTxnDetail::with('images')
                    ->where(
                        'txn_id',
                        $id
                    )
                    ->first();

            if (!$transaction) {

                return response()->json([
                    'success' => false,
                    'message' =>
                        'Cash transaction not found'
                ], 404);
            }


            DB::transaction(function () use (
                $transaction
            ) {

                /*
                |--------------------------------------------------------------------------
                | Restore user opening balance
                |--------------------------------------------------------------------------
                */

                $user = UserDetail::where(
                    'user_id',
                    $transaction->given_by
                )
                    ->lockForUpdate()
                    ->first();

                if ($user) {

                    $user->update([
                        'rak_cash_balance' =>
                            $transaction
                                ->opening_account_balance
                    ]);
                }


                /*
                |--------------------------------------------------------------------------
                | Restore bank opening balance
                |--------------------------------------------------------------------------
                */

                if (
                    $transaction->souce_type === 'BANK' &&
                    $transaction->bank_id
                ) {

                    $bank = BankDetail::where(
                        'bank_id',
                        $transaction->bank_id
                    )
                        ->lockForUpdate()
                        ->first();

                    if ($bank) {

                        $bank->update([
                            'ledger_balance' =>
                                $transaction
                                    ->opening_bank_account_balance
                        ]);
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Delete physical images
                |--------------------------------------------------------------------------
                */

                foreach (
                    $transaction->images
                    as $image
                ) {

                    if (
                        $image->image_url &&
                        Storage::disk('public')
                            ->exists(
                                $image->image_url
                            )
                    ) {

                        Storage::disk('public')
                            ->delete(
                                $image->image_url
                            );
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Delete image records
                |--------------------------------------------------------------------------
                */

                $transaction->images()->delete();


                /*
                |--------------------------------------------------------------------------
                | Delete transaction
                |--------------------------------------------------------------------------
                */

                $transaction->delete();
            });


            return response()->json([
                'success' => true,
                'message' =>
                    'Cash transaction and related data deleted successfully'
            ], 200);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Failed to delete cash transaction',
            ], 500);
        }
    }


    /**
     * ============================================================
     * DELETE ONE IMAGE
     * ============================================================
     *
     * DELETE
     * /api/v1/cash-txn-images/{imageId}
     */
    public function deleteImage(
        Request $request,
        $imageId
    ): JsonResponse {

        try {

            $image =
                CashTxnImage::find($imageId);

            if (!$image) {

                return response()->json([
                    'success' => false,
                    'message' =>
                        'Image not found'
                ], 404);
            }


            $transaction =
                CashTxnDetail::where(
                    'txn_id',
                    $image->txn_id
                )->first();

            // A non-head may only remove images from an entry they are a party to.
            if ($denied = $this->forbidUnlessParty($request, $transaction?->sender_id, $transaction?->recipient_id)) {
                return $denied;
            }


            /*
            |--------------------------------------------------------------------------
            | Delete file
            |--------------------------------------------------------------------------
            */

            if (
                $image->image_url &&
                Storage::disk('public')
                    ->exists(
                        $image->image_url
                    )
            ) {

                Storage::disk('public')
                    ->delete(
                        $image->image_url
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | Delete image record
            |--------------------------------------------------------------------------
            */

            $image->delete();


            /*
            |--------------------------------------------------------------------------
            | Set another image as main image
            |--------------------------------------------------------------------------
            */

            if ($transaction) {

                $nextImage =
                    CashTxnImage::where(
                        'txn_id',
                        $transaction->txn_id
                    )
                        ->orderBy(
                            'image_id',
                            'asc'
                        )
                        ->first();

                $transaction->update([
                    'image_url' =>
                        $nextImage
                            ? $nextImage->image_url
                            : null
                ]);
            }


            return response()->json([
                'success' => true,
                'message' =>
                    'Image deleted successfully'
            ], 200);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Failed to delete image',
            ], 500);
        }
    }


    /**
     * ============================================================
     * BALANCE CALCULATION
     * ============================================================
     */
    private function calculateBalances(
        string $type,
        string $sourceType,
        float $amount,
        float $openingAccountBalance,
        float $openingUserBalance,
        float $openingBankAccountBalance,
        float $openingBankUserBalance
    ): array {

        $closingAccountBalance =
            $openingAccountBalance;

        $closingUserBalance =
            $openingUserBalance;

        $closingBankAccountBalance =
            $openingBankAccountBalance;

        $closingBankUserBalance =
            $openingBankUserBalance;


        /*
        |--------------------------------------------------------------------------
        | CASH
        |--------------------------------------------------------------------------
        */

        if ($type === 'INCOME') {

            $closingAccountBalance =
                $openingAccountBalance +
                $amount;

            $closingUserBalance =
                $openingUserBalance -
                $amount;
        }

        elseif ($type === 'EXPENSE') {

            $closingAccountBalance =
                $openingAccountBalance -
                $amount;

            $closingUserBalance =
                $openingUserBalance +
                $amount;
        }


        /*
        |--------------------------------------------------------------------------
        | BANK
        |--------------------------------------------------------------------------
        */

        if ($sourceType === 'BANK') {

            if ($type === 'INCOME') {

                $closingBankAccountBalance =
                    $openingBankAccountBalance +
                    $amount;

                $closingBankUserBalance =
                    $openingBankUserBalance -
                    $amount;
            }

            elseif ($type === 'EXPENSE') {

                $closingBankAccountBalance =
                    $openingBankAccountBalance -
                    $amount;

                $closingBankUserBalance =
                    $openingBankUserBalance +
                    $amount;
            }
        }


        return [
            $closingAccountBalance,
            $closingUserBalance,
            $closingBankAccountBalance,
            $closingBankUserBalance
        ];
    }


    /**
     * ============================================================
     * STORE VALIDATOR
     * ============================================================
     */
    private function storeValidator(
        Request $request
    ): \Illuminate\Contracts\Validation\Validator {

        return Validator::make(
            $request->all(),
            [

                'type' => [
                    'required',
                    'in:INCOME,EXPENSE,AUTO_ENTRY,CASH_TO_GOLD,PURCHASE_GOLD,SALE_GOLD,AMOUNT_TRANSFER,GOLD_TO_CASH,INTERNAL_TRANSFER,IN_CASH_CONVERTER,OUT_CASH_CONVERTER,CashToGold,CASH_LOAN'
                ],

                'given_to' =>
                    'required|integer',

                'given_by' =>
                    'required|integer',

                'category_id' =>
                    'nullable|integer',

                'amount' =>
                    'required|numeric|min:0',

                'opening_account_balance' =>
                    'required|numeric',

                'opening_user_balance' =>
                    'required|numeric',

                'opening_bank_account_balance' =>
                    'nullable|numeric',

                'opening_bank_user_balance' =>
                    'nullable|numeric',

                'souce_type' => [
                    'required',
                    'in:CASH_ON_HAND,BANK'
                ],

               'bank_id' => [
    'nullable',
    'integer',
    'required_if:souce_type,BANK',
],

'bank_name' => [
    'nullable',
    'string',
    'max:150',
    'required_if:souce_type,BANK',
],

'opening_bank_account_balance' => [
    'nullable',
    'numeric',
    'required_if:souce_type,BANK',
],

                'remarks' =>
                    'nullable|string|max:5000',

                'remainder' =>
                    'nullable|string|max:1500',

                'remainder_at' =>
                    'nullable|date',

                'added_by' =>
                    'required|integer',

                'is_active' =>
                    'nullable|boolean',

                'is_hidden' =>
                    'nullable|boolean',

                'is_show_to_all' =>
                    'nullable|boolean',

                'amount_transfer_id' =>
                    'nullable|integer',

                'cash_to_gold_id' =>
                    'nullable|integer',

                'stock_id' =>
                    'nullable|integer',

                'amnt_transfer_from_head' =>
                    'nullable|boolean',

                'internal_type' =>
                    'nullable|string',

                'retailer_id' =>
                    'nullable|integer',

                'retailer_ob_cash_balance' =>
                    'nullable|numeric',

                'retailer_ob_rtgs_balance' =>
                    'nullable|numeric',

                'txn_type' => [
                    'nullable',
                    'in:NORMAL,ATTENDANCE'
                ],

                'bank_entry_date' =>
                    'nullable|date',

                'machine_vendor_id' =>
                    'nullable|integer',

                'machine_vendor_ob_cash_balance' =>
                    'nullable|numeric',

                'machine_vendor_ob_rtgs_balance' =>
                    'nullable|numeric',

                'is_bill_cash' =>
                    'nullable|boolean',

                'is_payment_cash' =>
                    'nullable|boolean',

                'is_customer_affect' =>
                    'nullable|boolean',

                'is_need_receipt' =>
                    'nullable|boolean',

                'bill_payment_cash_type' => [
                    'nullable',
                    'in:ON_SPOT_NILL,ON_ACCOUNTABLE,PARTIAL_PAYMENT'
                ],

                'partial_amount' =>
                    'nullable|numeric',

                'actual_amount' =>
                    'nullable|numeric',

                'receipt_cash_txn_id' =>
                    'nullable|integer',

                'given_by_arithmetic_operation' => [
                    'nullable',
                    'in:+,-'
                ],

                'given_to_arithmetic_operation' => [
                    'nullable',
                    'in:+,-'
                ],

                'cash_loan_type' => [
                    'nullable',
                    'in:cash_loan_taken,cash_loan_given,interest_payment,interest_receipt'
                ],

                'per_gram_cash' =>
                    'nullable|numeric',

                'over_all_bill_id' =>
                    'nullable|integer',

                'estimate_retailer_bill_id' =>
                    'nullable|integer',

                'estimate_metal_bill_id' =>
                    'nullable|integer',

                'is_admin_head_entry' =>
                    'nullable|boolean',

                'admin_head_txn_id' =>
                    'nullable|integer',

                'images' =>
                    'nullable|array',

                'images.*' => [
                    'image',
                    'mimes:jpg,jpeg,png,webp',
                    'max:5120'
                ],
            ]
        );
    }


    /**
     * ============================================================
     * UPDATE VALIDATOR
     * ============================================================
     */
    private function updateValidator(
        Request $request,
        $id
    ): \Illuminate\Contracts\Validation\Validator {

        return Validator::make(
            $request->all(),
            [

                'type' => [
                    'sometimes',
                    'in:INCOME,EXPENSE,AUTO_ENTRY,CASH_TO_GOLD,PURCHASE_GOLD,SALE_GOLD,AMOUNT_TRANSFER,GOLD_TO_CASH,INTERNAL_TRANSFER,IN_CASH_CONVERTER,OUT_CASH_CONVERTER,CashToGold,CASH_LOAN'
                ],

                'given_to' =>
                    'sometimes|integer',

                'given_by' =>
                    'sometimes|integer',

                'category_id' =>
                    'nullable|integer',

                'amount' =>
                    'sometimes|numeric|min:0',

                'opening_account_balance' =>
                    'sometimes|numeric',

                'opening_user_balance' =>
                    'sometimes|numeric',

                'opening_bank_account_balance' =>
                    'nullable|numeric',

                'opening_bank_user_balance' =>
                    'nullable|numeric',

                'souce_type' => [
                    'sometimes',
                    'in:CASH_ON_HAND,BANK'
                ],

                'bank_id' => [
                    'nullable',
                    'integer',
                    'required_if:souce_type,BANK',
                ],

                'bank_name' => [
                    'nullable',
                    'string',
                    'max:150',
                    'required_if:souce_type,BANK',
                ],

                'opening_bank_account_balance' => [
                    'nullable',
                    'numeric',
                    'required_if:souce_type,BANK',
                ],

                'remarks' =>
                    'nullable|string|max:5000',

                'remainder' =>
                    'nullable|string|max:1500',

                'remainder_at' =>
                    'nullable|date',

                'added_by' =>
                    'sometimes|integer',

                'is_active' =>
                    'sometimes|boolean',

                'is_hidden' =>
                    'sometimes|boolean',

                'is_show_to_all' =>
                    'sometimes|boolean',

                'amount_transfer_id' =>
                    'nullable|integer',

                'cash_to_gold_id' =>
                    'nullable|integer',

                'stock_id' =>
                    'nullable|integer',

                'amnt_transfer_from_head' =>
                    'sometimes|boolean',

                'internal_type' =>
                    'nullable|string',

                'retailer_id' =>
                    'nullable|integer',

                'retailer_ob_cash_balance' =>
                    'nullable|numeric',

                'retailer_ob_rtgs_balance' =>
                    'nullable|numeric',

                'txn_type' =>
                    'sometimes|in:NORMAL,ATTENDANCE',

                'bank_entry_date' =>
                    'nullable|date',

                'machine_vendor_id' =>
                    'nullable|integer',

                'machine_vendor_ob_cash_balance' =>
                    'nullable|numeric',

                'machine_vendor_ob_rtgs_balance' =>
                    'nullable|numeric',

                'is_bill_cash' =>
                    'nullable|boolean',

                'is_payment_cash' =>
                    'nullable|boolean',

                'is_customer_affect' =>
                    'nullable|boolean',

                'is_need_receipt' =>
                    'nullable|boolean',

                'bill_payment_cash_type' =>
                    'nullable|in:ON_SPOT_NILL,ON_ACCOUNTABLE,PARTIAL_PAYMENT',

                'partial_amount' =>
                    'nullable|numeric',

                'actual_amount' =>
                    'nullable|numeric',

                'receipt_cash_txn_id' =>
                    'nullable|integer',

                'given_by_arithmetic_operation' =>
                    'nullable|in:+,-',

                'given_to_arithmetic_operation' =>
                    'nullable|in:+,-',

                'cash_loan_type' =>
                    'nullable|in:cash_loan_taken,cash_loan_given,interest_payment,interest_receipt',

                'per_gram_cash' =>
                    'nullable|numeric',

                'over_all_bill_id' =>
                    'nullable|integer',

                'estimate_retailer_bill_id' =>
                    'nullable|integer',

                'estimate_metal_bill_id' =>
                    'nullable|integer',

                'is_admin_head_entry' =>
                    'nullable|boolean',

                'admin_head_txn_id' =>
                    'nullable|integer',

                'images' =>
                    'nullable|array',

                'images.*' => [
                    'image',
                    'mimes:jpg,jpeg,png,webp',
                    'max:5120'
                ],
            ]
        );
    }


    /**
     * ============================================================
     * CONVERT NULL STRINGS
     * ============================================================
     */
    private function convertNullStringsToNull(
        Request $request
    ): void {

        $fields = [
            'category_id',
            'bank_id',
            'balance',
            'opening_bank_account_balance',
            'opening_bank_user_balance',
            'remarks',
            'remainder',
            'remainder_at',
            'amount_transfer_id',
            'cash_to_gold_id',
            'stock_id',
            'internal_type',
            'retailer_id',
            'retailer_ob_cash_balance',
            'retailer_ob_rtgs_balance',
            'bank_entry_date',
            'machine_vendor_id',
            'machine_vendor_ob_cash_balance',
            'machine_vendor_ob_rtgs_balance',
            'is_bill_cash',
            'is_payment_cash',
            'is_customer_affect',
            'is_need_receipt',
            'bill_payment_cash_type',
            'partial_amount',
            'actual_amount',
            'receipt_cash_txn_id',
            'given_by_arithmetic_operation',
            'given_to_arithmetic_operation',
            'cash_loan_type',
            'per_gram_cash',
            'over_all_bill_id',
            'estimate_retailer_bill_id',
            'estimate_metal_bill_id',
            'admin_head_txn_id',
        ];

        foreach ($fields as $field) {

            if (!$request->has($field)) {
                continue;
            }

            $value = $request->input($field);

            if (
                $value === '' ||
                $value === 'null' ||
                $value === 'NULL'
            ) {

                $request->merge([
                    $field => null
                ]);
            }
        }
    }


    /**
     * ============================================================
     * IMAGE URL HELPER
     * ============================================================
     */
    private function addImageUrls(
        CashTxnDetail $transaction
    ): void {

        $transaction->image_full_url =
            $transaction->image_url
                ? asset(
                    'storage/' .
                    $transaction->image_url
                )
                : null;

        foreach (
            $transaction->images
            as $image
        ) {

            $image->image_full_url =
                asset(
                    'storage/' .
                    $image->image_url
                );
        }
    }

    /**
     * Edit a Cash In / Cash Out / Cash Auto Entry entry — PUT /cash-txn-details/{id}
     * (heads only, BACKEND_TODO §17). Corrects both parties' balances, the
     * bank and every later entry's frozen snapshots; see CashTxnEditService.
     */
    public function editEntry(Request $request, $id, CashTxnEditService $editService): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => ['sometimes', 'numeric', 'min:0.01', 'regex:/^\d+(\.\d{1,2})?$/'],
            'payment_method' => 'sometimes|string|in:CASH_ON_HAND,BANK',
            'bank_account_id' => 'nullable|integer|exists:bank_details,bank_id',
            'category_id' => 'nullable|integer|exists:cash_categories,category_id',
            'remarks' => 'nullable|string|max:5000',
            'created_at' => 'sometimes|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $transaction = $editService->edit((int) $id, $validator->validated(), $this->actingUserId($request));
            $this->addImageUrls($transaction);
            $transaction->setAttribute('edit_blocked_reason', null);

            return response()->json([
                'success' => true,
                'message' => 'Cash transaction updated successfully',
                'data' => $transaction,
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['success' => false, 'message' => 'Cash transaction not found'], 404);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('CashTxnDetailController::editEntry failed', ['txn_id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update the cash transaction.',
            ], 500);
        }
    }

    /**
     * Post Income Cash/Bank Transaction (IN)
     */
    public function postIncome(StoreCashTxnDetailRequest $request): JsonResponse
    {
        try {
            $addedBy = $this->actingUserId($request);
            $txn = $this->service->storeIncome($request->validated(), $addedBy);

            return response()->json([
                'success' => true,
                'message' => 'Income Cash Transaction Created Successfully',
                'data' => $txn,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('CashTxnDetailController::postIncome failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to record income transaction.',
            ], 500);
        }
    }

    /**
     * Post Expense Cash/Bank Transaction (OUT)
     */
    public function postExpense(StoreCashTxnDetailRequest $request): JsonResponse
    {
        try {
            $addedBy = $this->actingUserId($request);
            $txn = $this->service->storeExpense($request->validated(), $addedBy);

            return response()->json([
                'success' => true,
                'message' => 'Expense Cash Transaction Created Successfully',
                'data' => $txn,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('CashTxnDetailController::postExpense failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to record expense transaction.',
            ], 500);
        }
    }

    /**
     * ============================================================
     * CREATE AUTO ENTRY (Multiple Rows)
     * ============================================================
     */
    public function autoEntry(
        \App\Http\Requests\StoreCashAutoEntryRequest $request,
        \App\Services\CashAutoEntryService $service
    ): \Illuminate\Http\JsonResponse {
        try {
            $transactions = $service->store($request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Cash auto entry transactions created successfully.',
                'data' => $transactions
            ], 201);
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create cash auto entry transactions',
            ], 500);
        }
    }
}