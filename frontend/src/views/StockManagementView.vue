<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Plus, RefreshCw, RotateCcw } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import DirectionTag from '@/components/ui/DirectionTag.vue'
import { itemsApi } from '@/lib/itemsApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { bankDetailsApi } from '@/lib/bankDetailsApi'
import { ApiError } from '@/lib/api'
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
import NumericWastageOutPanel from '@/components/stock/NumericWastageOutPanel.vue'
import ItemChangeModal from '@/components/stock/ItemChangeModal.vue'
import ItemConversionModal from '@/components/stock/ItemConversionModal.vue'
import GmsOutModal from '@/components/stock/GmsOutModal.vue'
import GmsInModal from '@/components/stock/GmsInModal.vue'
import NumericWastageInModal from '@/components/stock/NumericWastageInModal.vue'
import CashOutModal from '@/components/stock/CashOutModal.vue'
// Reused rather than rebuilt: it already handles both directions and every
// payment method, and Cash In here is the same transaction Cash Management
// records — see the project's component-first rule.
import CashTxnEntryModal from '@/components/cash-txn/CashTxnEntryModal.vue'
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
|    route" to routed — CashOutModal below.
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
| NumericWastageOutPanel rounds out the OUT column the same way, still
| part of entryPanels/handleSubmitAll. Numeric Wastage In is a modal (see
| below) — only Out stays inline/queued; not mentioned = not changed.
|
| Item Change, Item Conversion, GMS Out, GMS In, and Numeric Wastage In
| ARE modals (ItemChangeModal/ItemConversionModal/GmsOutModal/
| GmsInModal/NumericWastageInModal), opened via activeModal same as Add
| User/Add Retailer — NOT part of entryPanels/the inline grid/shared
| Submit. Each is a standalone, deliberate action with its own Submit
| button and its own immediate POST, unlike the quick-entry-queue actions
| above (this was an explicit requirement, not a default — the legacy
| screen's own "Create new Gms Entry"/"Add Numeric Wastages" etc. dialogs
| are modals). Scoped to selectedUserId (+ headId for GMS/Numeric
| Wastage's given_to/given_by) via props, same as their inline-grid
| counterparts were, just presented as a dialog instead of a
| page-embedded table — deliberately NOT an independent user picker per
| modal like the legacy screenshots show, since the page already has one
| source of truth for "who" (UserPickerPanel). The exceptions are Item
| Change and Item Conversion: since 2026-11-13 they are always on the
| logged-in user's own stock, so they ignore the picked user (see their
| modals). GmsInModal's comment
| notes a "Customer Touch" field seen in the legacy dialog that isn't
| part of GmsInRequest's validated payload — left out, not invented.
| NumericWastageInModal similarly drops the legacy screenshot's disabled
| "Waste" preset dropdown — no API backs it, carried forward from the
| panel it replaces.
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
| how BaseSelect's own field errors behave elsewhere (CashOutModal,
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
const numericWastageOutPanelRef = ref<InstanceType<typeof NumericWastageOutPanel> | null>(null)

const entryPanels = computed(() =>
  [
    stockOutPanelRef.value,
    stockInPanelRef.value,
    numericWastageOutPanelRef.value,
  ].filter((p): p is NonNullable<typeof p> => p !== null),
)

const zeroTotals = { grams: 0, purity: 0, wastage: 0 }
function sumTotals(...parts: Array<{ grams: number; purity: number; wastage: number }>) {
  return parts.reduce(
    (acc, t) => ({ grams: acc.grams + t.grams, purity: acc.purity + t.purity, wastage: acc.wastage + t.wastage }),
    { grams: 0, purity: 0, wastage: 0 },
  )
}
const outTotals = computed(() =>
  sumTotals(
    stockOutPanelRef.value?.totals ?? zeroTotals,
    numericWastageOutPanelRef.value?.totals ?? zeroTotals,
  ),
)
const inTotals = computed(() => sumTotals(stockInPanelRef.value?.totals ?? zeroTotals))
const grandTotals = computed(() => sumTotals(outTotals.value, inTotals.value))
function formatTotal(value: number) {
  return Number.isFinite(value) ? value.toLocaleString(undefined, { maximumFractionDigits: 3 }) : '0'
}

