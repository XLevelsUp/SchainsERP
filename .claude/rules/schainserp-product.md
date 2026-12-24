# SchainsERP — Product and Working Agreement

Agreed with the user on 2026-11-21. Applies to all work in this repository, frontend and backend. The stack rules are in `jewelry-erp-backend.md` and `jewelry-erp-frontend.md`.

---

# What We're Building

* A rebuild of a legacy gold-factory ERP (an old PHP app the user shows as screenshots) on Laravel 13 + Vue 3.
* It manages how gold and cash move inside the factory and to customers.
* We own both the UI and the backend.

---

# Architecture Already in Place

## Two realms, two sign-ins

* **App:** `/login`, for `user_details` accounts (heads, employees, customers, ...). API in `routes/api.php`.
* **Admin console:** `/admin/login`, for accounts in the `admins` table, which are not heads. API in `routes/admin.php`; frontend in `frontend/src/admin/`.
  * **The admin is one person, the top of the hierarchy** (agreed 2026-12-05): the single `admin` console login. Below it: **heads** (2nd), then **employees, customers, salary people and purchase** under their heads. The admin sees every head and manages everyone else.
  * `php artisan admin:create` refuses once an admin exists; passwords change with `admin:reset-password` or My account.
  * The admin holds **no gold or cash** and is never Given By / Given To (agreed 2026-12-05). Starting stock goes to a head (sample data: `head1` got 1000 g GOLD, purity 1000, ₹1,00,000 as opening balances).
  * **No user can be given the ADMIN role**: the ADMIN profile is `assignable: false`, so create or a role change to it is a 422 (`ApplyUserFormProfile`) and the console's Role list leaves it out (`roleOffered`). A user already holding it (legacy data) can still be edited.
* Tokens never cross: Passport providers are pinned (`users` / `admins`) and admin tokens carry the `admin` scope (`App\Support\AdminAccess`).

## What the admin console holds

* **Users:** create users, assign a role, heads, and the role's fields and permissions.
  * **No Delete** (2026-12-08, "not needed"): commented out in `admin/views/UsersView.vue`, backend route untouched. Switch a user off instead.
  * **Per-day salary is masked** (2026-12-08) in the list, the View dialog and the edit form: ₹ plus one star per digit of the whole rupees (₹1,250 → ₹****). The special password (console verify-password, so the 5-try lock applies) reveals every salary on the page until the admin leaves it or reloads (`admin/lib/salaryMask.ts`, `MaskedSalary.vue`). A screen mask only, by choice: the users API still returns the salary. A new user's salary is typed plainly.
  * **Salary is whole rupees** (2026-12-08): the form drops anything typed after a decimal point (never joins it on), the API refuses decimals (`integer`), and the Users page, View dialog and Closing Stock's Per Day Salary show none (display only; the Closing Stock calculation is unchanged).
* **Roles:** create, view, and switch the status (2026-11-23). Name edits and delete were offered and declined (2026-11-21).
  * The status is switched from the Status column and needs the special password.
  * Switching a role off locks its users out of the app: sign-in refuses them (403), and an open session ends on its next request (401, `EnsureAppSession` on every `auth:api` route). Switching it back on lets them in again; their own account status is untouched.
  * **Cash Management buttons** (2026-12-19): the role's View has seven tick boxes (Pay: PAY, Purchase Gold, Gold To Cash; Receive: RECEIVE, Cash To Gold, Sale Gold, Auto Entry) and Save. **No special password**; audited as `ROLE_CASH_ACTIONS_CHANGE`. See "Cash Management's buttons follow the user's role" below.
* **Phone Book** (2026-11-24): its own `phone_book` table (name, phone, role, active), not the users table.
  * Every user was copied in once (the migration), and each user the console creates is added (`PhoneBookSync`; a number already there is linked, not duplicated).
  * Editing or deleting a contact never changes a user. `user_id` only links a contact to its user, for the picture.
  * **New contact, Edit and Delete are commented out in the console** (2026-12-08, "we will use if needed later"): the page lists contacts, with WhatsApp, View, Export and the Active switch. Contacts come only from users (`PhoneBookSync`). The code is kept as comments in `admin/views/PhoneBookView.vue`, and the backend `POST` / `PUT` / `DELETE /admin/phone-book` routes are untouched.
  * Phones: exactly 10 digits, unique in the phone book.
  * The app's Phone Book page reads the same list, read-only (`is_phone_book_need_shown`).
* **Head Employee Mappings** and **My account** (login password and special password).
* **Stock reports for every head** (2026-11-24): ID Wise, One Day Action, Consolidated, Items OB CB, reusing the heads' screens with a console data source (`/admin/reports/*`, `AdminReportController`).
  * Items OB CB and Consolidated are grouped by head: one section per head, each with its own paging and export, plus a Head filter. The figures are exactly as that head sees them.
  * One Day Action covers every head, with a Head filter (empty = all heads). ID Wise opens any stock ID; the per-row receipt print is hidden in the console.
* **Consolidated Reports** (2026-12-22, renamed from "Consolidated Report"), in both logins: the legacy screen, field for field. `ConsolidatedReportView`, `ConsolidatedResults`, `ConsolidatedReportPrint`, rules in `lib/consolidated.ts`.
  * Filters: Users ("NAME(ROLE, phone) ==> P = balance"), **Items (several, `item_id[]=`)**, From Date, To Date; the console adds Head. No Party role, times, Search or Clear (agreed): the tables follow the filters.
  * **Nothing loads until a user or an item is chosen** (agreed 2026-12-22): the page opens empty with the four buttons disabled, and clearing both empties it again. Dates and the console's Head alone load nothing.
  * "Out :" and "In :" tables with Load More, then OUT / TOTAL / IN **once, at the bottom** (**TOTAL = OUT − IN**; the legacy top copy was removed on request, 2026-12-22). **Gold entries only** (agreed); the headings keep the legacy wording (Grams/Category, Touch/Source, Wastage/Cash, Purity/Type). The row receipt button is app only.
  * **Opening / Closing Balance** = the party's whole purity before and after the entry (the chosen user, else whoever dealt with the head), from the entry's snapshot, or the bill for gold-cash entries; "—" when none was saved. With no user chosen, a self entry (item change / conversion) reads 0 / 0.
  * Four buttons, each covering every matching entry, not only the loaded ones: **Nihaa Customer Report** (one list, oldest first, OUT black, IN red, OB / CB; portrait), **Customer Report** (OUT on the left, IN on the right; landscape), **Print** (Out table, In table, totals) and **Export** (CSV). Print and Export follow the shown columns. PDFs come from the browser's print dialog; the heading is the `company_name` setting only (agreed). The console prints one section per head, each on a new page.
* **Items OB & CB** (2026-12-22, legacy layout), in both logins: the legacy screen, read off the live legacy site (read-only). `ItemsObcbReportView`, `ItemsObcbResults`, `ItemsObcbPrint`, rules in `lib/itemsObcb.ts`. No backend change: same endpoint, same figures (the head's, or the picked user's, item balance before / after each entry, newest first, 50 a page).
  * Filters: **User** ("NAME(ROLE, phone) ==> G = …, P = …, D = …"), **Item**, **From Date**, **To Date**; the console adds Head. **No Search**: the table reloads as any filter changes (dates too; the legacy screen missed those). Party role, Flow and the times were dropped (agreed; the endpoint still takes them).
  * Heading "Report: NAME ==> ITEM Items OB & CB" with a "Total: N" count. Columns as the legacy screen: Sno., ID, Added At, Given By, Give To, Type, Entry Type, Item, Grams, Touch, Purity, OB Grams, CB Grams, OB Purity, CB Purity; **Remarks starts hidden** (switch it on in Columns).
  * **Total row** (Grams, Purity) above the headings, and again below past 10 rows: the sum of the **loaded rows**, as the legacy screen (agreed), so it grows with Load More.
  * Rows: OUT and IN tinted (brand outflow / inflow, not the legacy yellow / green); **italic** with "GOLD => METAL" when an entry carries a second item (not on Item Change / Conversion rows, which show their own item); a dark line above each group saved in the same second (the legacy red line). The legacy screen also shows **some IN rows red**; the rule behind them is unknown (open point).
  * **Print** (every matching row, the shown columns, Total row on top; browser print dialog, A4 landscape, `company_name` heading; the console one head per page) and **Export** (the server CSV of every matching row; per head section in the console). The legacy Print was a server PDF and its Export only the loaded rows.
* **One Day Action** (2026-11-25), in both logins: two sections like the legacy screen, **Stock Report** and **Cash Management Report**, each with its Total and its own Load More (`section=stock|cash`). Both sections start closed (the header shows the Total). Today by default; empty To Date = one day.
  * Filters as on the legacy screen: User (entered by, `added_by`), Items (stock only), Stock Type IN/OUT (on cash: the Receive / Pay groups), Given By, Given To, Role (either party has it, `role_id`). Rules: `App\Support\OneDayActionFilters`.
  * Export: one CSV of both sections with a Section column; pages not loaded yet are fetched first.
