<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { useCompanyName } from '@/lib/companyName'
import { categoryShowsPurity } from '@/lib/userCategory'
import { itemsApi } from '@/lib/itemsApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { bankDetailsApi } from '@/lib/bankDetailsApi'
import { api, ApiError } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import HeadStockSummaryPanel from '@/components/stock/HeadStockSummaryPanel.vue'
import TransactionHistoryPanel from '@/components/stock/TransactionHistoryPanel.vue'
import ViewNotesPanel from '@/components/stock/ViewNotesPanel.vue'
import UserPickerPanel from '@/components/stock/UserPickerPanel.vue'
import CustomerContextPanel from '@/components/stock/CustomerContextPanel.vue'
import RetailerPickerPanel from '@/components/stock/RetailerPickerPanel.vue'
import StockOutPanel from '@/components/stock/StockOutPanel.vue'
import StockInPanel from '@/components/stock/StockInPanel.vue'
import ItemChangeModal from '@/components/stock/ItemChangeModal.vue'
import ItemConversionModal from '@/components/stock/ItemConversionModal.vue'
import GmsEntryModal from '@/components/stock/GmsEntryModal.vue'
import NumericWastageModal from '@/components/stock/NumericWastageModal.vue'
// Reused rather than rebuilt: it already handles both directions and every
// payment method, and Cash In here is the same transaction Cash Management
// records — see the project's component-first rule.
import CashTxnEntryModal from '@/components/cash-txn/CashTxnEntryModal.vue'
import { allowedCashActions } from '@/lib/cashActions'
import type { BankDetail, Item, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Stock Management — consolidated OUT/IN quick-action page
|--------------------------------------------------------------------------
| Rebuilds the legacy "Stock" screen's two-column OUT/IN button layout,
| following the same activeModal-ref + modal-per-action pattern as
| CashManagementView.vue. Unlike Cash Management, there's no page-level
| Head/User gate here — each stock form already collects its own
| given_by/given_to (or user_id, for Item Change/Conversion) internally,
| so all 8 actions are available as soon as items/users have loaded.
|
| Replaces the former separate routes: Stock Out, Stock In, GMS Out,
| GMS In, Numeric Wastage In (now modals here), plus two screens that
| had no frontend before at all: Item Change, Item Conversion, and
| Numeric Wastage Out.
|
| Both of the long-standing gaps here closed in PR #42 — re-verified
| against the backend source on 2026-09-15 rather than trusted:
|  - Item Change / Item Conversion can now attach a real stock_in_id for
|    ANY item, not just Metal, via GET /stock-details/available-lots. Both
|    modals open the shared lot picker; see ItemChangeModal's comment.
|  - POST /v1/stock/hide is reachable and HideStockRequest now exists
|    (app/Http/Requests/HideStockRequest.php, rules: stock_ids array of
|    ids that must exist). Wired to the selection checkboxes in
|    TransactionHistoryPanel. The earlier note here said the class was
|    missing and every call 500'd; that was true when written and is not
|    any more.
|  - POST /v1/stock/cash-out likewise went from "implemented with no
|    route" to routed (CashOutModal). Since 2026-12-24 CASH OUT opens Cash
|    Management's Pay dialog instead (POST /cash-txn-details/out); the
|    route stays, unused by this page.
|
| The full "Add User" header action is gone (agreed 2026-11-20): admins
| create users and assign them to heads in the admin console. "Add Retailer"
| stays — the two-field quick-add on RetailerPickerPanel itself (see that
| file and AddRetailerModal's comment), directly above the Retailer
| dropdown, the same place the legacy screen puts it. The backend accepts
| only that customer from here (EnsureQuickAddCustomer).
|
| The legacy screen's item-wise stock summary panel (METAL/GOLD/FITEM/
| STONE totals with grams/%/purity, Cash, Active Orders) is now
| HeadStockSummaryPanel, and the Transaction History table is now
| TransactionHistoryPanel — both below, backed by GET
| /stock-details/head-stocks and GET /stock-details/history respectively
| (neither route existed when this view was first built — recheck the
| backend on every pull, per project rules; POST /stock/numeric-waste-in
| used by NumericWastageInModal similarly went from unreachable to
| registered between pulls).
|
| selectedUserId (UserPickerPanel, left column) scopes TransactionHistory-
| Panel (as head_id). CustomerContextPanel (Customer Touch/photo/comments/
| Deliver, right column, legacy screen's lower-middle block) is scoped to
| activeCustomerId instead — selectedUserId if one is picked, otherwise
| selectedRetailerId — since a retailer is just another user_details row
| and the panel works identically for either; see its own comment for why.
| Customer Deliver has no backing endpoint yet (order_details table
| doesn't exist); the comments textarea saves for real via
| PUT /user-details/{id}/update-cc — see CustomerContextPanel's comment.
|
| Stock Out/In ("NEW OUT"/"NEW IN") are StockOutPanel/StockInPanel, not
| modals — the legacy screen never opens a dialog for these: clicking a
| button appends a row to that action's own dense inline grid, and rows
| just sit there ("stored in session") until the ONE shared Submit button
| below fires every panel that has pending rows at once. Each panel still
| posts to its own distinct endpoint separately (POST /stock/out,
| /stock/in) — this is NOT merged into a single combined request (e.g.
| the Auto Entry endpoint), just triggered together. handleSubmitAll
| calls each panel's exposed submit() via Promise.allSettled and only
| refreshes Head Stocks/Transaction History once afterward if at least
| one actually succeeded. The shared OUT/TOTAL/IN bar sums each panel's
| exposed `totals` computed.
|
| given_by/given_to come from page context (the logged-in head +
| selectedUserId) rather than per-row pickers on any of the panels —
| see StockOutPanel's comment for the full contract each one implements
| (addRow/submit/clear/hasRows/totals).
|
| Item Change, Item Conversion, GMS OUT / IN and NUMERIC WASTAGE OUT / IN
| are dialogs (ItemChangeModal, ItemConversionModal, GmsEntryModal,
| NumericWastageModal), opened via activeModal like Add User / Add
| Retailer: NOT part of entryPanels or the shared Submit. Each saves on
| its own, as the legacy dialogs post their own forms. Since 2026-12-24
| GMS and Numeric Wastage are the legacy dialogs field for field (see
| their comments): GMS has its own Users dropdown, bound to selectedUserId
| (picking one there picks it on the page too) plus Customer Touch;
| Numeric Wastage OUT has a Users dropdown bound the same way (ours; the
| legacy has none), IN uses selectedUserId. NUMERIC
| WASTAGE OUT used to add rows under NEW OUT (NumericWastageOutPanel),
| saved by Submit; it opens its dialog now, as the legacy button does.
| Item Change and Item Conversion are always on the logged-in user's own
| stock (since 2026-11-13), so they ignore the picked user.
|--------------------------------------------------------------------------
*/

const auth = useAuthStore()
const toastStore = useToastStore()

const items = ref<Item[]>([])
const users = ref<UserDetailListItem[]>([])
const banks = ref<BankDetail[]>([])
const isLoading = ref(false)
const loadError = ref('')
const selectedUserId = ref<number | null>(null)

// Retailer is the alternative to picking a real user — RetailerPickerPanel
// only shows while selectedUserId is null. But UserPickerPanel is always
// visible, so a user can be picked at any time regardless of a prior
// retailer selection; without this, a stale retailer id would keep riding
// along into a StockOutPanel submit for a completely unrelated user.
const selectedRetailerId = ref<number | null>(null)
watch(selectedUserId, (id) => {
  if (id !== null) selectedRetailerId.value = null
})

// Whichever party is actually in play — a real user, or a retailer picked
// instead. Feeds two different things that both treat a retailer as just
// another user_details row: StockOutRequest's required given_to (retailer_id
// is a separate, optional flag on top of it, not a substitute), and
// CustomerContextPanel's photo/comments/touch/deliver, which work
// identically for either.
const activeCustomerId = computed(() => selectedUserId.value ?? selectedRetailerId.value)

/*
|--------------------------------------------------------------------------
| What shows depends on whether a user is picked, and what role they are
|--------------------------------------------------------------------------
| Taken from the legacy screens (five reference screenshots, 2026-10-11),
| which gate this screen in two separate ways. Keeping them separate here
| because they genuinely are separate — conflating them is the easy mistake:
|
|  1. A USER IS PICKED (any role) unlocks the second half of each action
|     row. With nothing picked the legacy screen shows five OUT actions and
|     three IN; picking anyone — customer, employee, invest alike — reveals
|     the rest. So this is NOT role-driven, despite looking like it.
|
|  2. THE ROLE drives the right-hand panel only: who gets a deliver button
|     and which one.
|
| Matched on the role NAME, not its id. `type` is the role string the
| backend already sends on each user row (UserDetailController:62), and
| names survive the id drift between environments that has bitten this
| project repeatedly. It also means INVEST starts working the day the
| backend adds it, with no change here — see the ask in BACKEND_TODO.md.
|--------------------------------------------------------------------------
*/

const selectedUser = computed(() =>
  activeCustomerId.value === null
    ? null
    : (users.value.find((u) => u.id === activeCustomerId.value) ?? null),
)

/** Role name, upper-cased. Null when nothing is picked. */
const selectedUserRole = computed(() => selectedUser.value?.type?.trim().toUpperCase() ?? null)

/** Gate 1: the extra actions the legacy screen reveals once anyone is picked. */
const hasUserSelected = computed(() => activeCustomerId.value !== null)

// Gate 2 lives in CustomerContextPanel, which is the only thing it affects —
// `selectedUserRole` is handed to it as a prop. Every role that is not
// CUSTOMER or EMPLOYEE gets the INVEST treatment there: comments only, no
// deliver action. That is what the legacy INVEST screen shows, and a safe
// default for HEAD/PURCHASE/SALARY, none of which the screenshots covered.

/*
|--------------------------------------------------------------------------
| "Select a user" surfaced as a field error, not a toast (2026-10 request)
|--------------------------------------------------------------------------
| Every entry panel/modal below used to block the operator BEFORE they
| could type anything — addRow() (or, for the modals, the open button
| itself in effect, since their own submit ran the same check) refused to
| proceed and toast.show()'d "select a user first." That meant filling in
| grams/touch/item/etc. was only possible after picking a user, which is
| backwards from how an operator actually works: pick the item and amount
| while deciding who it's for, not the other way round.
|
| Now every panel/modal lets you fill in everything regardless, and the
| check happens once, at submit — each one's submit()/handleSubmit() still
| refuses to POST without its required id, but instead of a toast (which
| scrolls away and doesn't point at anything) it emits `missingUser`, which
| sets this shared message and shows it as a red border + message directly
| on UserPickerPanel's dropdown (`:error` — the same mechanism BaseSelect
| already uses for every other field-level error on this page, just aimed
| at a dropdown that lives outside the panel raising it instead of a field
| inside it).
|
| One message for every panel rather than one ref each: they all fail for
| the same reason (no user picked — StockOutPanel's retailer alternative is
| the only variation, handled by clearing on retailer selection too, right
| below), so a shared string is simpler than eight near-identical refs and
| avoids the message flickering between slightly different wordings
| depending on which panel happened to fail last.
|
| Cleared the instant either a user or a retailer is actually chosen — not
| on next submit — so fixing the problem visibly fixes the field, matching
| how BaseSelect's own field errors behave elsewhere (CashTxnEntryModal,
| AddRetailerModal, etc. all clear on the next valid input, not on retry).
|--------------------------------------------------------------------------
*/
const userSelectionError = ref('')
watch([selectedUserId, selectedRetailerId], ([userId, retailerId]) => {
  if (userId !== null || retailerId !== null) userSelectionError.value = ''
})
// The Users dropdown sits at the top of the page while Submit is at the
// bottom, so the message alone was off-screen and Submit looked dead
// (2026-12-15, "could not submit stock in"). Bring the dropdown into view
// and focus it. With a retailer picked, only the IN entries can land here
// (Stock Out accepts a retailer), so say that rather than "select a user".
const userPickerBox = ref<HTMLElement | null>(null)
function flagMissingUserSelection() {
  userSelectionError.value =
    selectedRetailerId.value !== null
      ? 'IN entries need a user from Users: a retailer is used for Stock Out only.'
      : 'Select a user before submitting.'
  void nextTick(() => {
    const box = userPickerBox.value
    if (!box) return
    box.scrollIntoView({ block: 'center', behavior: 'smooth' })
    box.querySelector<HTMLElement>('button, input')?.focus({ preventScroll: true })
  })
}
const isSubmittingAll = ref(false)

const headStockPanelRef = ref<InstanceType<typeof HeadStockSummaryPanel> | null>(null)
const txnHistoryPanelRef = ref<InstanceType<typeof TransactionHistoryPanel> | null>(null)
const stockOutPanelRef = ref<InstanceType<typeof StockOutPanel> | null>(null)
const stockInPanelRef = ref<InstanceType<typeof StockInPanel> | null>(null)

const entryPanels = computed(() =>
  [
    stockOutPanelRef.value,
    stockInPanelRef.value,
  ].filter((p): p is NonNullable<typeof p> => p !== null),
)

const zeroTotals = { grams: 0, purity: 0, wastage: 0 }
function sumTotals(...parts: Array<{ grams: number; purity: number; wastage: number }>) {
  return parts.reduce(
    (acc, t) => ({ grams: acc.grams + t.grams, purity: acc.purity + t.purity, wastage: acc.wastage + t.wastage }),
    { grams: 0, purity: 0, wastage: 0 },
  )
}
const outTotals = computed(() => sumTotals(stockOutPanelRef.value?.totals ?? zeroTotals))
const inTotals = computed(() => sumTotals(stockInPanelRef.value?.totals ?? zeroTotals))
const grandTotals = computed(() => sumTotals(outTotals.value, inTotals.value))
function formatTotal(value: number) {
  return (Number.isFinite(value) ? value : 0).toLocaleString(undefined, { minimumFractionDigits: 3, maximumFractionDigits: 3 })
}

// The legacy OUT / TOTAL / IN columns under the grids.
const totalBlocks = computed(() => [
  { label: 'OUT', totals: outTotals.value },
  { label: 'TOTAL', totals: grandTotals.value },
  { label: 'IN', totals: inTotals.value },
])

// The legacy CB line: "Purity : <company> Bal CB = <the party's purity>".
const companyName = useCompanyName(api)
const partyPurity = computed(() => {
  const user = selectedUser.value
  if (!user) return '0.000'
  return categoryShowsPurity(user.category_name) ? (user.purity ?? '0.000') : '0.000'
})

const HIDE_TITLE =
  'Not built yet: the legacy HIDE button. To hide history rows, tick them in Transaction History.'

/*
| Every item and user dropdown on this page lists only what is mapped to
| the signed-in user (2026-11-16): items from users_items_mappings, users
| from head_employee_mappings (plus themselves, which the pickers drop).
| The backend applies it from the token (?mapped_only=1), for every role.
| UserPickerPanel fetches its own copy with the same option.
*/
const fetchMappedItems = () => itemsApi.list({ mappedOnly: true })
const fetchMappedUsers = () => userDetailsApi.list(undefined, 'stock', { mappedOnly: true })

const hasLoaded = ref(false)

// An empty list here means nothing is mapped yet, not a fault — say so
// rather than leave the operator staring at empty dropdowns.
const missingMappings = computed(() => {
  if (!hasLoaded.value || loadError.value) return []
  const missing: string[] = []
  if (items.value.length === 0) missing.push('items')
  if (!users.value.some((u) => u.id !== auth.user?.user_id)) missing.push('users')
  return missing
})

async function loadData() {
  isLoading.value = true
  loadError.value = ''
  try {
    // Banks are only needed by the Cash In modal (CashTxnEntryModal takes a
    // bank list for the non-cash payment methods). Fetched with the rest
    // rather than on open so the modal never shows an empty bank dropdown
    // while a request is in flight — it is a small, rarely-changing table.
    const [itemsData, usersData, banksData] = await Promise.all([
      fetchMappedItems(),
      fetchMappedUsers(),
      bankDetailsApi.list(),
    ])
    items.value = itemsData
    users.value = usersData
    banks.value = banksData
    hasLoaded.value = true
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load items/users.'
  } finally {
    isLoading.value = false
  }
}

onMounted(loadData)

// Dropdown reload buttons: each re-fetches one master with the same call
// loadData() makes, leaving isLoading/loadError and every selection alone.
async function reloadItems() {
  items.value = await fetchMappedItems()
}
async function reloadUsers() {
  users.value = await fetchMappedUsers()
}
async function reloadBanks() {
  banks.value = await bankDetailsApi.list()
}

type ActiveModal =
  | 'item-change'
  | 'item-conversion'
  | 'gms-out'
  | 'gms-in'
  | 'numeric-wastage-out'
  | 'numeric-wastage-in'
  | 'cash-out'
  | 'cash-in'
  | null

const activeModal = ref<ActiveModal>(null)

// The legacy screen's top-left "Clear" button — a full page reload, not
// handleClearAll's targeted row-clear below. Deliberately a hard reload
// rather than resetting refs one by one: the legacy button's job was
// "give me a clean slate," and a reload is the one way to guarantee that
// covers every picker/panel on this page, including ones a future panel
// might add, without this handler having to know about all of them.
function handleClearPage() {
  window.location.reload()
}

function openModal(modal: ActiveModal) {
  activeModal.value = modal
}
function closeModal() {
  activeModal.value = null
}
function handleAddStockOutRow() {
  stockOutPanelRef.value?.addRow()
}
function handleAddStockInRow() {
  stockInPanelRef.value?.addRow()
}
function handleStockChanged() {
  headStockPanelRef.value?.refresh()
  txnHistoryPanelRef.value?.refresh()
  // The CB line reads the party's balance off the users list.
  reloadUsers().catch(() => undefined)
}

// The Refresh icon on the Transaction History line: the page's lists, Head
// Stocks and the history.
function handleRefresh() {
  loadData()
  headStockPanelRef.value?.refresh()
  txnHistoryPanelRef.value?.refresh()
}
// Item Change / Item Conversion / GMS Out submit standalone (see the
// header comment) — close the modal and refresh the same way a queued
// panel submit does once it actually saves.
function handleModalSaved() {
  activeModal.value = null
  handleStockChanged()
}

// Cash Out writes a cash_txn_details row, not stock, so the stock panels
// have nothing new to show — only the cash figure in the summary moves.
// CASH OUT / CASH IN are Cash Management's PAY / RECEIVE (2026-12-24): the
// same dialog and endpoint, shown only when the picked user's role allows
// them (lib/cashActions.ts), entered by heads and act-as-head users only,
// as on Cash Management (the server refuses the rest).
const CASH_NEEDS_HEAD = 'Only heads and users who can act as head enter cash.'
function cashButtonShown(action: 'PAY' | 'RECEIVE') {
  return auth.can('is_cash_mngmt_need_to_shown') && allowedCashActions(selectedUser.value).has(action)
}

function handleCashOutSaved() {
  activeModal.value = null
  headStockPanelRef.value?.refresh()
}

// Not the same "Clear" as the page-header button above (handleClearPage) —
// this one only empties the pending rows in the entry panels (Stock Out/In/
// GMS/Numeric Wastage), leaving pickers and loaded data alone. Two buttons,
// two different scopes, matching the legacy screen's own split between a
// page-level Clear and this row-level one.
function handleClearAll() {
  entryPanels.value.forEach((p) => p.clear())
}

async function handleSubmitAll() {
  const pending = entryPanels.value.filter((p) => p.hasRows())
  if (pending.length === 0) {
    toastStore.show('No entries to submit — add at least one row first.', 'error')
    return
  }

  isSubmittingAll.value = true
  const results = await Promise.allSettled(pending.map((p) => p.submit()))
  isSubmittingAll.value = false

  const anySucceeded = results.some((r) => r.status === 'fulfilled' && r.value === true)
  if (anySucceeded) handleStockChanged()
}

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <!--
    The legacy Stocks layout (agreed 2026-12-24): every block at the legacy
    screen's position and size at 1366 × 768 (230px menu, 50px top bar), in
    our brand colours and font. Measured off the live legacy page; the
    offsets in the classes are those measurements, relative to the content
    area. Our extras keep working from legacy spots: Refresh, Columns, Show
    hidden and Print are icons on the "Transaction History :" line; queued
    rows' totals and Submit sit where the legacy screen has them.

    Responsive (2026-12-24): the widths are shares of the content area, so
    at 1366 × 768 (content 1136) every block is at its legacy spot and size,
    wider screens stretch in the same proportions, and below xl (1280) the
    columns stack (one column on a phone). The entry grids scroll sideways inside
    their half, as on the legacy page.
  -->
  <div class="pb-6 text-slate-900 max-xl:px-3">
    <div v-if="loadError" class="mx-[5px] mt-[5px] border border-red-200 bg-red-50 px-3 py-1.5 text-sm text-red-700">
      {{ loadError }}
    </div>
    <div
      v-if="missingMappings.length"
      class="mx-[5px] mt-[5px] border border-amber-200 bg-amber-50 px-3 py-1.5 text-sm text-amber-800"
    >
      No {{ missingMappings.join(' or ') }} are mapped to you yet, so those dropdowns are empty. A
      head can map them to you on the Users screen.
    </div>

    <!-- Top: Clear + Head Stocks on the left (400px), View Notes + Transaction History on the right (701px). -->
    <div class="flex flex-col gap-4 xl:grid xl:grid-cols-[minmax(0,400fr)_minmax(0,701fr)] xl:items-start xl:gap-0 xl:pr-[35px]">
      <div class="min-w-0 pt-[5px] xl:pl-[35px]">
        <BaseButton
          variant="outflow"
          size="xs-tall"
          class="w-[51px] justify-center"
          title="Reload the page and reset every picker and panel"
          @click="handleClearPage"
        >
          Clear
        </BaseButton>
        <div class="mt-[10px]">
          <HeadStockSummaryPanel ref="headStockPanelRef" />
        </div>
      </div>
      <div class="min-w-0 pt-[5px]">
        <div class="w-full">
          <ViewNotesPanel :users="users" :reload-users="reloadUsers" />
        </div>
        <div class="mt-[20px]">
          <TransactionHistoryPanel
            ref="txnHistoryPanelRef"
            :items="items"
            :reload-items="reloadItems"
            :employee-id="selectedUserId"
            :users="users"
            :refreshing="isLoading"
            @refresh="handleRefresh"
          />
        </div>
      </div>
    </div>

    <!--
      Party row (legacy top ≈ 300): Users (452px) at 5, then the Retailer
      column (no user picked) and the picked party's photo / comments /
      deliver, each 30px apart. Phone Number Search is the Users column's
      last field, under the photo row.
    -->
    <div class="mt-[5px] flex flex-wrap items-start gap-y-4 xl:pl-[5px]">
      <div ref="userPickerBox" class="mt-[15px] w-full sm:w-[40%] sm:min-w-[300px]">
        <UserPickerPanel v-model="selectedUserId" :error="userSelectionError" @users-changed="loadData" />
      </div>
      <div v-if="!selectedUserId" class="shrink-0 sm:ml-[30px]">
        <RetailerPickerPanel
          v-model="selectedRetailerId"
          :users="users"
          :reload-users="reloadUsers"
          @users-changed="loadData"
        />
      </div>
      <div v-if="activeCustomerId !== null" class="min-w-0 max-w-full sm:ml-[30px]">
        <CustomerContextPanel :active-id="activeCustomerId" :role="selectedUserRole" />
      </div>
    </div>

    <div v-if="isLoading && !hasLoaded" class="mt-[15px] ml-[5px] text-sm text-slate-500">
      Loading items and users…
    </div>

    <!--
      OUT (x 5) and IN (x 583), each 548px wide: the legacy button rows
      (22px, 12px text), then the entry grids, which scroll sideways inside
      their 548px as on the legacy screen. Buttons the app hasn't built yet
      stay in place, disabled, with a "Not built yet" tooltip.
    -->
    <div v-else class="mt-[15px] grid grid-cols-1 items-start gap-y-6 xl:grid-cols-2 xl:gap-x-[30px] xl:px-[5px]">
      <section class="min-w-0" aria-label="Out">
        <div class="flex flex-wrap gap-x-[4px]">
          <BaseButton size="xs" variant="outflow" class="w-[69px] justify-center" @click="handleAddStockOutRow">
            NEW OUT
          </BaseButton>
          <!-- Each shown only with its permission (lib/appPermissions.ts). -->
          <BaseButton
            v-if="auth.can('is_item_change_need_shown')"
            size="xs"
            variant="outflow-soft"
            class="w-[95px] justify-center"
            @click="openModal('item-change')"
          >
            ITEM CHANGE
          </BaseButton>
          <BaseButton
            v-if="auth.can('is_item_conversion_need_shown')"
            size="xs"
            variant="outflow-soft"
            class="w-[125px] justify-center"
            @click="openModal('item-conversion')"
          >
            ITEM CONVERSION
          </BaseButton>
          <BaseButton size="xs" variant="outflow-soft" class="w-[68px] justify-center" @click="openModal('gms-out')">
            GMS OUT
          </BaseButton>
          <BaseButton
            size="xs"
            variant="outflow-soft"
            class="w-[159px] justify-center"
            @click="openModal('numeric-wastage-out')"
          >
            NUMERIC WASTAGE OUT
          </BaseButton>
          <!-- The legacy second row, once anyone is picked. -->
          <template v-if="hasUserSelected">
            <span class="basis-full" aria-hidden="true"></span>
            <BaseButton size="xs" variant="outflow-soft" class="w-[79px] justify-center" disabled title="Not built yet: Reply Out has no backend endpoint.">
              REPLY OUT
            </BaseButton>
            <BaseButton size="xs" variant="outflow-soft" class="w-[41px] justify-center" disabled :title="HIDE_TITLE">
              HIDE
            </BaseButton>
            <BaseButton size="xs" variant="outflow-soft" class="w-[84px] justify-center" disabled title="Not built yet: Remainder from this page. Notes are under View Notes.">
              REMAINDER
            </BaseButton>
            <BaseButton
              v-if="cashButtonShown('PAY')"
              size="xs"
              variant="outflow-soft"
              class="w-[74px] justify-center"
              :disabled="!auth.canActAsHead"
              :title="auth.canActAsHead ? undefined : CASH_NEEDS_HEAD"
              @click="openModal('cash-out')"
            >
              CASH OUT
            </BaseButton>
          </template>
        </div>
        <StockOutPanel
          ref="stockOutPanelRef"
          :items="items"
          :reload-items="reloadItems"
          :head-id="auth.user?.user_id ?? null"
          :given-to="activeCustomerId"
          :retailer-id="selectedRetailerId"
          @saved="handleStockChanged"
          @missing-user="flagMissingUserSelection"
        />
      </section>

      <section class="min-w-0" aria-label="In">
        <div class="flex flex-wrap gap-x-[4px]">
          <BaseButton size="xs" variant="inflow" class="w-[55px] justify-center" @click="handleAddStockInRow">
            NEW IN
          </BaseButton>
          <BaseButton size="xs" variant="inflow-soft" class="w-[55px] justify-center" @click="openModal('gms-in')">
            GMS IN
          </BaseButton>
          <BaseButton size="xs" variant="inflow-soft" class="w-[145px] justify-center" @click="openModal('numeric-wastage-in')">
            NUMERIC WASTAGE IN
          </BaseButton>
          <template v-if="hasUserSelected">
            <BaseButton size="xs" variant="inflow-soft" class="w-[66px] justify-center" disabled title="Not built yet: Reply In has no backend endpoint.">
              REPLY IN
            </BaseButton>
            <BaseButton size="xs" variant="inflow-soft" class="w-[41px] justify-center" disabled :title="HIDE_TITLE">
              HIDE
            </BaseButton>
            <BaseButton
              v-if="cashButtonShown('RECEIVE')"
              size="xs"
              variant="inflow-soft"
              class="w-[61px] justify-center"
              :disabled="!auth.canActAsHead"
              :title="auth.canActAsHead ? undefined : CASH_NEEDS_HEAD"
              @click="openModal('cash-in')"
            >
              CASH IN
            </BaseButton>
          </template>
        </div>
        <StockInPanel
          ref="stockInPanelRef"
          :items="items"
          :reload-items="reloadItems"
          :head-id="auth.user?.user_id ?? null"
          :given-by="selectedUserId"
          @saved="handleStockChanged"
          @missing-user="flagMissingUserSelection"
        />
      </section>
    </div>

    <!-- OUT / TOTAL / IN: three equal centred columns, as the legacy screen. -->
    <div class="mt-[45px] grid w-full grid-cols-1 gap-y-3 text-center text-[14px] leading-[20px] sm:grid-cols-3 sm:gap-y-0">
      <div v-for="block in totalBlocks" :key="block.label">
        <p class="font-bold">{{ block.label }}</p>
        <p><span class="font-bold">Grams :</span> <span class="font-figure tabular-nums">{{ formatTotal(block.totals.grams) }}</span></p>
        <p><span class="font-bold">Purity :</span> <span class="font-figure tabular-nums text-gold-700">{{ formatTotal(block.totals.purity) }}</span></p>
        <p><span class="font-bold">Wastage :</span> <span class="font-figure tabular-nums">{{ formatTotal(block.totals.wastage) }}</span></p>
      </div>
    </div>

    <div class="mt-[10px] flex w-full justify-center">
      <BaseButton variant="ink" size="legacy" class="w-[70px] justify-center" :disabled="isSubmittingAll" @click="handleSubmitAll">
        {{ isSubmittingAll ? '…' : 'Submit' }}
      </BaseButton>
      <BaseButton variant="outflow" size="legacy" class="w-[59px] justify-center" :disabled="isSubmittingAll" @click="handleClearAll">
        Clear
      </BaseButton>
    </div>

    <!-- The picked party's purity balance (legacy: "Purity : NIHAA JEWELS Bal CB = -0.006"). -->
    <p v-if="selectedUser" class="mt-[16px] w-full text-center text-[20px] leading-[28px] text-red-600 sm:text-[24px] sm:leading-[32px]">
      Purity : {{ companyName }} Bal CB = {{ partyPurity }}
    </p>

    <!-- Always the logged-in user's own stock: no picked user needed. -->
    <ItemChangeModal
      v-if="activeModal === 'item-change'"
      :items="items"
      :reload-items="reloadItems"
      @close="closeModal"
      @saved="handleModalSaved"
    />
    <!-- Always the logged-in user's own stock: no picked user needed. -->
    <ItemConversionModal
      v-if="activeModal === 'item-conversion'"
      :items="items"
      :reload-items="reloadItems"
      @close="closeModal"
      @saved="handleModalSaved"
    />
    <!--
      The legacy GMS and Numeric Wastage dialogs (2026-12-24): saved at once.
      GMS has its own Users dropdown, which also picks the page's user;
      Numeric Wastage has none and uses the page's user.
    -->
    <GmsEntryModal
      v-if="(activeModal === 'gms-out' || activeModal === 'gms-in') && auth.user"
      v-model:user-id="selectedUserId"
      :direction="activeModal === 'gms-in' ? 'in' : 'out'"
      :items="items"
      :users="users"
      :reload-items="reloadItems"
      :head-id="auth.user.user_id"
      @close="closeModal"
      @saved="handleModalSaved"
    />
    <NumericWastageModal
      v-if="(activeModal === 'numeric-wastage-out' || activeModal === 'numeric-wastage-in') && auth.user"
      :direction="activeModal === 'numeric-wastage-in' ? 'in' : 'out'"
      :items="items"
      :reload-items="reloadItems"
      :head-id="auth.user.user_id"
      v-model:user-id="selectedUserId"
      :users="users"
      @close="closeModal"
      @saved="handleModalSaved"
    />
    <!--
      CASH OUT and CASH IN are Cash Management's own PAY ("Add Expense") and
      RECEIVE dialogs (2026-12-24; Cash In since earlier), the head being the
      signed-in user and the user the one picked here. Only rendered with a
      user actually picked: the buttons are behind hasUserSelected, and the
      modal needs a concrete counterparty.
    -->
    <CashTxnEntryModal
      v-if="(activeModal === 'cash-out' || activeModal === 'cash-in') && selectedUser && auth.user"
      :head-id="auth.user.user_id"
      :head-name="auth.user.name"
      :user-id="selectedUser.id"
      :user-name="selectedUser.full_name || selectedUser.name"
      :direction="activeModal === 'cash-out' ? 'out' : 'in'"
      :banks="banks"
      :reload-banks="reloadBanks"
      @close="closeModal"
      @saved="handleCashOutSaved"
    />
  </div>
</template>
