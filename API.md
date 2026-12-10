# SchainsERP API Reference

Every endpoint of the Laravel backend (`schainbackend/`), from `routes/api.php` (the app) and `routes/admin.php` (the admin console). It was written from the route list, the controllers, the form requests and the middleware as they stood on 2026-12-10: **189 routes**.

* **Base URL:** `http://127.0.0.1:8000/api/v1` locally. Every path below is relative to it.
* **Format:** JSON in and out. Endpoints that take images take `multipart/form-data`.
* **Not covered:** `routes/web.php`, `routes/console.php`, and the L5-Swagger UI at `/api/documentation`. That UI only describes 11 old paths, so this file is the reference to use.

To check this file against the code: `php artisan route:list --path=api`.

---

## Contents

1. [Conventions](#1-conventions)
2. [Authentication and guards](#2-authentication-and-guards)
3. [App API](#3-app-api-routesapiphp)
   * [Auth](#31-auth) · [Users](#32-users) · [Roles, items, mappings](#33-roles-items-and-mappings) · [Setup](#34-setup-screens) · [Stock entries](#35-stock-entries) · [Gold and cash conversions](#36-gold-and-cash-conversions) · [Corrections](#37-corrections) · [Cash management](#38-cash-management) · [Stock lookups](#39-stock-lookups) · [Reports](#310-reports) · [Company group](#311-company-group-pages) · [Other](#312-orders-reminders-phone-book-logs-column-preferences)
4. [Admin console API](#4-admin-console-api-routesadminphp)
5. [Enumerations](#5-enumerations)
6. [Known gaps](#6-known-gaps)

---

## 1. Conventions

### Response envelope

Nearly every endpoint answers in this shape:

```json
{ "success": true, "message": "Human readable text", "data": { } }
```

On failure, `success` is `false`. A validation failure also carries `errors`, keyed by field:

```json
{ "success": false, "message": "Validation failed", "errors": { "phone_no": ["The phone no has already been taken."] } }
```

Exceptions to the envelope:

* `GET /report/cash-transactions-obcb` returns `parameters: { count, content }` instead of `data`.
* The CSV exports (`…/export`) return a file (`text/csv`), not JSON.

### Status codes

| Code | Meaning here |
|---|---|
| 200 | OK (reads, updates, deletes) |
| 201 | Created (stores and every stock / cash entry) |
| 400 | A required query parameter is missing on some lookups (`available-metals`, `available-lots`) |
| 401 | No token, an expired or revoked token, or the session was ended because the role or admin account was switched off. Sign in again. |
| 403 | Signed in but not allowed: wrong role, permission switched off, or someone else's records |
| 404 | Record not found |
| 422 | Validation failed, including a missing or wrong password on a password-guarded route |
| 429 | Too many tries. A `Retry-After` header gives the seconds to wait. |
| 500 | Server error. The body has a generic message; details go to the Laravel log. |

### Types used in the tables

* **date:** anything PHP parses, e.g. `2026-12-10`. Where the rule says **Y-m-d**, only that form is accepted.
* **datetime:** `Y-m-d H:i:s`.
* **bool:** `true` / `false`, `1` / `0`, or `"1"` / `"0"` (multipart).
* **id:** an integer. `user_id` means a `user_details.user_id`, `item_id` an `items.item_id`.
* `items[]` / `items.*.x` means an array of objects, each with field `x`.
* **Req:** ✓ required, ○ optional, *cond* required in some cases (explained in the notes).

---

## 2. Authentication and guards

### Two sign-ins, two kinds of token

| | App | Admin console |
|---|---|---|
| Accounts | `user_details` (heads, employees, …) | `admins` (one admin) |
| Sign in | `POST /login` | `POST /admin/login` |
| Token | Passport bearer token, no scopes | Passport bearer token with the `admin` scope |
| Lifetime | 24 hours | 24 hours |
| Used on | every route not under `/admin` | every route under `/admin` |

Send the token as `Authorization: Bearer <token>`. The tokens never cross: an app token on an admin route is a 401 or 403, and the other way round.

### Guards on each route

Each endpoint's **Guards** column lists the checks below, beyond the token itself. Every app route except `POST /login` runs `auth:api` + `app.session`; every admin route except `POST /admin/login` runs `auth:admin` + `admin.session` + `admin.audit`.

| Guard | What it checks | On failure |
|---|---|---|
| `app.session` | The user's role is still active. If it was switched off, the token is revoked. | 401 |
| `admin.session` | The token carries the `admin` scope and the admin account is active. | 403 (no scope) / 401 (deactivated) |
| `admin.audit` | Not a check: records successful console changes in `system_logs`. | — |
| **head** (`head.only`) | The user's role is HEAD. | 403 "Only a head can make this change." |
| **act-as-head** (`act.as.head`) | The user is a HEAD or has `is_act_as_head_enabled`. Every stock and cash entry needs it. | 403 |
| **perm:**`flag` (`user.permission`) | The named permission flag is on for the user. | 403 |
| **login-pw** (`login.password`) | Body field `current_password` is the user's own login password. Every app delete has it. | 422 on `current_password`; 429 after 5 wrong tries (5-minute lock) |
| **special-pw** (`special.password`) | Header `X-Special-Password` is the admin's special password. | 422 on `special_password`; 429 after 5 wrong tries (5-minute lock) |
| **special-pw if** `fields` | As **special-pw**, but only when one of the listed body fields is sent (an empty list counts as sent). | as above |
| **company-pw** (`company.password`) | Header `X-Special-Password` matches the special password of **any** active admin. Used by the app's company pages. | 422 on `special_password`; 429 after 5 wrong tries |
| `user.profile` | Applies the role's user-form profile on admin user create / update (see [§4.2](#42-users)). | 422 for a role nobody may be given |
| `quick.add.customer` | The app's user create may only add a CUSTOMER mapped to the caller. | 403 |

### Record scoping in the app

A user who is not a HEAD and can't act as head only sees their own records:

* List endpoints that take a user parameter (`head_id`, `employee_id`, `user_id`, …) refuse any value but the caller's own id (403).
* The balance reports (Items OB CB, Consolidated and their exports) allow another user's id **only for a HEAD**.
* Cash listings show only entries the caller is a party to.

### Rate limits

* `POST /admin/login`: 5 a minute per user name and IP, and 20 a minute per IP (429).
* `PUT /admin/account/*`: 6 a minute.
* `POST /login` (app): no limit at present. See [Known gaps](#6-known-gaps).

---

## 3. App API (`routes/api.php`)

### 3.1 Auth

| Method | Path | Guards | Notes |
|---|---|---|---|
| POST | `/login` | none | Body: `user_name` ✓, `password` ✓. Returns `data: { user, token, token_type: "Bearer" }`. 401 for wrong credentials; 403 for a switched-off account or role. |
| POST | `/logout` | | Revokes the current token. |
| GET | `/me` | | The signed-in user with its `role`. Call it on start-up to check the token. |

### 3.2 Users

Creating and editing users belongs to the console ([§4.2](#42-users)). The app can only list users, add a customer from the Stock screen, and edit customer comments.

| Method | Path | Guards | Notes |
|---|---|---|---|
| GET | `/user-details` | | Query below. Returns an array of `{ id, full_name, type, role, category_name, phone_number, user_name, role_id, is_salary_person, per_day_salary, … }`. Balances are included only for heads, or on the caller's own row. |
| GET | `/user-details/{id}` | | One user. |
| POST | `/user-details` | act-as-head, `quick.add.customer` | "Add Retailer" on the Stock screen. `role_id` must be CUSTOMER; `head_mappings` may only name the caller; no `cash_head_mappings`, no `is_act_as_head_enabled`. Same body rules as the console's create ([§4.2](#42-users)). |
| PUT/PATCH | `/user-details/{id}/update-cc` | act-as-head | Body: `customer_commants` ○ (string, ≤1500). The spelling matches the column. |

`GET /user-details` query:

| Param | Type | Meaning |
|---|---|---|
| `mapped_only` | bool | Only the caller and the users mapped to them (the Stock screen's pickers). Ignores `head_id`, `all` and `unfiltered`. |
| `head_id` | id | List the users mapped to this head instead of the caller's. |
| `module` | string | `stock` (default) or `cash`: which mapping table decides "mapped". |
| `all` / `unfiltered` | bool | Every user, not only mapped ones. |
| `type` | string | Role name, e.g. `EMPLOYEE`, `HEAD`. An unknown role returns none. |

### 3.3 Roles, items and mappings

Reads are open to every signed-in user, because the screens' dropdowns need them. Changes are for heads, or in the console.

| Method | Path | Guards | Notes |
|---|---|---|---|
| GET | `/roles` | | Every role. |
| GET | `/roles/{id}` | | |
| GET | `/items` | | Sorted by `order_no`, then name. Every item dropdown follows this order, so don't re-sort. Query: `mapped_only` (bool): only items the caller holds. |
| GET | `/items/{id}` | | |
| GET | `/head-employee-mappings` | | Query: `employee_is_active`, `head_is_active` (bool). |
| GET | `/cash-head-employee-mappings` | | |
| GET | `/cash-head-employee-mappings/{id}` | | |
| GET | `/users-items-mappings` | | A user's item rows (balances per item). |
| GET | `/users-items-mappings/{id}` | | |
| POST | `/users-items-mappings` | head | Body: `item_id` ✓, `user_id` ✓, `is_primary` ✓ (int), `item_grams_total` ○ (string), `item_purity_total` ○ (string), `stone_cost_grand_total` ○, `beads_cost_grand_total` ○, `beads_stone_cost_grand_total` ○, `last_txn_date` ○ (date). |
| PUT/PATCH | `/users-items-mappings/{id}` | head | Same fields, all optional. |
| DELETE | `/users-items-mappings/{id}` | head, login-pw | |

### 3.4 Setup screens

Fitem boxes, customer touch, banks, cash categories and system settings: anyone signed in reads them, a head changes them.

**Fitem boxes**

| Method | Path | Guards | Body |
|---|---|---|---|
| GET | `/fitem-boxes` · `/fitem-boxes/{id}` | | |
| POST | `/fitem-boxes` | head | `box_name` ✓ (≤100), `item_id` ✓, `is_active` ✓ (bool), `added_by` ✓ (id) |
| PUT/PATCH | `/fitem-boxes/{id}` | head | `box_name` ✓, `item_id` ✓, `is_active` ✓, `updated_by` ○ |
| DELETE | `/fitem-boxes/{id}` | head, login-pw | |

**Customer touch**

| Method | Path | Guards | Body |
|---|---|---|---|
| GET | `/customer-touch` · `/customer-touch/{id}` | | |
| POST | `/customer-touch` | head | `item_name` ✓ (≤150), `is_active` ○ |
| PUT/PATCH | `/customer-touch/{id}` | head | `item_name` ○, `is_active` ○ |
| DELETE | `/customer-touch/{id}` | head, login-pw | |
| GET | `/customer-touch-user-mappings` | | Query: `user_id` |
| POST | `/customer-touch-user-mappings` | head | `user_id` ✓, `customer_touch_id` ✓, `is_active` ○ |
| PUT/PATCH | `/customer-touch-user-mappings/{id}` | head | `user_id` ○, `customer_touch_id` ○ (a `customer_touch.item_id`), `is_active` ○ |
| DELETE | `/customer-touch-user-mappings/{id}` | head, login-pw | |

**Banks**

| Method | Path | Guards | Body |
|---|---|---|---|
| GET | `/bank-details` · `/bank-details/{id}` | | |
| POST | `/bank-details` | head | `account_name` ✓ (≤150), `ledger_balance` ○ (number), `is_active` ○ |
| PUT/PATCH | `/bank-details/{id}` | head | same fields, all optional |
| DELETE | `/bank-details/{id}` | head, login-pw | |

**Cash categories**

| Method | Path | Guards | Body |
|---|---|---|---|
| GET | `/cash-categories` | | Query: `limit` |
| GET | `/cash-categories/{id}` | | |
| POST | `/cash-categories` | head | `category_name` ✓ (≤255), `category_type` ○ (`INCOME` / `EXPENSE` / `AUTO_ENTRY`), `is_active` ○ |
| PUT/PATCH | `/cash-categories/{id}` | head | same fields, all optional |
| DELETE | `/cash-categories/{id}` | head, login-pw | |

**System settings**

Settings are key / value pairs, and the value is a JSON array or object. The `per_gram_price` key is refused here (422): it is changed only from Closing Stock.

| Method | Path | Guards | Body |
|---|---|---|---|
| GET | `/settings` | | Every setting. |
| GET | `/settings/{key}` | | |
| POST | `/settings` | head | `setting_key` ✓ (unique, ≤255), `setting_value` ✓ (array), `description` ○ |
| PUT/PATCH | `/settings/{key}` | head | `setting_value` ○ (array), `description` ○ |
| DELETE | `/settings/{key}` | head, login-pw | |

### 3.5 Stock entries

Every entry needs **act-as-head**, and each answers 201 with the created rows in `data`. A request carries one or more lines in `items[]`, and all of them share `given_by` / `given_to`. Cash entries are in [§3.8](#38-cash-management).

**Common line fields.** Most entries accept these on each `items[]` line as well as their own fields:

| Field | Type | Req | Meaning |
|---|---|---|---|
| `item_id` | id | ✓ | The item. |
| `grams` | number > 0 | ✓ | Weight. |
| `remarks` | string ≤5000 | ○ | |
| `item_remarks` | string ≤5000 | ○ | |
| `added_at` | date | ○ | The line's date; otherwise the request's `added_at`, otherwise now. |
| `waste_value`, `wValue`, `purity` | number | ○ | Values the screen worked out. The server recalculates the stored figures. |

| Method | Path | Extra guard | Request |
|---|---|---|---|
| POST | `/stock/out` | | `given_by` ✓, `given_to` ✓, `retailer_id` ○, `added_at` ○, `items[]` ✓: common fields + `touch` ✓ (0–100), `waste_id` ○, `waste_total` ○ (≥0) |
| POST | `/stock/in` | | `given_by` ✓, `given_to` ✓ (≠ `given_by`), `added_at` ○, `items[]` ✓: common + `touch` ✓ (0–100), `waste_id` ○, `waste_total` ○, `stock_in_id` ○ (the OUT row being received) |
| POST | `/stock/gms-out` | | `given_by` ○, `given_to` ✓, `added_at` ○, `items[]` ✓: common + `hall_mark` ✓ (0–100), `stone` ○, `thread` ○, `wastage` ○, `mtouch` ○, `mtouch_wastage` ○ (all ≥0) |
| POST | `/stock/gms-in` | | `given_by` ✓, `given_to` ✓ (≠ `given_by`), `added_at` ○, `items[]` ✓: same lines as GMS Out |
| POST | `/stock/numeric-waste` | | `given_by` ○, `given_to` ✓, `added_at` ○, `items[]` ✓: common + `touch` ✓ (0–100), `no_of_pcs` ✓ (>0), `amount_pcs` ○, `waste_id` ○, `waste_total` ○, `amount` ○ |
| POST | `/stock/numeric-waste-in` | | `given_by` ✓, `given_to` ✓ (≠ `given_by`), `added_at` ○, `items[]` ✓: as Numeric Waste, without `amount` |
| POST | `/fitems` | | `type` ✓ (`IN` / `OUT`), `given_by` ✓, `given_to` ✓ (≠ `given_by`), `added_at` ○, `items[]` ✓: common + `touch` ✓ (0–100), `mtouch` ○ (0–100), `wastage` ○, `box_id` ○, `item_gross_weight` ○, `item_added_gross_grams` ○, `item_no_of_pcs` ○ (int) |
| POST | `/stock/item-change` | perm:`is_item_change_need_shown` | Your own stock only: `user_id`, if sent, must be you (422 otherwise). `added_at` ○, `items[]` ✓: `from_item_id` ✓, `to_item_id` ✓ (≠ from), `grams` ✓, `from_touch` ✓ (0–100), `req_touch` ✓ (0–100), `stock_in_id` ○, `remarks` ○, `item_remarks` ○ |
| POST | `/stock/item-conversion` | perm:`is_item_conversion_need_shown` | Your own stock only, as above. `items[]` ✓: `source_item_id` ✓, `target_item_id` ✓ (≠ source), `source_grams` ✓ (>0), `source_touch` ✓ (0–100), `target_touch` ✓ (>0, ≤100), `stock_in_id` ○, `alloys[]` ○: `alloy_item_id` ✓, `alloy_percentage` ✓ (0–100), `alloy_grams` ✓ (≥0) |
| POST | `/stock/auto-entry` | | Moves stock between two parties in one step. See below. |
| POST | `/stock/hide` | | `stock_ids` ✓ (array of `stock_details.stock_id`). Returns no `data`. |
| POST | `/stock/unhide` | | Same body as hide. |
| POST | `/stock/cash-out` | perm:`is_cash_mngmt_need_to_shown` | `given_to` ✓, `amount` ✓ (>0), `remarks` ○ |

**`POST /stock/auto-entry`.** `type` ✓ picks the pair of parties, and each type requires its own fields:

| `type` | Required fields |
|---|---|
| `EMPTOEMP` | `from_employee`, `to_employee` (different), `emp_item_id1`, `emp_item_id2` |
| `EMPTOHEAD` | `from_employee1`, `to_head` (different), `emp_item_id3`, `head_item_id` |
| `ANOTHERHEADTOEMP` | `from_head`, `to_employee1` (different), `head_item_id1`, `emp_item_id4` |
| `HEADTOHEAD` | `from_head1`, `to_head1` (different), `head_item_id2`, `head_item_id3` |

Optional at the top: `added_at` (datetime), `from_retailer`, `to_retailer`, `from_retailer1`, `to_retailer1`.

`items[]` ✓, each line:

* **Required:** `grams` (>0), `touch` and `to_touch` (1–999), `type` (`NORMAL` / `GMS` / `FITEM`).
* **Optional:** `purity` / `to_purity`, `waste_id` / `to_waste_id`, `waste_total` / `to_waste_total`, `waste_value` / `to_waste_value`, `stone` / `to_stone`, `thread` / `to_thread`, `gms_mtouch` / `to_gms_mtouch`, `gms_mthouch_wastage` / `to_gms_mthouch_wastage` (spelled so), `mtouch` / `to_mtouch`, `box_id`, `remarks`, `item_remarks`, `added_at` (datetime).

### 3.6 Gold and cash conversions

All need **act-as-head** and answer 201. Each takes either JSON or multipart (for `images[]`: jpg / jpeg / png / webp, ≤5 MB each).

**Fields shared by all four**

| Field | Type | Req |
|---|---|---|
| `head_id` | id | ✓ |
| `customer_id` | id | ✓ |
| `touch` | 0–100 | ✓ |
| `total_grams` | number | ✓ |
| `per_gram_cash` | number | ✓ |
| `total_cash` | number | ✓ |
| `remarks` | string ≤5000 | ○ |
| `added_at` | date | ○ |
| `is_rate_avg` | bool | ○ |
| `retailer_id` | id | ○ |
| `images[]` | files | ○ |
| `amount_sources[]` | `{ source: CASH_ON_HAND\|BANK, bank_id (required when BANK), amount > 0 }` | see each endpoint |

| Method | Path | Its own fields |
|---|---|---|
| POST | `/cash-to-gold` | `purity` ✓, `item_id` ✓, `amnt_transfer_to_head` ✓ (bool). `amount_sources` is required when `amnt_transfer_to_head` is true. Minimums: cash and per-gram ≥0.01, grams and purity ≥0.001. |
| POST | `/gold-to-cash` | `total_gold` ✓ (≥0.001). `amount_sources` is always required. |
| POST | `/purchase-gold` | `type` ✓ (`HEAD` / `OUT_CASH_CONVERTER`), `purity` ✓, `item_id` ✓, `amnt_transfer_to_head` ✓, `bank_entry_date` ○, `is_live` ○, `taken_total_cash` ○, `taken_total_grams` ○, `taken_purity` ○. `amount_sources` is required when transferring to the head. |
| POST | `/sale-gold` | `type` ✓ (`SALE_GOLD` / `SALE_GOLD_CASH` / `IN_CASH_CONVERTER`), as Purchase Gold, plus `stock_in_id` ○ |

### 3.7 Corrections

A head corrects an entry by reversing it and posting the corrected one. All four routes need **head**.

| Method | Path | Notes |
|---|---|---|
| GET | `/gold-entries/{id}` | `{id}` is a `cash_to_gold_id`. Returns `data: { record, kind, input, editable_fields, correct_blocked_reason }`. `kind` is `cash_to_gold` / `gold_to_cash` / `purchase` / `sale`. `input` pre-fills the form. A non-null `correct_blocked_reason` means it can't be corrected. |
| POST | `/gold-entries/{id}/correct` | Body: any of the kind's `editable_fields`, checked with that entry's create rules. Fields not in the list are ignored. |
| GET | `/numeric-wastage-entries/{direction}/{id}` | `direction`: `in` (a `stock_in_details` row) or `out` (a `stock_details` row). |
| POST | `/numeric-wastage-entries/{direction}/{id}/correct` | Body: any of `grams`, `touch`, `no_of_pcs`, `amount_pcs`, `waste_total`, `remarks`, `item_remarks`. |

Editable fields per gold kind:

* **cash_to_gold:** `total_cash`, `per_gram_cash`, `total_grams`, `touch`, `purity`, `amount_sources`, `remarks`, `is_rate_avg`.
* **gold_to_cash:** the same, with `total_gold` instead of `purity`.
* **purchase / sale:** the cash_to_gold list, plus `taken_total_cash`, `taken_total_grams`, `taken_purity`, `is_live`, `bank_entry_date`.

### 3.8 Cash management

| Method | Path | Guards | Notes |
|---|---|---|---|
| GET | `/cash-txn-details` | | Every cash entry visible to the caller, newest first, with `images` and an `image_full_url` on each. No paging. |
| GET | `/cash-txn-details/{id}` | | |
| POST | `/cash-txn-details/in` | act-as-head | Income. Body below. |
| POST | `/cash-txn-details/out` | act-as-head | Expense. Body below. |
| POST | `/cash-txn-details/auto-entry` | act-as-head | Several entries at once. Body below. |
| PUT/PATCH | `/cash-txn-details/{id}` | head | Edit an entry: `amount` ○ (>0, ≤2 decimals), `payment_method` ○, `bank_account_id` ○, `category_id` ○, `remarks` ○, `created_at` ○ (date). |
| POST | `/cash-txn-details/{id}/images` | act-as-head | Multipart. `images[]` ✓ (≥1 image, ≤5 MB each). |
| DELETE | `/cash-txn-images/{imageId}` | act-as-head, login-pw | |
| GET | `/cash-txn-details/out-history` | | Query: `head_id` (default: you), `cash_user_id`, `from_date`, `to_date`, `per_page` (15), `page`. |
| GET | `/cash-txn-details/in-history` | | Same query. |
| GET | `/cash-txn-details/print-report` | | Same filters. With `id`, it returns one thermal slip: `{ heading, given_by_name, given_to_name, date, ob_label, ob_amount, bill_no, amount, cb_label, cb_amount, remarks }`. |

**In / Out body** (`StoreCashTxnDetailRequest`):

| Field | Type | Req | Notes |
|---|---|---|---|
| `sender_id` (or `given_by`) | id | ✓ | |
| `recipient_id` (or `given_to`) | id | ✓ | Must differ from the sender. |
| `amount` | number | ✓ | At least 0.01, at most 2 decimals. |
| `payment_method` (or `souce_type`) | `CASH_ON_HAND` / `BANK` | ✓ | |
| `bank_account_id` (or `bank_id`) | id | *cond* | Required when `BANK`. |
| `category_id` | id | ○ | |
| `remarks` | string ≤5000 | ○ | |
| `images[]` | files | ○ | |
| `amnt_transfer_to_head` + `head_id` | bool + id | ○ | When true, the head becomes the sender (`/out`) or the recipient (`/in`). |

**Auto-entry body** (`StoreCashAutoEntryRequest`):

* **Top level:** `type` ✓ (`AUTO_ENTRY` / `EXPENSE` / `INCOME`), `head_id` ✓, `cash_user_id` ✓, `date` ○.
* **`transactions[]` ✓**, each: `amount` ✓ (≥0.01), `category_id` ○, `remarks` ○, `added_at` ○, `date` ○, `images[]` ○.

### 3.9 Stock lookups

These feed the Stock screen's pop-ups and history panels.

| Method | Path | Query | Returns |
|---|---|---|---|
| GET | `/stock-details/history` | `head_id`, `employee_id`, `item_id`, `from_date`, `to_date`, `type`, `page_size` | `{ totals, transactions }` |
| GET | `/stock-details/head-stocks` | `user_id` (default: you), `head_txn_from_date`, `head_txn_from_time` | `{ items, totals, cash_balance, active_orders }` |
| GET | `/stock-details/available-lots` | `user_id` ✓, `item_id` ✓, `date`, `time`, `page_size` (50) | Open IN lots: `stock_id`, `item_id`, `balance`, `grams`, `touch`, `purity`, `added_at`, `party_name`. 400 without `user_id` / `item_id`. |
| GET | `/stock-details/available-metals` | `user_id` ✓, `item_id` ✓ | Metal lots for the pop-up. The item must be listed in the `metal_popup_items` setting (400 otherwise). |
| GET | `/stock-details/cash-transaction-history` | `head_id`, `cash_user_id`, `per_page` (50), `page` | Stock rows made by the conversions (Purchase / Sale Gold, Cash ↔ Gold), paginated. |

### 3.10 Reports

**Stock reports**

| Method | Path | Guards | Query | `data` |
|---|---|---|---|---|
| GET | `/stock/reports/id-wise` | | `stock_id` ✓, `head_id` | `stock_summary`, `lot_details`, `quantity_summary`. 404 for an unknown ID. A non-head must be a party to the entry. |
| GET | `/stock/reports/items-obcb` | | `head_id`, `employee_id`, `item_id`, `from_date`, `from_time`, `to_date`, `to_time`, `type`, `page_no`, `page_size` | `{ total_count, page_no, page_size, records }` |
| GET | `/stock/reports/items-obcb/export` | | as above, plus `columns` | CSV |
| GET | `/stock/reports/consolidated` | | `head_id`, `head_user_id`, `employee_id`, `user_id`, `customer_id`, `retailer_id`, `item_id`, `from_date`, `from_time`, `to_date`, `to_time`, `closing_date`, `closing_time`, `page_size`, `page_no_out`, `page_no_in` | `{ summary, out_details, in_details }` |
| GET | `/stock/reports/consolidated/export` | | as above, plus `columns` | CSV |
| GET | `/stock/reports/item-changes` | perm:`is_item_change_need_shown` | `from_date`, `to_date` (≥ from), `item_id`, `page_no`, `page_size` (≤1000) | `{ total_count, records, totals, pagination }`. Your records plus your mapped employees'. |
| GET | `/stock/reports/item-conversion-groups` | perm:`is_item_conversion_need_shown` | same | `{ total_count, total_conversions, groups, pagination }`, grouped by source → target item |
| GET | `/stock/reports/wastage` | head | `item_id` (a FITEM item), `from_date`, `to_date` (both Y-m-d; From defaults to today, empty To means one day) | `{ kind, item_id, from_date, to_date, out, in, total }`. `total` is OUT − IN. |
| GET | `/stock/reports/gold-wastage` | head | same, for non-FITEM items (GOLD by default) | same |

`columns` on an export is a comma list of column keys, sent when the user customised the table's columns. Without it, the export writes the default file.

**General reports**

| Method | Path | Query | `data` |
|---|---|---|---|
| GET | `/report/one-day-action` | See below. | `{ stock: {…}, cash: {…} }`, or one of them when `section` is set. Each has `total_count`, `records` and `pagination`. |
| GET | `/report/live-metal-balance` | `view_as` / `user_id` (heads only; others always get their own), `date`, `time`, `item_id`, `per_page` | `{ summary, records, pagination }` |
| GET | `/report/daywise-grand` | `from_date`, `to_date`, `page` / `page_no`, `page_size`, `head_user_id`, `employee_id`, `user_id`, `customer_id`, `retailer_id` | `{ total_count, page_no, page_size, records, pagination }` |
| GET | `/report/cash-transactions-obcb` | `type` (one, or a comma list), `category_id`, `cash_main_category_id` (comma list), `bank_id` (comma list), `from_date`, `to_date`, `bank_entry_from_date`, `bank_entry_to_date`, `is_all` (1: up to 5000 rows, no paging), `page_size` (50), `page` | `parameters: { count, content }` (not `data`) |

**One Day Action query** (`OneDayActionFilters`). It covers today when no date is given; `target_date`, if sent, replaces `from_date`; an empty `to_date` means one day.

* **Dates:** `from_date`, `to_date`, `target_date`.
* **Parties:** `employee_id` (entered by), `given_by`, `given_to`, `given_by_given_to`, `retailer_id`, `role_id` (either party has the role).
* **Stock filters:** `item_id`, `type` (`IN` / `OUT`), `stocktype`.
* **Paging:** `section` (`stock` / `cash`), `page_no`, `page_size` (≤1000, default 500).

### 3.11 Company group pages

Every request needs **head** + **company-pw**: send an active admin's special password in `X-Special-Password` on **each** request. The password is never stored.

| Method | Path | Query / Body | `data` |
|---|---|---|---|
| POST | `/company/verify-password` | none | Checks the password only. Used by company pages that aren't built yet. Needs company-pw but not head. |
| GET | `/stock/reports/roles-history` | `role_id` ○ | `{ role, out, in, total }`. `out` and `in` each hold `rows` and their totals. |
| GET | `/stock/reports/customers` | none | Same shape, CUSTOMER role only. |
| GET | `/stock/reports/employees` | none | Same shape, EMPLOYEE role. |
| GET | `/stock/reports/retailers` | none | Same shape, PURCHASE role, with cash. |
| GET | `/stock/reports/complete-history` | `user_id` ○, `from_date` ○ (Y-m-d), `to_date` ○ (Y-m-d, ≥ from) | `{ records, count, totals }` |
| GET | `/stock/reports/closing-stock` | `date` ○ (Y-m-d, default today) | `{ date, per_gram_price, closing, comparison, head_wise, role_cash, role_gold }` |
| PUT | `/stock/reports/closing-stock/per-gram-price` | `date` ○, `per_gram_price` ✓ (>0, ≤2 decimals) | The refreshed report. |
| PUT | `/stock/reports/closing-stock/item-settings` | `date` ○, `items[]` ✓: `item_id` ✓ (distinct), `touch` ○ (0–100, ≤3 decimals) | The refreshed report. |

### 3.12 Orders, reminders, phone book, logs, column preferences

**Orders.** HEAD and EMPLOYEE users see every order. Anyone else sees, and may change, only their own.

| Method | Path | Guards | Notes |
|---|---|---|---|
| GET | `/orders` | | Query: `status`, `customer_id`, `from_date`, `to_date` (≥ from), `page`, `per_page` (≤200). |
| GET | `/orders/{id}` | | |
| POST | `/orders` | perm:`is_create_order_shown` | `customer_id` ✓, `item_id` ✓, `status` ✓, `grams` ○ |
| PUT/PATCH | `/orders/{id}` | | Same fields, all optional. |
| DELETE | `/orders/{id}` | login-pw | |

**Reminders**

| Method | Path | Guards | Body |
|---|---|---|---|
| GET | `/reminders` · `/reminders/{id}` | | |
| POST | `/reminders` | | `description` ✓, `assign_to` ✓ (id), `remainder_at` ○ (date) |
| PUT/PATCH | `/reminders/{id}` | | `description`, `is_completed`, `assign_to`, `remainder_at`, `is_viewed`: all optional |
| DELETE | `/reminders/{id}` | login-pw | |

**Phone book** (read-only in the app)

| Method | Path | Guards | Notes |
|---|---|---|---|
| GET | `/phone-book` | perm:`is_phone_book_need_shown` | Query: `search` (name or phone), `name`, `phone_no`, `role_id`, `is_active`, `sort` (`name` / `phone_no` / `is_active` / `id`; prefix `-` for descending), `per_page` (≤200, default 50), `all` (bool: no paging). Paginated: `data: { current_page, data[], total, per_page, last_page, next_page_url, prev_page_url }`. |
| GET | `/phone-book/{id}` | same | |

**System logs** (HEAD only, checked in the controller: 403 for anyone else)

| Method | Path | Notes |
|---|---|---|
| GET | `/system-logs` | Query: `module`, `action`, `sub_category`, `date` or `from_date` / `start_date`, `to_date` / `end_date`, `user_id`, `customer_id`, `customer_name`, `reference_table`, `reference_id`, `search` / `q`, `sort_by`, `sort_order`, `per_page` / `limit`. |
| GET | `/system-logs/filters` | The values for the filter dropdowns. |
| GET | `/system-logs/{id}` | |

**Column preferences.** Each account's saved table columns. The owner comes from the token.

| Method | Path | Notes |
|---|---|---|
| GET | `/column-preferences` | `data` is an object keyed by table key: `{ "<table-key>": { hidden: [], order: [] } }`. An empty object when nothing is saved. |
| PUT | `/column-preferences/{tableKey}` | `tableKey`: lowercase letters, digits and `-`, up to 80 characters. Body: `hidden` ✓ and `order` ✓, each an array (may be empty) of up to 60 distinct column keys (`A–Z a–z 0–9 _`). |
| DELETE | `/column-preferences/{tableKey}` | Back to the default. No password: this resets a view, it deletes no data. |

---

## 4. Admin console API (`routes/admin.php`)

Everything is under `/admin`. Every route except login needs the admin token, and successful changes are written to the audit log (`system_logs`, module ADMIN).

### 4.1 Auth and account

| Method | Path | Guards | Notes |
|---|---|---|---|
| POST | `/admin/login` | rate limit | Body: `user_name` ✓, `password` ✓. Returns `data: { admin, token, token_type }`. `admin` has `id`, `name`, `user_name`, `is_active`, `last_login_at`, `password_changed_at`, `special_password_changed_at`. |
| POST | `/admin/logout` | | |
| GET | `/admin/me` | | The admin (same fields). |
| PUT | `/admin/account/password` | 6/min | `current_password` ✓, `password` ✓ (≥8) + `password_confirmation`. Must differ from the current password and from the special password. |
| PUT | `/admin/account/special-password` | 6/min | `current_special_password` ✓, `special_password` ✓ (≥6) + `special_password_confirmation`. Must differ from the login password. |

### 4.2 Users

| Method | Path | Guards | Notes |
|---|---|---|---|
| GET | `/admin/user-details` | | As the app's list ([§3.2](#32-users)). |
| GET | `/admin/user-details/{id}` | | |
| POST | `/admin/user-details` | `user.profile`, special-pw if `head_mappings`, `cash_head_mappings`, `head_user_mappings` or `opening_balances` | Create. Multipart when it has images. Body below. |
| PUT/PATCH | `/admin/user-details/{id}` | `user.profile`, special-pw if `head_mappings`, `cash_head_mappings` or `head_user_mappings` | Edit. The same fields, all optional. `head_mappings: null` clears the heads (multipart can't send `[]`). |
| PUT/PATCH | `/admin/user-details/{id}/status` | | `is_active` ✓ (bool). |
| POST | `/admin/user-details/{id}/opening-balance` | special-pw | One opening balance entry, saved at once. Body below. |
| DELETE | `/admin/user-details/{id}` | special-pw | The console has no Delete button; switch the user off instead. |
| GET | `/admin/user-form-profiles` | | For each role, the form sections and permission flags it allows, plus its defaults. The console draws the user form from it. |

**What `user.profile` does to the body.** The role's profile (`App\Support\UserFormProfiles`) decides what is kept:

* Fields and permission flags outside the role's profile are dropped before validation.
* For a role that doesn't sign in (CUSTOMER, SALARY, EMPLOYEE), `name` follows `user_name`, and a new user gets a random password.
* No user can be created as, or moved to, the ADMIN role (422).
* A role marked `lock_role_on_edit` can't be changed (422).

**Create body** (`UserDetailController::store`):

| Field | Rule |
|---|---|
| `name` | ✓ ≤55 (set by the server for roles that don't sign in) |
| `user_name` | ✓ ≤55, unique |
| `password` | ✓ ≥6 unless `new_password` is sent. Confirm with `confirm_password` or `password_confirmation`. |
| `address` ✓ ≤400 · `signature` ✓ ≤45 · `code` ✓ · `proff` ✓ ≤155 · `mailing_name` ✓ · `system_id` ✓ unique | |
| `phone_no` | ✓, exactly 10 digits. Unique across both `phone_no` and `additional_phone_no`. |
| `additional_phone_no` | ○, 10 digits, the same uniqueness (SALARY profile only) |
| `role_id` | ✓ |
| `category_name` | ✓ `GRAMS` / `PURITY` / `BOTH` |
| `remarks` ○ ≤255 · `customer_commants` ○ ≤1500 · `joining_date` ○ date · `aadhar_number` ○ ≤20 | |
| `per_day_salary` | ○ whole rupees, 0–99,999,999 |
| `report_password` | ○ 4–100. Stored hashed and never returned. |
| `alloy_value` | ○ ≥0, ≤3 decimals (EMPLOYEE) |
| `is_outside_vendor` | ○ bool (EMPLOYEE) |
| `profile_image`, `aadhar_image`, `aadhar_back_image`, `image_url` | ○ image ≤5 MB |
| `is_active`, `is_delete`, `is_billable` | ○ bool |
| permission flags | ○ bool: `is_act_as_head_enabled`, `is_cash_mngmt_need_to_shown`, `is_item_change_need_shown`, `is_item_conversion_need_shown`, `is_phone_book_need_shown`, `is_create_order_shown`, `is_salary_person` and the other `is_*` flags in the controller |
| `item_mappings[]` | ○ `{ item_id ✓, is_primary ✓ (int), item_grams_total ○, item_purity_total ○ }` |
| `head_mappings[]` | ○ `{ head_id }`: distinct HEAD users |
| `cash_head_mappings[]` | ○ `{ head_id }`: distinct HEAD users |
| `head_user_mappings[]` | ○ `{ employee_id }` (HEAD profile: the head's links to other heads) |
| `customer_touch_mappings[]` | ○ `{ customer_touch_id ✓ distinct, is_active ○ }` |
| `opening_balances[]` | ○ entries as in the opening balance body below. Saved in the same transaction as the user. |

**Opening balance body**

| Field | Rule |
|---|---|
| `field` | ✓ `ITEM_GRAMS`, `ITEM_PURITY`, `GRAMS`, `PURITY`, `CASH` or `RTGS` |
| `item_id` | Required for `ITEM_GRAMS` / `ITEM_PURITY` |
| `value` | ✓ signed number (a string), up to 12 digits and 4 decimals, not 0. A negative value reduces the balance. |
| `remarks` | ○ ≤500 |

An item entry also moves the user's grams or purity grand total by the same value. The role's form must have that balance section (422 otherwise).

### 4.3 Roles, mappings, items, customer touch, phone book, settings

| Method | Path | Guards | Notes |
|---|---|---|---|
| GET | `/admin/roles` · `/admin/roles/{id}` | | |
| POST | `/admin/roles` | | `role` ✓ (≤50, unique ignoring case), `touch` ○, `added_at` ○, `is_active` ○ |
| PUT/PATCH | `/admin/roles/{id}/status` | special-pw | `is_active` ✓. Switching a role off locks its users out of the app (sign-in 403, open sessions 401). |
| GET | `/admin/head-employee-mappings` | | Query: `employee_is_active`, `head_is_active` |
| POST | `/admin/head-employee-mappings` | special-pw | `employee_id` ✓, `head_ids` ✓ (array of ids) |
| PUT/PATCH | `/admin/head-employee-mappings/{employeeId}` | special-pw | `head_ids` ✓. Replaces the employee's heads. |
| GET | `/admin/cash-head-employee-mappings` · `/{id}` | | |
| POST | `/admin/cash-head-employee-mappings` | special-pw | `head_id` ✓, `employee_id` ✓ |
| PUT/PATCH | `/admin/cash-head-employee-mappings/{id}` | special-pw | `head_id` ○, `employee_id` ○ |
| DELETE | `/admin/cash-head-employee-mappings/{id}` | special-pw | |
| GET | `/admin/items` · `/admin/items/{id}` | | |
| POST | `/admin/items` | | `item_name` ✓ (≤255). Optional: `is_active`, `default_touch`, `item_touch`, `mtouch`, `added_at`, `is_need_fitem_shown`, `is_barcode`, `is_no_barcode`, `order_no` (1–1,000,000, unique; defaults to the next free number). |
| PUT/PATCH | `/admin/items/{id}` | | Same fields, all optional. |
| DELETE | `/admin/items/{id}` | special-pw | Refused while the item is used anywhere: switch it off instead. |
| GET | `/admin/customer-touch` | | |
| POST | `/admin/customer-touch` | | `item_name` ✓, `is_active` ○ |
| PUT/PATCH | `/admin/customer-touch/{id}` | | `item_name` ○, `is_active` ○ |
| DELETE | `/admin/customer-touch/{id}` | special-pw | |
| GET | `/admin/phone-book` | | Same query and paging as the app's ([§3.12](#312-orders-reminders-phone-book-logs-column-preferences)). |
| POST | `/admin/phone-book` | | `name` ✓ (≤55), `phone_no` ✓ (10 digits, unique), `role_id` ✓, `is_active` ○. The console hides this button. |
| PUT/PATCH | `/admin/phone-book/{id}` | | Same fields, all optional. The Active switch uses this. |
| DELETE | `/admin/phone-book/{id}` | special-pw | The console hides this button. |
| GET | `/admin/settings/{key}` | | Read one setting, e.g. `company_name`. |
| POST | `/admin/company/verify-password` | special-pw | Checks the password for company pages that aren't built yet. |
| GET | `/admin/column-preferences` | | As in the app, for the admin's own account. |
| PUT | `/admin/column-preferences/{tableKey}` | | |
| DELETE | `/admin/column-preferences/{tableKey}` | | |

### 4.4 Reports

The console runs the same reports as the app, for any head. Where it says **head_id**, the value must be a HEAD user (422 otherwise).

| Method | Path | Guards | Query |
|---|---|---|---|
| GET | `/admin/reports/id-wise` | | `stock_id` ✓. Any stock ID. |
| GET | `/admin/reports/items-obcb` | | `head_id` ✓ ("Pick a head."), plus the app's Items OB CB query |
| GET | `/admin/reports/items-obcb/export` | | as above, plus `columns`. Returns CSV. |
| GET | `/admin/reports/consolidated` | | `head_id` ✓, plus the app's Consolidated query |
| GET | `/admin/reports/consolidated/export` | | as above, plus `columns`. Returns CSV. |
| GET | `/admin/reports/one-day-action` | | `head_id` ○ (empty: every head), plus the One Day Action query |
| GET | `/admin/reports/item-changes` | | `head_id` ○ (empty: every user; set: that head and its employees), plus the item history query |
| GET | `/admin/reports/item-conversion-groups` | | as above |
| GET | `/admin/reports/wastage` | | as the app's |
| GET | `/admin/reports/gold-wastage` | | as the app's |
| GET | `/admin/reports/roles-history` | special-pw | `role_id` ○ |
| GET | `/admin/reports/customers` | special-pw | none |
| GET | `/admin/reports/employees` | special-pw | none |
| GET | `/admin/reports/retailers` | special-pw | none |
| GET | `/admin/reports/complete-history` | special-pw | `user_id`, `from_date`, `to_date` |
| GET | `/admin/reports/closing-stock` | special-pw | `date` |
| PUT | `/admin/reports/closing-stock/per-gram-price` | special-pw | `date` ○, `per_gram_price` ✓ |
| PUT | `/admin/reports/closing-stock/item-settings` | special-pw | `date` ○, `items[]` ✓ |

Response shapes match the app's endpoints in [§3.10](#310-reports) and [§3.11](#311-company-group-pages).

---

## 5. Enumerations

| Where | Values |
|---|---|
| User `category_name` | `GRAMS`, `PURITY`, `BOTH` |
| Payment source | `CASH_ON_HAND`, `BANK` |
| Cash category type | `INCOME`, `EXPENSE`, `AUTO_ENTRY` |
| Cash auto-entry `type` | `AUTO_ENTRY`, `EXPENSE`, `INCOME` |
| Stock auto-entry `type` | `EMPTOEMP`, `EMPTOHEAD`, `ANOTHERHEADTOEMP`, `HEADTOHEAD` |
| Stock auto-entry line `type` | `NORMAL`, `GMS`, `FITEM` |
| Fitem `type` | `IN`, `OUT` |
| Purchase Gold `type` | `HEAD`, `OUT_CASH_CONVERTER` |
| Sale Gold `type` | `SALE_GOLD`, `SALE_GOLD_CASH`, `IN_CASH_CONVERTER` |
| Order `status` | `PENDING`, `PROCESSING`, `COMPLETED`, `CANCELLED` |
| Opening balance `field` | `ITEM_GRAMS`, `ITEM_PURITY`, `GRAMS`, `PURITY`, `CASH`, `RTGS` |
| Gold correction `kind` | `cash_to_gold`, `gold_to_cash`, `purchase`, `sale` |
| Numeric wastage `direction` | `in`, `out` |
| One Day Action `section` | `stock`, `cash` |

---

## 6. Known gaps

Points found while writing this reference. None of them was changed.

* **Swagger is out of date.** `storage/api-docs/api-docs.json` lists 11 paths, most of them old (`/api/items` without `v1`), and only `AuthController` and `AdminAuthController` have annotations. Either annotate the controllers and regenerate it, or remove L5-Swagger and keep this file.
* **The app's `POST /login` has no rate limit.** The admin login does.
* **Spellings fixed in the contract:** `customer_commants`, `souce_type`, `gms_mthouch_wastage` and `remainder_at` are column names. Clients must use them as written.
* **The cash-transactions OBCB report** answers with `parameters` instead of `data`.
* **`added_by` / `updated_by` on Fitem boxes** come from the client instead of the token.