* **Item Conversion Group History** and **Item Change History** (2026-11-25), in both logins: what the Stocks page's Item Conversion (`gold_conversions` + alloys) and Item Change (`item_change_history`) recorded. `ItemHistoryReportService`; app `GET /stock/reports/item-conversion-groups|item-changes`, console `/admin/reports/…`.
  * Neither table stores who did it: the user is `given_by` on the OUT stock row (both features only work on the user's own stock), which also gives the remarks. The automatic "Item … from: <id>" remark is shown as none.
  * App: the signed-in user's own records plus a head's mapped employees' (`scopeFor`). Each page needs its feature's permission (`is_item_conversion_need_shown` / `is_item_change_need_shown`), on the route and the menu link. Console: every user, or a head (with its employees) via the Head filter.
  * Conversions are **grouped by item pair** (source → target), pairs in Orders No order, each group with its count and totals, foldable, its conversions newest first (alloys, bill no). Changes: one row each, newest first, totals over the whole search.
  * Filters: Item (either side), From / To Date (the pages open on the current month, 1st to today, agreed 2026-11-25; the endpoints alone default to today; empty To Date = one day). Stock IDs link to ID Wise, which now opens `?stock_id=`.
* **Roles History** (2026-12-01), in the company group of both logins: every user's gold balance (`grams_grand_total` / `purity_grand_total`), with a Role filter (empty = all roles). `RolesHistoryReportService`; app `GET /stock/reports/roles-history` (**heads only**: `head.only` on the route, `headOnly` on the menu link and route), console `/admin/reports/roles-history`.
  * Two tables like the legacy screen: **OUT** (balance 0 or more, grams high → low) and **IN** (negative, grams low → high), split by the **purity sign** (a GRAMS user, who has no purity, by grams). Summary OUT / TOTAL / IN above and below, TOTAL = OUT + IN.
  * A column the user's category doesn't track is blank and counts in no total (PURITY: no grams; GRAMS: no purity). Per(%) = purity / grams × 100 (0 when the signs differ), shown only once a role is picked. Date = `last_txn_date`.
  * **Who is listed** (the legacy screen, agreed 2026-12-23): **active users only**; in the app only the signed-in head's **mapped users** (Head Employee Mappings, `head_employee_mappings.head_id`; the head itself only if mapped); the console every active user. Customers and Employees follow the mapping but also list switched-off users (2026-12-23, below); the Retailers sheet is unchanged (active or switched off, every user of the role).
  * Pink rows are outside vendors (`is_outside_vendor`). No Action column (declined). ADMIN-role and deleted users are left out. The legacy ✓ (POST `user-details/settings`) stays left out; what it switches is unknown. The legacy IN order and S.No. gaps are not copied (agreed 2026-12-23). S.No. runs 1, 2, 3… per table (the legacy numbering had gaps). Export: one CSV with a Side column and the totals.
* **Customers** (2026-12-02), in the company group of both logins: the legacy "Customers :" screen, the Roles History sheet for the **CUSTOMER role only** (by name; PURCHASE users belong to Retailers). `RolesHistoryReportService::customers()`; app `GET /stock/reports/customers` (heads only), console `/admin/reports/customers`.
  * **Who is listed** (2026-12-23): in the app only the signed-in head's mapped customers, **active or switched off** (as the legacy Employees screen; no switched-off customer was found there to check); the console every customer.
  * No filters. Columns: Name, Grams (blank for PURITY customers), Purity, **Order Wgt** (`order_grand_total`) and **Pcs.** (`order_grand_no_of_pcs`), as stored on the user (nothing updates them until Orders is built, so they're 0), Date. Totals for all four. No Per(%), no row colours.
  * Both pages share `components/company/BalanceSheet.vue` (the tables and summaries), `CompanyLocked.vue` and `useCompanyLoad` (the password on every load); the next balance pages should reuse them. A no-filter sheet page is `CompanySheetPage.vue` plus a thin view (Customers, Employees).
* **Employees** (2026-12-02), in the company group of both logins: the legacy "Employees :" screen, the sheet for the EMPLOYEE role (**active or switched off**; deleted left out): in the app only the signed-in head's mapped employees (the legacy screen, 2026-12-23), in the console every one. `RolesHistoryReportService::employees()`; app `GET /stock/reports/employees` (heads only), console `/admin/reports/employees`.
  * No filters. Columns: Name, Grams, Purity (**up to 4 decimals**, as the legacy screen), **Per(%) to 1 decimal**, Date. Pink rows are outside vendors.
* **Completed History Report** (2026-12-02), in the company group of both logins (heads only in the app, every user's records): the `complete_history` table (new; a head closes a stretch of a user's stock ledger: from / to stock ID, closing grams and purity, rate, hallmark, amount, added by / at). `CompleteHistoryReportService`; app `GET /stock/reports/complete-history`, console `/admin/reports/complete-history`.
  * **Nothing writes `complete_history` yet**: the Complete action is not built; build it from its legacy screen when it comes. The `is_complete_history_need_shown` permission is not used by this page (it's a company group page).
  * Filters as on the legacy screen: User, From Date (empty = from the start), To Date (today on opening); inclusive. Newest first, no paging; TOTAL (Grams, Purity, Amount) above and below; stock IDs open ID Wise; Export CSV. Search, Refresh and Export each need the special password.
* **Closing Stock** (2026-12-02), in the company group of both logins (heads only in the app): the legacy "Closing Stock" screen for one day. `ClosingStockReportService`, `ClosingStockController`; app `GET /stock/reports/closing-stock?date=` plus `PUT …/closing-stock/per-gram-price` and `…/item-settings`, console `/admin/reports/closing-stock…`. Every request needs the special password; the two settings answer with the refreshed report.
  * **Closing Stock section:** Per Day Expense = the day's EXPENSE and AUTO_ENTRY cash entries (all heads, all categories; Auto Entry since 2026-12-22); Per Day Salary = `per_day_salary` of active salary people; Complete History Closing Purity = the day's `complete_history.closing_purity`. Total = (Expense + Salary) ÷ Per Gram Price + Complete purity; Answer = (wastage lines) − Total; Closing Stock = Prev Day Stock + Answer. Each product is rounded to 3 before it's summed (legacy).
  * **Daily Wastage / Daily Gold Wastage** (2026-12-03): the day's Wastage Report / Gold Wastage Report (**GOLD item only**, the page's default) TOTAL wastage purity, grams in brackets (`WastageReportService::dailyLine`).
  * **Pending:** Stone Stock, Gms Stone Out and the fifth Answer term are 0; **Save Page and Add Initial Stock wait for their rules** (buttons disabled), so Prev Day Stock is 0. The red / orange badges and the ✓ buttons are left out.
  * **Per Gram Price:** the `per_gram_price` system setting (> 0, 2 decimals), changed only from this page (System Settings refuses the key). Without it the cash-to-gold figures are blank.
  * **Item Settings** (Head Wise gear): `items.closing_stock_touch`, 0–100, 3 decimals; never set = 0% (agreed). Head Wise: HEAD users × active items (Orders No), NIL where the head has no item row; a head's Total = Σ grams × % ÷ 100; Answer row = item total × %; Grand Total = Σ Answer row.
  * **Role Wise Cash:** BANK (Σ bank ledger balances), then each role's users' `rak_cash_balance` (cash only, agreed); Answer = Total ÷ rate. **Role Wise Gold:** each role's users' purity balance as in Roles History (agreed), no SALARY; ADMIN and deleted users left out everywhere; NIL = role without users. Comparison: cash answer + gold total = Actual; Actual − Closing Stock → Inhand Excess / Shortage.
  * ⓘ links: Daily Wastage / Daily Gold Wastage → Wastage Report / Gold Wastage Report (`?from_date&to_date`, both logins), Per Day Expense → Cash Transactions Report (app only, `?type=EXPENSE&from_date&to_date`), Complete History → Completed History Report (`?date=`), Role Wise Gold rows → Roles History (`?role_id=`); the rest wait for their pages. The `is_*_cal_enabled` user flags are not used (open point).
* **Retailers** (2026-12-02), in the company group of both logins (heads only in the app): the legacy "Retailers :" screen.
  * **Hidden in both logins** (2026-12-16, "hide retailers page"): its `COMPANY_PAGES` entry and both routes are commented out (`lib/nav.ts`, `router/index.ts`, `admin/routes.ts`), so there's no menu link and the old address goes home. The page code and the backend endpoints are untouched; un-comment the three to bring it back.
  * What it showed: the sheet for **every PURCHASE-role user** (active or switched off; deleted left out). `RolesHistoryReportService::retailers()`; app `GET /stock/reports/retailers`, console `/admin/reports/retailers`; special password on every load.
  * No filters. Columns: Name & Phone (`phone_no` under the name), Purity, **Cash Total** (`rak_cash_balance`, cash only, agreed), Date. No Grams column. Split by the purity sign; **sorted by purity** (OUT high → low, IN low → high); each user's cash counts in its table. Summary OUT / TOTAL / IN: Purity and Cash Total. `BalanceSheet` column options `withoutGrams`, `withPhone`, `withCash`.
* **Wastage Report / Gold Wastage Report** (2026-12-03), in both logins: app **More** (heads only: `head.only`, `headOnly`), console after Items OB CB; **no special password** (not company pages). `WastageReportService`, `WastageReportController`; app `GET /stock/reports/wastage|gold-wastage`, console `/admin/reports/…`. Shared page `components/reports/WastageReportPage.vue`.
  * Rows: OUT = `stock_details` OUT; IN = `stock_in_details` (Stock In, GMS In, Numeric Wastage In) + `stock_details` IN; only `stock_details` ids link to ID Wise. Only entries with wastage or wastage purity ≠ 0; reversals listed too (they net out). Newest first.
  * **Wastage Report:** FITEM items (`is_need_fitem_shown`); Wastage = Grams × (Touch − MTouch) / 100 when MTouch is stored, else `waste_value`; Wastage Purity = Wastage (agreed). **Gold Wastage Report:** the other items, GOLD picked on opening; Wastage = `waste_value`; Wastage Purity = purity − grams × touch / 100, i.e. what the entry added (agreed). Numeric Wastage entries keep amount/pc in `mtouch`, so they show no MTouch.
  * Filters: Item (that report's items; the other kind's item → 422), From Date (today), To Date (empty = one day); inclusive. Summary OUT / TOTAL / IN (Grams, Purity, Wastage, Wastage Purity), **TOTAL = OUT − IN** (legacy). The legacy second "Total" line (double counted) and the Enable / Disable User button are left out (agreed). Export CSV with a Side column.
* **Customer FITEM** (2026-12-10), in the company group of both logins (heads only in the app; special password on every load): the legacy "Customer Fitem Report". `CustomerFitemReportService` (on `WastageReportService::fitemEntries`), `CustomerFitemReportController`; app `GET /stock/reports/customer-fitem`, console `/admin/reports/customer-fitem`. Page `views/CompanyCustomerFitemView.vue`.
  * **Who is listed (agreed):** Out = users with **"Customer f-item calculation (out)"** (`is_customerfitem_cal_enabled`), from the OUT entries they are Given To; In = users with **"(in)"** (`is_customerfitem_cal_in_enabled`), from the IN entries they are Given By. Only people with entries in the range; deleted and ADMIN-role users left out. Both switches were added to the **CUSTOMER** user form (other roles with the full form already had them).
  * **Which entries (agreed):** every entry of the FITEM items, the Wastage Report's rows and wastage rule (Grams × (Touch − MTouch) / 100, else `waste_value`), zero-wastage entries included.
  * **Whose entries** (agreed 2026-12-23): in the app only the signed-in head's **own** entries, whether or not a user is picked (the legacy screen switches to every head's once a user is picked; not copied); the console every head's.
  * Tables: S.No., Name, Total Grams, Total Purity, Total Wastage, Entries, Action; **Total Grams high → low**. OUT / TOTAL / IN above and below, **TOTAL = OUT − IN** (legacy: 1040.083 − 85.469 = 954.614).
  * **The boxes' Grams include the wastage** (agreed 2026-12-23, as the legacy screen: rows 19.17 + wastage 0.25 = 19.42), so they don't equal the Grams column; the tables' own Total rows are the plain sum. The Export's OUT / IN / TOTAL lines follow the boxes. API: `grams_with_wastage` beside `grams`.
  * Filters: Items (FITEM items, **several** since 2026-12-23, `item_ids[]=`), Users (several; the listed people), From Date (1st of the month on opening; empty = from the first entry), Date (today; empty = today); inclusive.
  * **ⓘ** lists that person's entries (stock IDs open ID Wise). The legacy **✓ is left out** until its screen comes (agreed). **Details report** switches the page to every entry behind the figures and back (agreed). Export: the shown view (summary with a Side column and the totals, or the entries).
* **Per(%) rule** (all balance pages, 2026-12-02): worked out from the values rounded to 3 decimals, as the legacy screens do: −0.0002 / −0.0002 is 0, −0.001 / −0.001 is 100.
* **Customer Touch** is also managed from the console (heads keep theirs in the app).
* **Salary** (2026-12-10), **console only**: a Salary group with three pages, each asking for the special password on **every load** (as the company pages: `useCompanyLoad`, `CompanyLocked`). `Admin\SalaryController`, `/admin/salary/*`, tables `salary_components`, `salary_details`, `salary_given_details`. Saves need no password; deletes do.
  * **Salary Components:** Component Name (unique, upper-cased), Percentage (0–100, 2 decimals, **information only**: used in no calculation), Is Active. View, Edit, Delete (refused while a salary period uses it; switch it off instead). Seeded: BASIC SALARY 40, BONUS 10, MEDICAL 5, OT 10, WASTAGE 30. The status filter starts on Active.
  * **Salary Details:** one pay period per row: Employee (active salary people), Salary Type (an active component), From / To Date, leave days (**typed as a count**), Per Day Salary, Total shown as "28 × 951 = 26,628". Print (slip), View, Delete.
    * Rules (`SalaryRules`, mirrored in `lib/salary.ts`): **per day = monthly basic ÷ 30.5, rounded half up**; **Sundays are always paid**, so leave can't exceed the period's non-Sunday days; working days = calendar days − leave; total = working days × per day. Periods up to 366 days. The same employee can't have two overlapping periods of the same type.
    * The per day is prefilled from the person's `per_day_salary` and can be changed for that period; the server works out working days and the total itself.
    * **Into Cash Management** (agreed 2026-12-17): the form also takes a **Head** (required, active HEAD users; starts on the person's first Head lists head), shown as a Head column. Saving writes one cash entry in the same transaction (`SalaryCashLink`): type **`SALARY`**, Given By = the salary person, Given To = that head, amount = the total, cash on hand, dated when saved, remarks "BASIC SALARY 01-Dec-2026 to 17-Dec-2026 (16 × 500)", `added_by` 0 (console; who saved it is on the period and in the system log, `SALARY_GENERATED`). Linked by `salary_details.head_id` / `cash_txn_id`.
      * **Only the salary person's cash moves** (agreed): down by the total, so a negative balance is what the company still owes them. The head's cash moves only when the salary is paid (a Cash Out, below), so paying it in full brings the person back to 0.
      * It shows in the head's **In history** (a green "Salary" tag) and in the Cash Transactions Report. It can't be edited in Cash Management, and **a period with its cash entry can't be deleted** (agreed; its Delete is hidden, the API answers 422). Periods saved before 2026-12-17 have neither and can still be deleted. Nothing corrects a wrong linked period yet (open point).
      * It isn't money moving, so **One Day Action and the Dashboard leave `SALARY` out** (`ReportService::oneDayCashQuery`); Closing Stock's Role Wise Cash includes the salary people's negative balances.
    * **The green box** (the legacy screen, agreed 2026-12-17): in the app's Cash Management, picking a salary person (`is_salary_person`) shows a green box under Users: their **latest saved period** (latest To Date; every salary type for those same dates added up) and its total, plus "(NAME => Bal(-) 1,87,935.00)", their cash balance. Nothing shows before a period is saved. `GET /cash-txn-details/salary-summary?user_id=` (heads and act-as-head users, else only yourself; the balance only for those who may see it), `salaryBoxText` in `lib/salary.ts`.
  * **Salary Given Details:** what each salary person was paid: Employee, Date, Amount, Remarks, Source. View only (no edit or delete, as the legacy screen). **New payment** records a payment with no cash movement (MANUAL).
    * **Cash link (automatic):** a cash EXPENSE entry (Cash Out) or a Stocks cash out to a salary person adds a CASH row (`SalaryGivenSync::recordCashPayment`, linked by `cash_txn_id`); editing that cash entry updates its amount, date and remarks (`cashEntryEdited`). No other cash entry is recorded (a saved period's `SALARY` entry isn't a payment). Such a Pay is the "out from our company to them" of the salary link (2026-12-17): it shows in the head's Out history.
  * **Monthly basic salary** (`user_details.monthly_basic_salary`, whole rupees, SALARY profile): on the user form; when set, Per day salary follows it (÷ 30.5, rounded) and can't be typed. Masked like the per-day salary.
  * Closing Stock's Per Day Salary ⓘ opens Salary Details in the console (the app keeps a grey icon: salary pages are console-only; the app sees salaries only through Cash Management's `SALARY` entries and green box, 2026-12-17).

## Cash Management's dialogs follow the legacy ones (2026-12-19)

* The user asked for each dialog **field for field, in the legacy positions**. Brand colours stay (not the legacy green / pink rows); a CB the legacy shows as NaN shows "—".
* **Pay = the legacy "Add Expense"** (`CashTxnEntryModal`, direction out): title "Add Expense", "HEAD to USER :", the two Hand Cash / RTGS Cash / Total tables, then one field per row: Category ("Choose Category"), Amount, Source Type (Bank account under it for BANK), **Amount Transfer From Head** (Yes / No, `BaseSwitch`, starts on Yes), Remarks, **Photos** (drop zone plus a "Select files… | Browse …" bar: `BaseFileInput` `browse-bar`), **Take Photo**, **Remainder At** (date, with a clear X), **Remainder**; Close left, Save right.
  * **Amount Transfer From Head No** (agreed): Source Type is hidden and the amount is **only recorded**: no balance, bank or snapshot moves (each closing = its opening). Stored as `cash_txn_details.amnt_transfer_from_head = false` (legacy column name; migration `2026_12_19_000000`, run on Aiven 2026-12-19), cash on hand, no bank. **Reports count it like any Pay** (agreed: Out history, One Day Action, Dashboard, Cash Transactions Report, Closing Stock's Per Day Expense, and Salary Given Details for a salary person); the Out history's method column and the View dialog say "Recorded only". Editing it changes only the recorded amount and details (`CashTxnEditService`), and its method can't change (422). `POST /cash-txn-details/out` only; `/in` refuses the field (422).
  * **Take Photo** (agreed): a live camera panel inside the form (`CameraCapture.vue`, rules in `lib/camera.ts`): webcam on a PC, back camera on a phone; each Capture adds a JPEG (longest side 1600 px) to Photos; the camera switches off on Close. Needs a secure page (https or localhost) and the browser's camera permission; otherwise it says so and Browse still works.
  * **Remainder / Remainder At** (agreed): saved on the entry (`remainder`, up to 255 characters; `remainder_at`, a date) **and** as a note in the signed-in user's **Reminders** (Dashboard, View Notes), due that date, in the same transaction: "Collect the bill (Pay #123: HEAD to USER, ₹500.00)", or just the "Pay #…" part without text. The note isn't linked to the entry. `CashTxnDetailService::addReminder` (Receive's endpoint takes the two fields too, though its dialog doesn't show them).
  * **Receive keeps its earlier layout** (agreed "Pay only") until its legacy screen comes; the same modal serves the Stocks page's CASH IN, and its Pay serves CASH OUT (below).
* **Gold To Cash = the legacy "Add Gold To Cash"** (`GoldToCashModal`): title plus the green "( Head given cash for return GOLD )" badge, "CUSTOMER to HEAD :", the customer's table first, then the head's (Cash / RTGS / Total / Grams / Purity, PartyBalanceCards' `cash-label` / `rtgs-label`), then one field per row: Total Gold, Touch (100), Purity, Per Gram Purity Rate, Total Cash, Remarks; the **Amount Sources** table (`AmountSourcesTable.vue`, `lib/amountSources.ts`: −, S.No., Source, Bank (only a Bank row takes one), Amount; + and the sources total under it); Close left, Save right. **No photo upload** (the legacy dialog has none; the standalone Gold To Cash page keeps its receipt upload). The request is unchanged.
* **Purchase Gold = the legacy "Purchase Gold"** (`PurchaseGoldModal`): "HEAD to CUSTOMER :", the head's table then the customer's (Cash / RTGS / Total / Grams / Purity), then Total Cash | Taken, **Amount Given To Purchaser** (Yes / No `BaseSwitch`, `amnt_transfer_to_head`), Per Gram Cash, Purity | Taken Purity, Touch (100), Grams | Taken Grams, **Photos**, **Item**, the Amount Sources table (−, S.No., Source, Bank, Amount; + and the sources total under it; hidden on No); Close left, Save right. The request and the calculations are unchanged (Purity = Total Cash ÷ Per Gram Cash, Grams = Purity × 100 ÷ Touch, both worked out). The correction mode (heads) uses the same layout.
  * **No Remarks** (agreed): a new entry gets the automatic remark (PURCHASE_GOLD); a correction keeps the original's.
  * **Item reads "METAL => 122.37"** (agreed): each item with the **head's grams** of it, as the Item Change dropdown (`useItemBalances(headId)` in `lib/ownItemBalances.ts`, the Head Stocks figure). Left off when the signed-in user may not read that head's stock.
  * **Picking the Item no longer sets Touch** (agreed): Item now sits below Touch, so Touch starts at 100 and changes only when typed.
* **Auto Entry = the legacy "Add Auto Entry"** (`CashAutoEntryModal`), a self entry: the record of an expense. **Only the head's cash moves** (agreed, "the head's, as today"): `CashAutoEntryService` takes each row off the head's Hand Cash (Given By = head, Given To = the user) and leaves the user untouched. So the dialog previews the head: "HEAD : <head's cash now>" (agreed), and one table, the head's **Total**, OB now and CB after the rows. Then a green NEW EXPENSE tag and one line per row: **Date-Time** (starts on now, can be changed; the entry is dated with it, agreed), Category ("Choose Category"), Amount, Remarks with the row's Photos under it, − / + (+ adds a row under its own); Close left, Save right.
  * **Auto Entry is a Pay everywhere** (agreed 2026-12-22: "the head has used cash for some petty reason like tea, snacks, and not given it to anyone"). It's listed in the head's **Paid** (Out) history and its Print, with the OUT badge; One Day Action, the Dashboard and the Cash Transactions Report count it as Pay (`ReportService::CASH_OUT_TYPES`), and the report shows the head's OB / CB. Closing Stock's Per Day Expense includes it (`ClosingStockReportService::EXPENSE_TYPES`), and its ⓘ opens the Cash Transactions Report on "Expense + Auto Entry" (`type=EXPENSE,AUTO_ENTRY`). Before this it matched neither Cash Management history (the out-history left the type out, the in-history wanted the head as recipient) and the reports counted it as a Receive. The button stays in the Receive group, as on the legacy screen.
* **Change row** (agreed 2026-12-21): every dialog's balance table has a **Txn** row between OB and CB, worked out live as **CB − OB** for every column shown (Hand Cash / RTGS / Total, and Grams / Purity on the gold dialogs): green "+", red "−", "0" for a column that doesn't move, "—" until CB can be worked out. Display only; the dialogs' CB maths is unchanged. In `PartyBalanceCards` (Pay, Receive, Gold To Cash, Purchase Gold, Cash To Gold, Sale Gold, the standalone Gold to Cash page) and Auto Entry's own table, whose Txn is minus the rows' total and so shows even when the head's balance is withheld or didn't load (2026-12-22; OB and CB then stay "—"); rules in `lib/balanceChange.ts`. A new balance table does the same.
* PartyBalanceCards shows "—" for balances the API withholds (a non-head opening a dialog for a head); before 2026-12-19 the head's side failed to draw.

## Cash Management's buttons follow the user's role (agreed 2026-12-19)

* The seven buttons show only when the role of the user picked in the Users dropdown allows them. A group (Pay / Receive) with none left is hidden; with no buttons at all the page says "<ROLE> users have no Cash Management buttons. They're set in the admin console (Roles)."
* **Set per role on the console's Roles page** (see Roles above), kept in `roles.cash_actions` (JSON, migration `2026_12_19_100000`, run on Aiven 2026-12-19). **Never set = the starting values, by role name**: **SALARY: PAY and RECEIVE only**; every other role (HEAD, PURCHASE, CUSTOMER, EMPLOYEE, CHIT, NEW ROLE and any new one) all seven (agreed). An empty list = no buttons. Rules: `App\Support\CashActions`; every role in the API carries `allowed_cash_actions`; `GET /user-details?module=cash` rows carry `cash_actions`; frontend `lib/cashActions.ts`.
* **The Stocks page's CASH OUT / CASH IN are Cash Management's PAY / RECEIVE** (asked for 2026-12-24, "exactly used here"): the same dialog (`CashTxnEntryModal`, Pay = "Add Expense") and endpoint (`POST /cash-txn-details/out` | `/in`), the head being the signed-in user and the user the one picked on the page. Each shows only when the picked user's role allows PAY / RECEIVE and the user has Cash Management (`is_cash_mngmt_need_to_shown`); disabled for anyone not a head or act-as-head (the endpoints need `act.as.head`). **Every** `GET /user-details` row carries `cash_actions` now (it was `module=cash` only). The old Cash Out dialog (`CashOutModal`: recipient, amount, remarks, `POST /stock/cash-out`) is gone; its route stays.
* **Refused on the server too** (agreed): `cash.action:<ACTION>,<field>` (`EnsureCashActionAllowed`) answers 422 with the field's error on the other party: purchase-gold / sale-gold / cash-to-gold / gold-to-cash (`customer_id`), cash-txn-details/in (`sender_id|given_by`), /out (`recipient_id|given_to`), /auto-entry (`cash_user_id`), and the **Stocks page's old Cash Out** (`POST /stock/cash-out`, `given_to`, a PAY; no screen uses it since 2026-12-24). Editing or correcting an existing entry isn't checked. A new cash endpoint carries the middleware too.

## Cash Management's Print (agreed 2026-12-19)

* A **Print** button beside the Cash history's From / To dates. It prints **every line matching the Head, User and dates** (all pages fetched, 100 at a time, not only the 10 shown): **Paid** (the Out history) first, then **Received** (the In history) **starting on a new page**. The browser's print dialog makes the PDF ("Save as PDF"), A4 portrait (agreed; no PDF library).
* Each section: company name, "Cash history: Paid / Received", the head and the user (or "every user"), the date range, the count and the print time; then the cash history table's **shown columns** in their order (its Columns picker, table key `cash-history`) plus **Paid To / Received From** after Date; date and time on each line; amounts with two decimals; the **total once at the end** of each section (headings repeat on every page). **No Stock history** (agreed). No backend change.
* `lib/cashHistoryPrint.ts` (columns, cells, totals in paise, fetching), `components/cash-txn/CashHistoryPrint.vue` (teleported to `<body>`, shown only while `<body>` has `printing-cash-history`). Its columns mirror `CashTxnHistoryTable`'s: keep the two in step.
* ThermalPrintModal's print style hides `body *` on **every** print of a page that loads it; this print overrides that for itself.

## Stock In entries are in every listing (agreed 2026-12-10)

* Stock In, GMS In and Numeric Wastage In are saved in `stock_in_details`; every other stock entry is in `stock_details`.
* **Transaction History, One Day Action, Items OB CB, Consolidated and ID Wise list both tables**, through `App\Models\StockLedgerEntry` (a read-only `UNION ALL`).
  * Each row carries `source` (`stock` | `stock_in`): the two tables number their ids separately, so a row is (source, id).
  * On screen, a Stock In id carries a small "Stock In" tag (`StockIdCell`, `lib/stockSource.ts`). ID Wise opens it with `source=stock_in`.
  * A new stock listing does the same.
* **Lot pickers stay `stock_details` only** (Metal, Item Change, Item Conversion: the legacy query). A Stock In entry is never a lot.
* **Item Conversion alloys are a record only:** they move no balance and aren't added to the converted grams.
* **Hide / Unhide** (Stocks page Transaction History):
  * Hidden rows leave the history. **Show hidden** lists only them, with **Unhide**.
  * Both take `stock_ids` and `stock_in_ids`. Hiding a `stock_details` row also hides its parent lot.

## Stocks page: NEW OUT / IN, Fitem, Item Change, Item Conversion follow the legacy rules (agreed 2026-12-24)

* Read off the live legacy Stocks page (read-only). Rules shared by both sides: `lib/stockFormulas.ts` (frontend), `StockOutService` / `StockInService` / `AutoEntryService` / `BaseStockService` (backend).
* **Purity = (grams + wastage) × touch ÷ 100** (legacy; it was grams × touch ÷ 100 + wastage) on **Stock Out, Stock In and Stock Auto Entry** (NORMAL / FITEM rows; GMS rows already used it), so an OUT and the matching IN net out. Wastage = grams × waste % ÷ 100. The server works it out itself.
* **Waste dropdown** on each NEW OUT row: the `wastage_details` list (8 legacy types, seeded by migration `2026_12_24_000000`); picking one fills Waste % and saves `waste_id`. **Description dropdown**: the new `item_descriptions` table (13 legacy descriptions); picking one fills Item remarks. `GET /wastage-types`, `GET /item-descriptions` (`StockLookupController`). No screen manages either list yet.
* **Stock Not Available** (legacy): an OUT, Item Change, Item Conversion, GMS OUT or Numeric Wastage OUT (the last two since 2026-12-24) that asks for more grams of an item than the giver holds is refused, rows of the same item added together. Checked live on the form (the head's item balance) and on the server under row locks (`BaseStockService::assertItemsAvailable`, 422 "Stock Not Available: GOLD has 90.000 g, 100.000 g asked for."). Conversion skips lot-picker items (as the legacy skips METAL).
* **FITEM OUT pop-up** (legacy "Create new Fitem Entry"): choosing an `is_need_fitem_shown` item on a NEW OUT row opens `FitemEntryModal` (Users, then rows of Item / Grams / Touch / MTouch / Wastage / Total; MTouch starts at the item's touch). Saved at once through `POST /fitems` type OUT, which is now a **real stock out** (`createStockOut(…, 'FITEM')`): wastage = grams × (touch − MTouch) ÷ 100, purity = grams × touch ÷ 100, `type` FITEM, `mtouch` kept, balances move, plus a `fitem_histories` row. Customer Touch and Box from the legacy pop-up are left out.
* **FITEM IN pop-up**: the same legacy form, opened from a NEW IN row (`FitemEntryModal` with `direction="in"`; the OUT one is the same component): `POST /fitems` type IN, from the user to the head, a **real stock in** (`createStockIn(…, 'FITEM')`) saved in `stock_in_details` (type FITEM, MTouch kept), same figures as Fitem OUT, no availability check (the legacy IN has none). Its `fitem_histories` row links `fitem_stock_in_id` (migration `2026_12_24_000200`; `fitem_stock_out_id` became nullable). Before, FITEM IN wrote rows and moved no balance.
* **Item Change: one Touch** (legacy): the requested touch is gone; `req_touch` = the from touch, total = grams × touch ÷ 100.
* **Item Conversion: computed alloy** (legacy): Total = grams × source touch ÷ target touch, **Alloy = Total − grams**, shown per row and totalled, stored on `gold_conversions.alloy_grams` (migration `2026_12_24_000100`, existing rows backfilled). The alloy item rows were removed from the dialog; old records keep theirs (Item Conversion Group History shows "2 g" or "3 g (Copper …)"). Added rows start at touch 92.
* Stock Out and Stock In now save their `bill_id` (it was always null). Auto Entry now saves its receiver side (`to_touch`, `to_purity`, `to_waste_*`, `to_mtouch`): the columns were missing from the model, so they were dropped (the balances were right).

## A chosen head narrows the user dropdowns (agreed 2026-12-11)

* Wherever a Head dropdown sits next to user dropdowns, choosing a head leaves the user dropdowns with **only that head's assigned users**. A pick no longer offered is cleared; with no head chosen they list as before.
  * **App cash screens** (Cash Management, Cash to Gold, Gold to Cash, Purchase Gold, Sale Gold): assigned = the user's **Head lists** (2026-12-17; it was the separate Cash heads, which no form could set for SALARY, CUSTOMER or EMPLOYEE, so e.g. sal1 never showed); the head itself is **not** offered. Their **Head dropdown lists HEAD users only** (by role name).
    * **Cash Management opens on the signed-in head** (2026-12-17): a HEAD user's own Head is picked on opening, as if chosen (its balance, its users, its history), and can be changed. Anyone else starts with no head. `signedInHead` in `lib/headUsers.ts`. The other cash screens don't do this yet.
  * **Console report filters** (One Day Action's User / Given By / Given To; Consolidated and Items OB CB's Party): assigned = the user's **Head lists**; the head itself **is** offered.
* `GET /user-details?head_id=` (and `/admin/…`) returns the head and its assigned users: its **Head lists** users, for `module=cash` too (2026-12-17). A role filter (`type=`) stays within them too; before 2026-12-11 it listed every user of the role.
* Frontend: `lib/headUsers.ts`, `lib/useHeadAssignedUsers.ts`, `userDetailsApi.list(…, { headId })`, a report source's `loadUsersOfHead`. A new screen with a head and a user dropdown does the same.
* Not affected: the Stocks page (no head dropdown; its pickers are the signed-in user's mapped users), Item Change / Item Conversion History (no user dropdown), and the user form's Head lists and Head Employee Mappings (where users are assigned).

## One date format (agreed 2026-12-11)

* Everywhere a date shows, on screen and in prints: **10-Dec-2026** for a date, **10-Dec-2026 01:22 PM** for a date and time (12-hour, AM / PM).
* Frontend: always `formatDateOnly` / `formatDateTime` from `lib/date.ts` (also `formatDateTimeOf`, `formatTimeOfDay`, and `nowTimestamp` for print stamps). Never format a date by hand. A plain `YYYY-MM-DD` is read off the string, so no timezone moves the day.
* Backend strings shown as they come use the same format: `d-M-Y h:i A` (Cash Transactions Report, the thermal receipt) and `d-M-Y` (messages).
* **Typed dates are dd-mm-yyyy** (2026-12-15): every date field shows and takes **14-12-2026**, a date and time **14-12-2026 20:05** (24-hour), whatever the browser's language. BaseInput draws `type="date"` / `"datetime-local"` with `DateTextInput.vue` (rules in `lib/dateText.ts`): separators fill in, a real date is required (31-02 never saves), the calendar button opens the browser's picker, and leaving unfinished text puts the last good value back. **The bound value is unchanged** (`YYYY-MM-DD` / `YYYY-MM-DDTHH:MM`), so payloads and `toBackendDateTime` are untouched. A new date field uses BaseInput.
* Not covered: `type="time"` fields (native), and CSV files that copy the API's raw values (ISO dates, which sort and import reliably).

## Inactive is a red badge (agreed 2026-12-08)

* Everywhere a status shows (Users, Roles, Phone Book in both logins, Banks, Clients, Customer Touch, Customer Touch Mappings, Fitem Boxes, and the View dialogs): **Active** green (`bg-emerald-50 text-emerald-700`), **Inactive** red (`bg-red-50 text-red-600`, the Items page's "No"). New pages do the same.
* The **Users page's Role filter leaves ADMIN out** (same rule as the form's Role list, `roleOffered`, plus the name).
* **Every status filter starts on Active only** (2026-12-08), and Clear goes back to it: Users, Roles, Phone Book (both logins; the app's gained an "Active and inactive" choice), Head Employee Mappings (employee and head status), Items ("Active: Yes"), Customer Touch Mappings ("Active only" ticked). New pages do the same.

## A filter's X shows everything (agreed 2026-12-08)

* The X on a dropdown filter resets it to show all values: `BaseSelect` goes to the list's own "all" option (value `'all'` or `''`) or else empties it, and hides the X when there's nothing to reset. A sort or other non-"all" dropdown sets `clear-to` to its default.
* Pages still open on their defaults (e.g. Active), and Clear still goes back to them.
* Date X's are unchanged: each report keeps its own empty-date rule.

## Every delete asks for a password (agreed 2026-12-08)

* **App:** the signed-in user's **own login password**, sent as `current_password` in the DELETE body (`login.password`, `EnsureLoginPassword`; 5 wrong tries lock 5 minutes).
* **Console:** the admin's **special password** (`special.password`).
* One prompt replaces the old Delete pop-up: `useConfirmedDelete` (`lib/confirmDelete.ts`) with `SpecialPasswordDialog`.
* A new delete route must carry its middleware (`DeletePasswordTest` fails otherwise). Not counted: removing a row on a form before Save, Transaction History's Hide, and column resets.

## Refresh shows a loader (agreed 2026-12-08)

* Every Refresh button uses `BaseButton`'s `loading` (spinning icon, disabled while the page reloads), bound to the page's `isLoading`.
* List and report pages wrap their results in `components/ui/LoadingOverlay.vue`: the rows stay, dimmed, under a "Refreshing…" pill. The first load keeps the page's own "Loading…" message. Company pages get it through `BalanceSheet` (`refreshing`) or their own wrapper.
* Transaction screens (Stocks, Cash to Gold, Gold to Cash, Purchase Gold, Sale Gold) get the button spinner only: their Refresh reloads dropdown lists, and an overlay would block the form.
* A new page with a Refresh button does the same.

## Users choose their table columns (agreed 2026-12-08)

* Every listing, report, company balance and history table has a **Columns** button: show / hide, reorder, Reset to default. Not on Closing Stock, entry grids, pickers, pop-up tables, print slips or balance cards.
* Saved per account in `column_preferences` (app user or admin; only hidden columns and the order): `GET|PUT|DELETE /column-preferences[/{tableKey}]` and the same under `/admin`. The owner comes from the token. No special password, not audit-logged.
* **Locked** (can't be hidden): each table's identity column. **Pinned** (can't be hidden or moved): S.No. / Select at the start, Actions / Print at the end.
* **Exports and prints follow the shown columns.** An untouched table keeps its usual file, including file-only fields; a customised one writes only its shown columns, in order (One Day Action then has a header per section). Items OB CB sends `columns=` to the server CSV (`ReportCsv`); Consolidated Reports builds its CSV in the browser (2026-12-22).
* Tables repeated on a page (OUT / IN, per head, per group) share one setup; One Day Action's Stock and Cash are separate.
* A column can **start hidden** (`startsHidden`, 2026-12-22; Items OB CB's Remarks): for such a column the saved `hidden` list records that the user switched it **on**, so the stored shape and the backend are unchanged.
* A new table does the same: declare its columns with `locked` / `pinned`, `useTableColumns('<table-key>', columns)`, render `.columns`, add `<ColumnPicker>`, and pass `.customKeys` to its export. Never change a table key or column key once released: saved setups refer to them.

## Production safety (2026-12-23)

* After the legacy site was found showing SQL, server paths and source code on error pages (Yii debug mode in production, pages without a login check) and passwords in its page source. Report for its developers: `Documents/Legacy-site-security-2026-12-23/` (outside the repo).
* **A production server never runs in debug mode** (`App\Support\ProductionSafety`, from `AppServiceProvider::register`): even with APP_DEBUG=true, `APP_ENV=production` forces it off, so an error answers `{"message":"Server Error"}` and the details go to the log.
* **The Swagger pages** (`/docs`, `/api/documentation`) answer 404 in production unless `API_DOCS_PUBLIC=true` (`ApiDocsAccess`, `config/app.php api_docs_public`).
* Rules for new code: every route sits behind `auth:api` / the admin guard except the two sign-ins (route:list shows 14 open routes, all login, OAuth, signed storage, docs or health); a reply never carries `$e->getMessage()` of a database or unexpected error (only our own `InvalidArgumentException` rule messages); no password or secret in frontend code; a password-gated page gets its data only after the server checks the password; no source maps in the production build. Tests: `ProductionSafetyTest`.

## Brand theme (agreed 2026-12-10)

* `frontend/SChains_ERP_Brand_and_Style_Guidelines.pdf` is the visual standard. Trialled on One Day Action, then rolled out to every page in both logins.
* It lives in `main.css` `@theme`, which redefines Tailwind's scales: slate = warm neutrals (50 ivory canvas, 900 graphite), brand = graphite with champagne tints, red / emerald / amber / sky = the guide's destructive / success / warning / info. New code keeps using the usual class names.
* **Charcoal sidebar** in both logins (`components/layout/navClasses.ts`): champagne marker on the active item.
* Inter for text, IBM Plex Sans Condensed (`font-figure`) for figures. **Compact density**: `DataTable` defaults to `compact` (about 36px rows).
* Not adopted from the guide: sentence-case renames of legacy labels, a Review step in transactions, its menu grouping, grey Inactive (stays red). Champagne `#C6A66B` is never used for text (2.3:1); gold text is `gold-700`.
* Polishing each page like One Day Action (figure font on weights and amounts, `DirectionTag` for IN/OUT, neutral total badges) is done **page by page**, when a page is next worked on.

## Compact density (2026-12-11)

* Legacy-style density, so more data shows with less scrolling. In use on **Stocks** and **every report page** (both logins, which share the views): One Day Action, Consolidated, Items OB CB, ID Wise, Item Conversion Group / Item Change History, Wastage / Gold Wastage, Cash Transactions Report, Daywise Grand, Metal Live and the company pages.
* A page switches it on with `useCompactPage()` (`lib/density.ts`). Shared controls then draw small: BaseInput / BaseSelect / BaseMultiSelect / BaseTextarea / BaseButton (`sm`, labels `text-xs`), BaseCard (`p-3`), PageHeader (one slim row, description beside the title from xl), DataTable (about 28px rows). A control's own `size` still wins; **BaseModal resets to comfortable**, so dialogs keep their spacing. Pages that don't call it are unchanged.
* Report filter cards: up to 6 filters per row (xl), the buttons in the grid's last free cells, gaps of 2–3. Summary tiles (OUT / TOTAL / IN) are inline lines, not stacked.
* Stocks: **superseded by the legacy layout (2026-12-24, below)**. Was: Users / Retailer / customer panel and Head Stocks on the left, View Notes and Transaction History on the right (2026-12-11: History ends level with Head Stocks and its rows scroll inside it; expanded notes take at most 45% of that height); entry rows on two lines (figures, then date-time and remarks); the sticky balance bar is **one line**.
* `<main>` is `min-w-0` (both shells), so a wide table scrolls inside its card instead of the whole page scrolling sideways. The shell frame and `<main>` are `relative` (2026-12-15): an absolutely placed element (a screen-reader label) had escaped the frame and made the browser window scroll, leaving a white band under the app. Page padding is p-3 on phones, p-6 from sm.
* **Remarks in tables are one line** (2026-12-15), truncated with the full text on hover and in print (`block max-w-[18rem] truncate print:max-w-none print:whitespace-normal`): Items OB CB, Consolidated, One Day Action, ID Wise, Item Change / Conversion History, Cash Transactions Report, the cash history tables, Customer FITEM entries, Salary Given, Wastage / Gold Wastage Report (2026-12-16). A new table does the same.
* **Stocks OUT / IN** (superseded 2026-12-24: now fixed at x 5 and 583, 548px each) sat side by side only when each got 35rem (the entry grids' width), else IN goes under OUT. Submit without a needed user scrolls to the Users dropdown and focuses it; with a retailer picked, the IN entries say they need a user (Stock Out takes a retailer).
* **Every other page followed** (2026-12-11): app Dashboard, Fitem Boxes, Clients, Customer Touch, Customer Touch Mappings, Bank Details, Cash Management, Sale Gold, Purchase Gold, Cash to Gold, Gold to Cash, Stock Auto Entry, Phone Book, System Settings, Orders, System Logs; console Users, Roles, Phone Book, Head Employee Mappings, Items, Customer Touch, My account and the three Salary pages. Not compact: the sign-in pages and placeholders. **A new page calls `useCompactPage()`.**

## Legacy layout, page by page (agreed 2026-12-24)

* The client expects **every button and table at the legacy screen's position and size**. Agreed: **layout only** (positions, sizes, labels; our brand colours and Inter / Plex fonts stay), measured at **1366 × 768**, page by page starting with Stocks. Measured off the live legacy site (read-only; `stock-details/get-history` approved as a read POST).
* **App frame** (app only; the admin console is unchanged): a **230px menu** (50px collapsed) and a **50px top bar** with the menu toggle (☰) on the left and the user's initial and name on the right (`AppShell`, `AppSidebar` `legacyFrame`). A page opts out of `<main>`'s padding with `meta.legacyLayout` (Stocks), since its offsets are measured from the content area's corner.
* Shared pieces: `BaseButton` sizes `xs` (22px, 12px text, the legacy btn-xs), `xs-tall` (30px), `legacy` (34px, 14px); `main.css` utilities `legacy-h34` / `legacy-h26` (control heights inside a wrapper) and `legacy-box` (a 26px read-only figure box); `ColumnPicker` `icon-only`.
* **Stocks** (at 1366 × 768, from the content corner): Clear (35, 5) 51 × 30; "Head Stocks :" with a print icon, the as-of date / time (162 / 139) and a plain 305px table (Item Name, (g) blank, Grams, %, Purity; Total, Cash, Active Orders); View Notes a 700 × 45 bar at (400, 5); "Transaction History :" at (400, 70) with **Columns, Show hidden, Print and Refresh as small icons at the end of that line**, the filters at the legacy widths (92 / 153 / 152 / 214, 30 apart), then a **160px box** that scrolls: Total above and below, legacy headings (Sno., Stock Type, Touch, Purity: labels only, the column keys are unchanged), a red per-row print, and **Load More** (10 more each press, appended) in place of the pager. Hide still works through the tick boxes.
  * Party row: "+ Add User" (see "Add User on the Stocks page" below), Users (452px); the Retailer column (+ Add Retailer, Retailer 162, Phone No 162) while no user is picked; the photo (150 × 150), Customer Comments (165 × 75, with a small Save) and Customer Deliver (134 × 34), each 30px apart. Phone Number Search (162) under the Users select.
  * Button rows (22px, legacy labels in capitals): OUT at x 5 (NEW OUT, ITEM CHANGE, ITEM CONVERSION, GMS OUT, NUMERIC WASTAGE OUT; once a party is picked a second row REPLY OUT, HIDE, REMAINDER, CASH OUT); IN at x 583 (NEW IN, GMS IN, NUMERIC WASTAGE IN, then REPLY IN, HIDE, CASH IN). Permissions as before.
  * **Not built yet, in place and disabled** with a "Not built yet" tooltip: Order and View on each grid row, REPLY OUT / IN, both HIDE buttons (what the legacy HIDE does is unknown: open point), REMAINDER, Assign to Employee, Employee Deliver.
  * Grids: OUT and IN each 548 wide, the header band always shown, three lines per row (date, item, grams, touch, waste, WValue, purity, − / +; Order, Description, Waste %; View, Item remarks), scrolling sideways inside their 548px as on the legacy page.
    * **Aligned** (2026-12-24, asked for: "few misalignments… give a small line to distinct between the ends"): every field in the grids is **30px** (`legacy-h30` in `main.css`; WValue / Purity boxes `legacy-box`, also 30px) and white, on **three lines at 8 / 46 / 84px** from the row's top in every column; **thin column lines** (slate-200) between the columns and a slate-300 line under each entry. Date-Time column 160px (date and time no longer clipped by the calendar icon), Purity 64px; the table is 717px, so it scrolls sideways inside 548px. Remarks (ours) sits on line 2 across Grams and Touch; Pick lots on line 3; − on line 1, + on line 2. Layout only: same fields, handlers and checks. `e2e/stock-legacy-out.spec.ts` checks the heights, lines and dividers.
  * Under them: OUT / TOTAL / IN as three centred columns (Grams, Purity, Wastage, 3 decimals), Submit and Clear centred, and with a party picked the red **"Purity : <company_name> Bal CB = <the party's purity>"** line (from the users list, reloaded after each save). The title row, the dashed "queue here" notes and the sticky balance bar are gone.
  * Vertical positions follow the data (a longer Head Stocks list pushes the rows down, as on the legacy page); `e2e/stock-legacy-out.spec.ts` checks the fixed spots.
  * **Responsive** (agreed 2026-12-24, "make the stock page responsive based on screen size"): the widths are **shares of the content area** (grids of 400 : 701, OUT / IN halves, Users 40%, the history filters 92 : 153 : 152 : 214), so at **1366 the legacy spots and sizes are exact**, wider screens stretch in the same proportions, and **below 1280px (xl) the columns stack** (Head Stocks, then View Notes and the history; OUT above IN; one column on a phone). The entry grids keep their 662px minimum and scroll sideways inside their half; nothing scrolls the page sideways at any size (checked at 1920, 1366, 1280, 1024, 768 and 390). A hidden "Row actions" label in the grids had made the page scroll 76px sideways at 1366: each grid's scroll box is now `relative`.
* Next pages follow the same way: measure the legacy page at 1366 × 768, set `meta.legacyLayout` if it needs the unpadded content area, reuse the pieces above.

## Stocks page: GMS and Numeric Wastage are the legacy dialogs (agreed 2026-12-24)

* Read off the live legacy dialogs at 1366 × 768 (read-only; their form pages `gms-history/create-gms` and `numeric-wastages/create-nw` are GETs, added to the guard's form pages). **Both save at once from their own dialog**, as the legacy forms post themselves (`gms-history/create-gms`, `numeric-wastages/create-nw`); nothing goes through the page's Submit. The legacy page code has nothing that copies a dialog's rows into the main grids (checked for GMS, Numeric Wastage, Item Change, Item Conversion, FITEM and Metals); what the legacy server answers after a save can't be seen without saving.
* **GMS OUT / GMS IN** (`GmsEntryModal`, `direction`; rules in `lib/gmsEntry.ts`): title "Create new Gms Entry" both ways, 900px. **Users** (390) and **Customer Touch** (250), a green **Add** on the right, then rows of Item ("GOLD => 0", the head's grams), Grams, Stone, Wastage (%), Hallmark, MTouch, MTouch Wastage, Total, −; a Total row (Grams, Stone, Wastage % with the wastage grams in brackets, MTouch Wastage, Total); Close left, Save right.
  * Rules (the legacy dialog's code): net = grams − stone; **MTouch Wastage = net × Hallmark ÷ MTouch − net** (worked out, 3 decimals, **can be negative**: the server's `min:0` on `mtouch_wastage` was dropped); Total = (net + net × wastage %) × Hallmark ÷ 100. Picking an item sets Hallmark and MTouch to its `item_touch`; a new row starts at 92 / 92, grams, stone and wastage 0. OUT: METAL opens the lot picker; Stock Not Available. IN: neither. The brackets add up the rows' wastage grams (the legacy adds a running %, which only agrees for one row).
  * **Users** (agreed): the dialog opens with or without a user picked on the page, starts on the page's user, and **picking one in the dialog picks it on the page too** (`v-model:user-id` on `selectedUserId`). Same list and label as the page's Users (`lib/stockUserLabel.ts`).
  * **Customer Touch** (agreed): lists the picked user's active customer touches (`GET /customer-touch-user-mappings?user_id=`), **saves nothing** (the legacy dialog's code does nothing with it; what its server does is unknown: open point).
* **NUMERIC WASTAGE OUT / IN** (`NumericWastageModal`, `direction`; rules in `lib/numericWastage.ts`): title "Add Numeric Wastages", 900px, the legacy has **no user field**. **OUT has a Users dropdown** (ours, asked for 2026-12-24; 390px, as GMS): it opens on the page's user, and picking one there picks it on the page too (`v-model:user-id`). **IN keeps none**: the entry is with the page's picked user (none: the dialog says to pick one). A green Add, rows of Item, Grams, Touch, Pcs (No. of Pcs, Amount/Pcs under it), Wastage (the **Waste** dropdown, `wastage_details`, filling the wastage per piece under it and saving `waste_id`), WValue, Total, −; a Total row (Grams, Pcs, Wastage, WValue, Total); Close left, Save right.
  * Rules: Touch starts at 92 and **picking an item leaves it alone**; WValue = pcs × wastage, Total = (grams + WValue) × touch ÷ 100, **blank until pcs and wastage are both filled**. **Lot-picker items (METAL) aren't listed** (agreed, as the legacy). OUT: Stock Not Available (form and server, also when a correction re-runs it); Amount/Pcs still records the cash payout. IN: no check.
  * **NUMERIC WASTAGE OUT opens this dialog** instead of adding rows under NEW OUT (the inline `NumericWastageOutPanel` is gone, so the page's OUT totals and Submit cover NEW OUT only).
* **Dropped** (agreed): Date-Time, Remarks and Item remarks on both dialogs, and GMS's Thread (hidden on the legacy, sent as 0). Entries are dated when saved. Every field is 30px as the Stocks grids. Replaced files: `GmsOutModal`, `GmsInModal`, `NumericWastageInModal`, `NumericWastageOutPanel`. Tests: `StockOutLegacyRulesTest`, `gmsEntry.spec.ts`, `e2e/stock-legacy-out.spec.ts` (opens and closes the dialogs; stock writes blocked).

## Add User on the Stocks page (agreed 2026-12-24)

* The one user creation in the app besides Add Retailer: the Stocks page's "+ Add User" opens a dialog (`AddUserModal`, rules in `lib/quickAddUser.ts`) with **Role, Name, Phone Number and Head lists, all required**. The admin fills in everything else later in the console (Users).
* **Who:** heads and users with "Can act as head" (`act.as.head`; the button is disabled for anyone else). **No password prompt**; every add is in the system log (`USER_QUICK_ADD`).
* **Roles:** every active role but **ADMIN and HEAD** (heads stay console-only). **Head lists:** HEAD users, at least one; the **signed-in user is always one of them** (ticked and locked, added on the server too), so the new user is in their own Users dropdown at once and is picked there after saving.
* **No sign-in until the admin sets one:** the name is also the user name (so it must be unique: "A user with this name already exists.") and the password is random.
* The role's **profile defaults** apply as on the console's form (category, primary item, starting permissions such as SALARY's salary person, joining date today); the user goes into the **Phone Book**.
* `POST /user-details/quick-add` (`QuickAddUserController`): validates the four fields, then builds the user through `UserDetailController::store`, so the row, mappings and item rows are exactly the console's create. The general `POST /user-details` in the app still takes only Add Retailer's customer (`EnsureQuickAddCustomer`). Tests: `QuickAddUserTest`, `quickAddUser.spec.ts`, `e2e/stock-legacy-out.spec.ts` (opens and closes the dialog, never saves).

## Dashboard (agreed 2026-12-16)

* The **first menu item and the home page in both logins** (the console used to open on Users; `router/realms.ts`). Read-only. `DashboardService`; app `GET /dashboard` (`DashboardController`), console `GET /admin/dashboard` (`AdminDashboardController`).
* Every figure comes from its report's own code, so they match (checked on Aiven 2026-12-16):
  * **Balances:** the Stocks page's Head Stocks (live, `getHeadStocks`) item rows and totals, plus `rak_cash_balance` and `rak_rtgs_balance`.
  * **Today:** One Day Action's totals for today (`ReportService::getOneDayTotals`, the same stock and cash queries): stock IN / OUT entries, grams and purity; cash Receive / Pay (`CASH_IN_TYPES`) entries and amount.
  * **Recent activity:** the latest 15 system log entries (`ACTIVITY_LIMIT`), labelled as on System Logs.
* **App:** the signed-in user's own balance (Gold balance, Cash balance, Gold by item) and today. A head sees **everyone's** latest actions, with View all → System Logs (heads only); anyone else their own (agreed).
* **Console:** **special password on every load** (agreed), as the company pages (`useCompanyLoad`, `CompanyLocked`). The admin holds nothing, so: every head's totals (Heads' gold, Heads' cash, a Heads' balances table with Columns), today across all heads, **Users by role** (every role but ADMIN, active and switched-off users, deleted left out; a switched-off role shows the red Inactive badge), everyone's latest actions.
* **Reminders** (app only; admins have no notes): the same notes as the Stocks page's View Notes (`reminders` table). **Only the user's own notes everywhere** (added by them or assigned to them, agreed): `GET /reminders` is scoped, another user's note is a 404. **A due date only, no repeat** (agreed). Open first, earliest due first, then undated, completed behind "Show completed". Overdue red, due today amber. New note: Note, Due date (today), Assign to (Me or one of their mapped users). Mark done / reopen; Delete asks for the login password.
  * Every reminders endpoint answers in the envelope with one flat row (ids plus `added_by_name` / `assign_to_name`, `remainder_at` "YYYY-MM-DD"). Not paginated yet (`BACKEND_TODO.md` §8).
* **No pending orders card:** Orders isn't built, so the stored order totals are always 0. Add it when Orders comes.
* **Charts** (2026-12-16, agreed: all four, last 7 days, the item pie on both measures). Every chart has its figures beside it or behind a Chart | Table switch.
  * **Daily bars, both logins:** `trend` in both payloads, the last 7 days (`DashboardService::TREND_DAYS`, oldest first, today last), each day One Day Action's totals (`ReportService::getDailyTotals`, one `getOneDayTotals` per day; app: the user's own, console: all heads). Two cards, never one chart with two scales: **Stock in / out** (grams, IN left, OUT right) and **Cash receive / pay** (₹). The tooltip lists both with their entry counts; the axis says "16-Dec", the tooltip and table the full date.
  * **Gold by item pie, both logins** (`ItemBalanceCard`): a **Purity | Grams** switch (Purity first). App: the user's Head Stocks rows; console: `items_total`, every head's items added up (bcmath, Orders No order). The item table is the legend, with a Share column. An item keeps its colour on both measures. Past 5 items the smallest fold into a grey **Other**. Items below zero can't be drawn: they stay in the table, without a swatch, and are named under the pie.
  * **Console only:** **Users by role** as a pie beside the role list (with shares; a role without users shows "–"), and **purity per head** as bars around zero above the Heads' balances table (blue right above zero, red left below).
  * **Colours** (`lib/charts.ts`, checked with the dataviz palette validator, not by eye): IN / Receive `#0b6e47`, OUT / Pay `#d67b7b`, the guide's green and red stepped apart because its own pair is too close for red-green colour blindness. Pie slices blue, orange, aqua, yellow, magenta, Other `#6b675f`. Above / below zero blue / red. Text never takes a series colour.
  * Generic pieces in `components/charts/` (`ChartCard`, `GroupedColumnChart`, `PieChart`, `DivergingBarList`, `SegmentedSwitch`), drawn in HTML / SVG with no chart library. A new chart reuses them and `lib/charts.ts`.
* Components in `components/dashboard/` (`DashboardTile`, `TodayTiles`, `ActivityFeed`, `ItemBalanceCard`, `DailyTrendCharts`, `RemindersPanel`); helpers in `lib/dashboard.ts`.

## Side menus (agreed 2026-11-24)

* **App:** Dashboard (first since 2026-12-16), Stocks, Cash Management, Consolidated Reports, Items OB CB, One Day Action Report, Item Conversion Group History, Item Change History (2026-11-25, each with its permission), *company group*, ID Wise, Phone Book. Every other screen is in **More** at the bottom (Wastage Report and Gold Wastage Report there since 2026-12-03, heads only).
* **Console:** Dashboard (first since 2026-12-16), Roles, Phone Book, Users, ID Wise, One Day Action Report, Item Conversion Group History, Item Change History, Consolidated Reports, Items OB CB, Wastage Report, Gold Wastage Report (2026-12-03), *company group*, Customer Touch, Items, Salary (a group since 2026-12-10: Salary Components, Salary Details, Salary Given Details), then Head Employee Mappings and My account.
* **Company group** (both logins): headed with the `company_name` system setting (NIHAA JEWELS; heads can change it in System Settings). Children: Roles History, Customers, Employees, Customer FITEM, Completed History Report, Closing Stock (2026-12-02). Retailers is hidden in both logins since 2026-12-16.
* **Not built yet:** none. Every company page is built since Customer FITEM (2026-12-10), so `COMING_SOON_PAGES` is empty and every company page is heads only in the app (a non-head has no company group). `ComingSoonView` stays for a future page.
* The menus live in `lib/nav.ts` (`buildNavItems`, `companyGroup`, `COMPANY_PAGES`) and `admin/lib/nav.ts` (`buildAdminNavItems`).
* **Items** (2026-11-24): in the console only. Heads read items (`GET /items`, every dropdown) but can't change them.
  * Columns follow the legacy list: Item Name, Item Touch, Is Need Fitem Shown, Is Active, Orders No.
  * **Orders No** (`items.order_no`) is unique, 1 or more; a new item gets the next free number. `GET /items` sorts by it (then name), so **every item dropdown and list follows it**. Don't re-sort items in the browser.
  * An item still used anywhere (users' items, stock, history) can't be deleted, because deleting would cascade into balances and history. Switch it off instead.
  * **Opens Lot Picker** (2026-12-23, ours, after Is Need Fitem Shown): which items open the lot picker (MetalPickerModal) on Stock Out / In, GMS Out / In, Item Change and Item Conversion. A Yes / No switch in the list and a tick box in the form. Stored in the `metal_popup_items` setting (`App\Support\LotPickerItems`), not on the item; every item in `GET /items` and `/admin/items` carries `opens_lot_picker`, and `isMetalItem` follows it (the setting is the fallback). System Settings refuses the key (422, pointing here). A deleted item leaves the list. Only Metal is on so far; whether FITEM's legacy popup is the same lot list is unconfirmed.
* Other setup screens (fitem boxes, customer touch, banks, cash categories, system settings, system logs) stay with heads in the app. **Each page prompt decides** whether a screen belongs in the console or the app; move it then.

## A different form for each role

* `App\Support\UserFormProfiles` is the single source of truth. It maps a role name to the form sections and permission flags that role allows.
* The console draws the form from `GET /api/v1/admin/user-form-profiles`.
* `ApplyUserFormProfile` enforces the profile on save.
* A role without a profile gets the full form: every section except the role-only ones (`ROLE_ONLY_SECTIONS`: HEAD's Head users, SALARY's Additional phone, EMPLOYEE's Alloy value / Is outside vendor). Their input is dropped on save too (fixed 2026-11-25).
* **No Cash heads** (agreed 2026-12-17, "there must be no cash head separately"): a user's heads are its **Head lists**, for stock and cash alike. No form shows Cash heads (`RETIRED_SECTIONS`) and `cash_head_mappings` is dropped on save for every role. The `cash_head_employee_mappings` table, its rows (5 test rows, each also in Head lists) and the console's `/admin/cash-head-employee-mappings` routes are kept but nothing reads them.
* **Profiles so far: ADMIN (not assignable, see above), HEAD, CUSTOMER, SALARY and EMPLOYEE.** Add one entry per role as the user specifies it. PURCHASE and the other roles still get the full form.
* A profile can also set `signs_in: false` (no Name or Password on the form; the name follows the user name and a random password is set), `default_category` and `default_primary_item` (what a new user starts with), `default_flags` (permissions a new user starts with on) and `joining_date_defaults_to_today`. On create, the defaults follow a role change (`applyRoleDefaults` in `admin/lib/userForm.ts`).
  * CUSTOMER: no sign-in, PURITY, GOLD. Customers are records for tracking, not accounts. Its switches include Customer FITEM's two (2026-12-10).
  * SALARY: no sign-in, GRAMS, GOLD, salary person YES, joining date today, plus an Additional phone no.
  * HEAD: category BOTH and GOLD as the primary item (2026-11-24).
  * EMPLOYEE (2026-11-25): the legacy employee form. No sign-in, BOTH, GOLD, joining date today; Head lists, items, balances, image, joining date, plus **Alloy value** (`alloy_value`, 0 or more, 3 decimals, stored only) and **Is outside vendor** (`is_outside_vendor`, separate from the "Show outside" permission). No permission switches; existing employees keep their saved switches.
  * The GOLD item exists on Aiven since 2026-11-24 (item #9, created with the table defaults: default touch 92, item touch 0). Item rows on the form: the item and Primary can be changed; grams and purity stay read-only, because transactions keep them.
* **Opening balance updates** (2026-11-24): the only manual way to change a user's balances.
  * The buttons: Grams / Purity on each item row, and GRAMS / PURITY / CASH / RTGS on the balances. The modal has Remarks, Previous, Value and Closing, where closing = previous + value (negative reduces).
  * An item's grams or purity also moves the grams or purity grand total by the same value. The grand-total buttons change only the grand total.
  * Existing user: `POST /admin/user-details/{id}/opening-balance`, saved at once.
  * New user: the entries wait on the form and go with the create request as `opening_balances`, in the same transaction.
  * Always the special password. Every change is recorded in `opening_balance_updates` (`OpeningBalanceService`, bcmath, row locks) and the admin audit log.
* Phones: `phone_no` is required and `additional_phone_no` optional (SALARY only so far). Both are exactly 10 digits, and no number may belong to two users in either column.
* Only HEAD users can be chosen as heads (Head lists) or listed as a head's Head users. A head's Head users are its links to other heads only.

## Permissions drive what each user sees

* A user sees in the app only the features switched on for them.
* **Frontend:** `lib/appPermissions.ts`, `useAuthStore().can()`, `permission` on nav links, `meta.permission` on routes.
* **Backend:** `user.permission:<flag>` (`EnsureUserPermission`) on endpoints that belong to a single feature.
* Existing users start from what's saved; nothing is backfilled.

## Special password

The admin's second password is required for:

* assigning or changing heads (head lists, head users);
* opening balance updates (below);
* every delete in the console (users, items, customer touch, phone book contacts, cash head mappings; 2026-12-08). The app's deletes ask for the login password instead (below "Every delete asks for a password");
* showing the masked per-day salaries on the Users page (2026-12-08);
* every load of the Salary pages, and their deletes (2026-12-10);
* Every special-password field (and the app's login-password prompt, which shares `SpecialPasswordDialog`) has an **eye** to show / hide what was typed and a **copy** button (2026-12-10): `BaseInput` `secret`, `lib/clipboard.ts`. Ctrl+C still does nothing while it's masked.
* switching a role on or off;
* **every load of a company group page** (2026-12-02), in **both logins**: opening it from the menu (moving between company pages asks again), a refresh, every filter change, Refresh and Export. The password goes with that one request (`X-Special-Password`) and is never stored.
  * Console: the admin's own special password (`special.password`). App: any active admin's special password (`company.password`, `EnsureCompanyPassword`), since app users have none. 5 wrong tries lock it for 5 minutes (per admin / per app user).
  * Pages that load data check it on their endpoint (Roles History, Customers, Employees, Completed History Report). Pages not built yet check it with `POST /company/verify-password` (app) / `/admin/company/verify-password` (console) through `CompanyPageGate`. Each new company page must do the same.
  * Page opens are not written to the audit log (it records changes only).
* **Development switch** (2026-12-23): `SPECIAL_PASSWORD_ENABLED=false` in the backend's `.env` turns the special password off everywhere, in both logins. `App\Support\SpecialPassword::enabled()` is read by the only two checks (`RequireSpecialPassword`, `EnsureCompanyPassword`); every API response carries `X-Special-Password-Required: 1|0` (`AnnounceSpecialPassword` on the `api` group, CORS-exposed), which the API client copies into `lib/specialPasswordSwitch.ts`. While off, `SpecialPasswordDialog` confirms itself with an empty password and shows nothing (it appears only if the server still refuses), and the inline fields (user form, opening balances, Head Employee Mappings) are hidden and not required. **A production server always asks**, whatever `.env` says. The app's login-password prompt for deletes (`kind: 'login'`) is not affected. A new special-password check uses those two middlewares or `SpecialPassword::enabled()`; a new inline field hides on `specialPasswordRequired`.

---

# How Each Page Gets Built

The user sends one page at a time, with screenshots of the legacy software.

1. **Read the screenshots.**
   * List every field, button, column, filter and action.
   * Map each one to a database column or endpoint.
   * Note what's missing in the backend.
2. **Clarify before implementing.** Post the plan:
   * fields → columns;
   * new columns or endpoints;
   * where the page lives (console or app);
   * which role profile or permission governs it;
   * any change to existing behaviour.

   Ask about anything ambiguous with AskUserQuestion, giving a recommendation. **Do not start until the user confirms.**
3. **Implement the backend and frontend together.** A contract change updates both sides in the same piece of work.
4. **Test every implementation.** Everything must pass before reporting (see Testing).
5. **Report** what was done, the test results, any test data left on Aiven, and open points. **Never commit.** The user commits.

---

# Testing

Every implementation runs all of these:

* **Backend:**
  * `php artisan test`. Add or extend a feature test for each behaviour.
  * After route changes, `php artisan route:list` plus a check that every referenced controller method exists.
* **Frontend logic:** `npm test` (Vitest, `frontend/tests/unit/`).
  * It goes through `scripts/vitest.mjs`. On Windows, a lowercase `c:\` working directory otherwise makes Vitest load twice.
* **Types and build:** `npx vue-tsc --build --force` (covers the tests too) and `npm run build`.
* **Browser:** `npm run test:e2e` (Playwright, `frontend/e2e/`).
  * Add a test for each new page: sign in, open the page, check its fields for each role.
  * Look at the screenshots in `frontend/test-results/screens/` before reporting.
  * These tests only read: the dev database is the shared Aiven one.
  * **A test that opens a password prompt on a writing action** (a status switch, a Delete) must block that request with `page.route(…, r => r.abort())` and skip when responses carry `X-Special-Password-Required: 0`: with the development switch off the prompt confirms itself. On 2026-12-24 the role-status test switched HEAD off on Aiven this way (restored the same day).
  * Credentials live in `frontend/.env.e2e`, which is git-ignored (template: `.env.e2e.example`).
* **PostgreSQL:**
  * Exercise the change through the running API: a temporary `php artisan serve --port=8010`, because port 8000 is the user's `start-dev`.
  * Use clearly tagged test rows (`zz_...`).
  * Clean up and report what's left.