/*
| The balance bar's beam: pending OUT purity vs pending IN purity, drawn
| out from a centre tick — the heavier side reaches the end of its half.
| Presentation only: it reads the same outTotals/inTotals the figures
| beside it print, and feeds nothing back.
*/
const beam = computed(() => {
  const out = Math.abs(outTotals.value.purity)
  const inn = Math.abs(inTotals.value.purity)
  const max = Math.max(out, inn)
  if (!Number.isFinite(max) || max === 0) return { out: 0, in: 0 }
  return { out: (out / max) * 50, in: (inn / max) * 50 }
})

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
function handleAddNumericWastageOutRow() {
  numericWastageOutPanelRef.value?.addRow()
}
function handleStockChanged() {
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
  <div>
    <!--
      Compact layout (2026-12-11 trial, Stocks only): legacy-style density, so
      more of the ledger fits on screen with less scrolling. One slim header
      row carries Clear page and Refresh; panels sit gap-3 apart.
    -->
    <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1">
      <h1 class="text-lg font-semibold text-slate-900">Stock</h1>
      <p class="hidden text-xs text-slate-500 xl:block">
        Record stock, GMS, item change/conversion, and numeric wastage movements.
      </p>
      <div class="ml-auto flex items-center gap-2">
        <!--
          Named "Clear page", not "Clear": the balance bar below has its own
          Clear that only empties queued rows, and the two used to share a label.
        -->
        <BaseButton
          variant="secondary"
          size="sm"
          :icon="RotateCcw"
          title="Reload the page and reset every picker and panel"
          @click="handleClearPage"
        >
          Clear page
        </BaseButton>
        <BaseButton variant="secondary" size="sm" :icon="RefreshCw" :loading="isLoading" @click="loadData">
          Refresh
        </BaseButton>
      </div>
    </div>

    <div
      v-if="loadError"
      class="mb-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      {{ loadError }}
    </div>

    <div
      v-if="missingMappings.length"
      class="mb-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"
    >
      No {{ missingMappings.join(' or ') }} are mapped to you yet, so those dropdowns are empty. A
      head can map them to you on the Users screen.
    </div>

    <!--
      Two independent columns. Left: who the entry is for (Users, then
      Retailer or the picked customer's panel) and Head Stocks. Right: View
      Notes and Transaction History, which gets the width for its columns.
      The old row-aligned grid paired each left panel with a right one, so a
      short panel left a gap under it; stacked columns don't.

      grid-cols-[minmax(0,1fr)] below lg: without an explicit track the
      single implicit column grew to the history table's full width, and
      every panel ran off the right edge of a phone screen.
    -->
    <div
      class="mb-3 grid grid-cols-[minmax(0,1fr)] items-start gap-3 lg:grid-cols-[minmax(0,320px)_minmax(0,1fr)]"
    >
      <!-- flex gap, not space-y: Head Stocks ends in a hidden print slip, and space-y would leave a 12px margin under the card. -->
      <div class="flex flex-col gap-3">
        <div ref="userPickerBox">
          <UserPickerPanel v-model="selectedUserId" :error="userSelectionError" />
        </div>
        <RetailerPickerPanel
          v-if="!selectedUserId"
          v-model="selectedRetailerId"
          :users="users"
          :reload-users="reloadUsers"
          @users-changed="loadData"
        />
        <CustomerContextPanel
          v-if="activeCustomerId !== null"
          :active-id="activeCustomerId"
          :role="selectedUserRole"
        />
        <HeadStockSummaryPanel ref="headStockPanelRef" />
      </div>
      <!--
        From lg the right column takes its height from the left one (2026-12-11,
        asked for): the inner box is absolutely positioned, so it adds no height
        to the grid row, and Transaction History fills what View Notes leaves,
        scrolling its rows inside. min-h keeps it usable while the left column
        is still loading. Below lg it stacks normally.
      -->
      <div class="lg:relative lg:min-h-[20rem] lg:self-stretch">
        <div class="flex flex-col gap-3 lg:absolute lg:inset-0">
          <!-- Expanded notes scroll in their own box, so History keeps at least half. -->
          <div class="shrink-0 lg:max-h-[45%] lg:overflow-y-auto">
            <ViewNotesPanel :users="users" :reload-users="reloadUsers" />
          </div>
          <div class="min-h-0 flex-1">
            <TransactionHistoryPanel
              ref="txnHistoryPanelRef"
              :items="items"
              :reload-items="reloadItems"
              :employee-id="selectedUserId"
              :users="users"
              fill
            />
          </div>
        </div>
      </div>
    </div>

    <div
      v-if="isLoading"
      class="rounded-md border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
    >
      Loading items and users…
    </div>

    <!--
      Colour follows direction, not action: every OUT action is oxblood,
      every IN action verdigris (main.css). The filled button is each
      side's main action; a "+" marks the actions that queue a row on this
      page, as opposed to the ones that open their own dialog.
    -->
    <!--
      Compact trial: the direction tag leads its own small-button toolbar.
      OUT and IN sit side by side only when each gets 35rem, the width their
      entry grids need (2026-12-15); narrower, IN goes under OUT instead of
      both grids scrolling sideways. auto-fit follows the space left by the
      sidebar (open or collapsed), not the window width.
    -->
    <div v-else class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,35rem),1fr))] gap-3">
      <section class="space-y-2" aria-labelledby="stock-out-heading">
        <div class="flex flex-wrap items-center gap-1.5">
          <h2 id="stock-out-heading" class="mr-1"><DirectionTag direction="out" /></h2>
          <BaseButton size="sm" variant="outflow" :icon="Plus" @click="handleAddStockOutRow">Stock Out</BaseButton>
          <!-- Each shown only with its permission (lib/appPermissions.ts). -->
          <BaseButton
            v-if="auth.can('is_item_change_need_shown')"
            size="sm"
            variant="outflow-soft"
            @click="openModal('item-change')"
          >
            Item Change
          </BaseButton>
          <BaseButton
            v-if="auth.can('is_item_conversion_need_shown')"
            size="sm"
            variant="outflow-soft"
            @click="openModal('item-conversion')"
          >
            Item Conversion
          </BaseButton>
          <BaseButton size="sm" variant="outflow-soft" @click="openModal('gms-out')">GMS Out</BaseButton>
          <BaseButton size="sm" variant="outflow-soft" :icon="Plus" @click="handleAddNumericWastageOutRow">
            Numeric Wastage Out
          </BaseButton>
          <!--
            Everything from here on appears only once a user is picked, per
            the legacy screens. Reply Out has no endpoint on our backend at
            all, so it renders disabled rather than being left out — the row
            then matches the legacy layout, and the gap is visible instead of
            silently missing. Tracked in BACKEND_TODO.md.
          -->
          <template v-if="hasUserSelected">
            <BaseButton
              size="sm"
              variant="outflow-soft"
              disabled
              title="Reply Out has no backend endpoint yet — flagged to the backend team."
            >
              Reply Out
            </BaseButton>
            <BaseButton
              v-if="auth.can('is_cash_mngmt_need_to_shown')"
              size="sm"
              variant="outflow-soft"
              @click="openModal('cash-out')"
            >
              Cash Out
            </BaseButton>
          </template>
        </div>
        <p
          v-if="!stockOutPanelRef?.hasRows() && !numericWastageOutPanelRef?.hasRows()"
          class="rounded-md border border-dashed border-slate-300 px-3 py-1.5 text-xs text-slate-500"
        >
          Rows from Stock Out and Numeric Wastage Out queue here until you submit.
        </p>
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
        <NumericWastageOutPanel
          ref="numericWastageOutPanelRef"
          :items="items"
          :reload-items="reloadItems"
          :head-id="auth.user?.user_id ?? null"
          :given-to="selectedUserId"
          @saved="handleStockChanged"
          @missing-user="flagMissingUserSelection"
        />
      </section>

      <section class="space-y-2" aria-labelledby="stock-in-heading">
        <div class="flex flex-wrap items-center gap-1.5">
          <h2 id="stock-in-heading" class="mr-1"><DirectionTag direction="in" /></h2>
          <BaseButton size="sm" variant="inflow" :icon="Plus" @click="handleAddStockInRow">Stock In</BaseButton>
          <BaseButton size="sm" variant="inflow-soft" @click="openModal('gms-in')">GMS In</BaseButton>
          <BaseButton size="sm" variant="inflow-soft" @click="openModal('numeric-wastage-in')">Numeric Wastage In</BaseButton>
          <!-- Mirrors the Out row: revealed by a user selection. -->
          <template v-if="hasUserSelected">
            <BaseButton
              size="sm"
              variant="inflow-soft"
              disabled
              title="Reply In has no backend endpoint yet — flagged to the backend team."
            >
              Reply In
            </BaseButton>
            <BaseButton
              v-if="auth.can('is_cash_mngmt_need_to_shown')"
              size="sm"
              variant="inflow-soft"
              @click="openModal('cash-in')"
            >
              Cash In
            </BaseButton>
          </template>
        </div>
        <p
          v-if="!stockInPanelRef?.hasRows()"
          class="rounded-md border border-dashed border-slate-300 px-3 py-1.5 text-xs text-slate-500"
        >
          Rows from Stock In queue here until you submit.
        </p>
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

    <!--
      Balance bar. Same figures, same Clear/Submit handlers as before — what
      changed is placement: from md up it pins to the bottom of the scroll
      area while rows are queued, so the totals stay readable and Submit
      stays reachable however long the grids get.

      One line since the compact trial (2026-12-11; it was three rows):
      Out | Total | In keep the page's left-out/right-in order, each with
      Grams · Purity · Wastage, then Clear rows / Submit. The beam along the
      top edge compares pending purity either side of the centre (see `beam`).
      Below md it wraps.

      The negative margins cancel AppShell's <main> padding (p-3, p-6 from
      sm) so the bar runs edge to edge and sits flush on the bottom.
      -bottom-6 likewise: sticky offsets are measured inside the scroller's
      padding, so bottom-0 would float the bar 24px up with rows showing
      through underneath.
    -->
    <div
      v-if="entryPanels.some((p) => p.hasRows())"
      class="relative z-20 -mx-3 mt-3 -mb-3 border-t border-slate-200 bg-white px-3 pt-2 pb-1.5 shadow-[0_-2px_6px_-2px_rgb(15_23_42/0.08)] sm:-mx-6 sm:-mb-6 sm:px-6 md:sticky md:-bottom-6"
    >
      <div
        class="absolute inset-x-0 top-0 h-[3px] bg-slate-100"
        role="img"
        :aria-label="`Pending purity — out ${formatTotal(outTotals.purity)}, in ${formatTotal(inTotals.purity)}`"
      >
        <span
          class="absolute inset-y-0 right-1/2 bg-outflow-600 motion-safe:transition-[width] motion-safe:duration-300"
          :style="{ width: `${beam.out}%` }"
        />
        <span
          class="absolute inset-y-0 left-1/2 bg-inflow-600 motion-safe:transition-[width] motion-safe:duration-300"
          :style="{ width: `${beam.in}%` }"
        />
        <span class="absolute -top-0.5 -bottom-0.5 left-1/2 w-px -translate-x-1/2 bg-ink-900" />
      </div>

      <!-- Figures wrap on the left; Clear rows / Submit stay on the right, so they never drop onto a line of their own. -->
      <div class="flex items-center gap-3 text-xs text-slate-500">
        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1 2xl:gap-x-6">
          <div class="flex items-baseline gap-x-3">
            <DirectionTag direction="out" />
            <span>Grams <span class="ml-0.5 font-figure text-sm tabular-nums text-slate-900">{{ formatTotal(outTotals.grams) }}</span></span>
            <span>Purity <span class="ml-0.5 font-figure text-sm tabular-nums text-gold-700">{{ formatTotal(outTotals.purity) }}</span></span>
            <span>Wastage <span class="ml-0.5 font-figure text-sm tabular-nums text-slate-600">{{ formatTotal(outTotals.wastage) }}</span></span>
          </div>
          <div class="flex items-baseline gap-x-3 border-slate-200 md:border-x md:px-4 2xl:px-6">
            <span class="font-figure font-semibold tracking-[0.08em] uppercase">Total</span>
            <span>Grams <span class="ml-0.5 font-figure text-sm font-semibold tabular-nums text-ink-900">{{ formatTotal(grandTotals.grams) }}</span></span>
            <span>Purity <span class="ml-0.5 font-figure text-sm font-semibold tabular-nums text-gold-700">{{ formatTotal(grandTotals.purity) }}</span></span>
            <span>Wastage <span class="ml-0.5 font-figure text-sm font-semibold tabular-nums text-slate-700">{{ formatTotal(grandTotals.wastage) }}</span></span>
          </div>
          <div class="flex items-baseline gap-x-3">
            <DirectionTag direction="in" />
            <span>Grams <span class="ml-0.5 font-figure text-sm tabular-nums text-slate-900">{{ formatTotal(inTotals.grams) }}</span></span>
            <span>Purity <span class="ml-0.5 font-figure text-sm tabular-nums text-gold-700">{{ formatTotal(inTotals.purity) }}</span></span>
            <span>Wastage <span class="ml-0.5 font-figure text-sm tabular-nums text-slate-600">{{ formatTotal(inTotals.wastage) }}</span></span>
          </div>
        </div>
        <div class="ml-auto flex shrink-0 gap-2">
          <BaseButton variant="secondary" size="sm" :disabled="isSubmittingAll" @click="handleClearAll">
            Clear rows
          </BaseButton>
          <BaseButton variant="ink" size="sm" :disabled="isSubmittingAll" @click="handleSubmitAll">
            {{ isSubmittingAll ? 'Submitting…' : 'Submit' }}
          </BaseButton>
        </div>
      </div>
    </div>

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
    <GmsOutModal
      v-if="activeModal === 'gms-out'"
      :items="items"
      :reload-items="reloadItems"
      :head-id="auth.user?.user_id ?? null"
      :given-to="selectedUserId"
      @close="closeModal"
      @saved="handleModalSaved"
      @missing-user="flagMissingUserSelection"
    />
    <GmsInModal
      v-if="activeModal === 'gms-in'"
      :items="items"
      :reload-items="reloadItems"
      :head-id="auth.user?.user_id ?? null"
      :given-by="selectedUserId"
      @close="closeModal"
      @saved="handleModalSaved"
      @missing-user="flagMissingUserSelection"
    />
    <NumericWastageInModal
      v-if="activeModal === 'numeric-wastage-in'"
      :items="items"
      :reload-items="reloadItems"
      :head-id="auth.user?.user_id ?? null"
      :given-by="selectedUserId"
      @close="closeModal"
      @saved="handleModalSaved"
      @missing-user="flagMissingUserSelection"
    />
    <CashOutModal
      v-if="activeModal === 'cash-out'"
      :users="users"
      :reload-users="reloadUsers"
      @close="closeModal"
      @saved="handleCashOutSaved"
    />
    <!--
      Cash In reuses Cash Management's entry modal. Only rendered with a user
      actually picked — the button that opens it is itself behind
      hasUserSelected, and this modal needs a concrete counterparty, not a
      nullable one.
    -->
    <CashTxnEntryModal
      v-if="activeModal === 'cash-in' && selectedUser && auth.user"
      :head-id="auth.user.user_id"
      :head-name="auth.user.name"
      :user-id="selectedUser.id"
      :user-name="selectedUser.full_name || selectedUser.name"
      direction="in"
      :banks="banks"
      :reload-banks="reloadBanks"
      @close="closeModal"
      @saved="handleCashOutSaved"
    />
  </div>
</template>
