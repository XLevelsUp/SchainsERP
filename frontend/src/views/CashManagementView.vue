<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { IndianRupee, Printer } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import CashTxnEntryModal from '@/components/cash-txn/CashTxnEntryModal.vue'
import CashToGoldModal from '@/components/cash-txn/CashToGoldModal.vue'
import GoldToCashModal from '@/components/cash-txn/GoldToCashModal.vue'
import SaleGoldModal from '@/components/cash-txn/SaleGoldModal.vue'
import PurchaseGoldModal from '@/components/cash-txn/PurchaseGoldModal.vue'
import CashAutoEntryModal from '@/components/cash-txn/CashAutoEntryModal.vue'
import CashTxnHistoryTable from '@/components/cash-txn/CashTxnHistoryTable.vue'
import StockCashHistoryTable from '@/components/cash-txn/StockCashHistoryTable.vue'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { rolesApi } from '@/lib/rolesApi'
import { bankDetailsApi } from '@/lib/bankDetailsApi'
import { itemsApi } from '@/lib/itemsApi'
import { cashUserLabel, hidePairState, type TickedEntry } from '@/lib/cashManagement'
import { amountInWords } from '@/lib/amountInWords'
import { keepIfOffered, onlyHeads, signedInHead, withoutUser } from '@/lib/headUsers'
import { useAuthStore } from '@/stores/auth'
import { api, ApiError } from '@/lib/api'
import { cashTxnDetailsApi } from '@/lib/cashTxnDetailsApi'
import { salaryBoxText } from '@/lib/salary'
import { allowedCashActions, PAY_ACTIONS, RECEIVE_ACTIONS } from '@/lib/cashActions'
import { CASH_HISTORY_COLUMNS, CASH_HISTORY_TABLE_KEY, fetchAllCashHistory } from '@/lib/cashHistoryPrint'
import { useTableColumns } from '@/lib/useTableColumns'
import { useCompanyName } from '@/lib/companyName'
import { nowTimestamp } from '@/lib/date'
import { useToastStore } from '@/stores/toast'
import CashHistoryPrint from '@/components/cash-txn/CashHistoryPrint.vue'
import type {
  BankDetail,
  CashActionKey,
  CashSalarySummary,
  CashTxnHistoryRow,
  Item,
  Role,
  UserDetailListItem,
} from '@/types'

/*
|--------------------------------------------------------------------------
| Cash Management — Head/Role/User picker driving quick-action buttons
|--------------------------------------------------------------------------
| Rebuilds the legacy "Cash Management" screen's workflow: pick a Head,
| optionally narrow the User picker by Role, pick a User, then quick-action
| buttons appear and open an in-context modal.
|
| History tables use PR #17's GET .../in-history and .../out-history.
| Since PR #46 (2026-09-22, backend commit 60b3816 — PENDING_WORK.md #36,
| fixed) the backend accepts `head_id` alone, matching the legacy screen:
| Out = the head is the sender, In = the head is the recipient, with the
| picked User (if any) narrowing to that one counterparty on top. Before
| PR #46 both `head_id` and `cash_user_id` were required together, so the
| whole history section — and the Stock History panel below it — used to
| stay gated behind picking both Head and User; `canShowHistory` now only
| needs a Head. Coverage: out-history = EXPENSE, PURCHASE_GOLD,
| GOLD_TO_CASH, OUT_CASH_CONVERTER, AUTO_ENTRY (the head's petty expense,
| since 2026-12-22); in-history = INCOME, CASH_TO_GOLD, SALE_GOLD,
| IN_CASH_CONVERTER, SALARY (the two converter types were added in backend
| commit 0a94a6cc).
| INTERNAL is the one gap left, and it's backend-side: no current endpoint
| accepts it as a transaction type, and no service ever writes an
| INTERNAL_TRANSFER row for the history filter to find. The quick-action
| button for it is hidden entirely (user request) rather than shown
| disabled.
|
| AUTO_ENTRY is wired up (PR #16 added the endpoint) — see
| CashAutoEntryModal.vue for the balance-direction caveat (only the head's
| side moves).
|
| Head picker (2026-12-11): HEAD users only, by role NAME (onlyHeads), so
| role_id numbering doesn't matter. Once a head is chosen the User picker
| offers only its assigned users: the users whose Head lists include it
| (?head_id=, module=cash; no separate Cash heads since 2026-12-17), without
| the head itself; a picked user who isn't
| one of them is cleared. The "Roles" dropdown still narrows that list.
|
| A signed-in head opens on itself (2026-12-17): its own Head is picked and
| its users listed, as if chosen; it can pick another head. Anyone else
| starts with no head, as before.
|--------------------------------------------------------------------------
*/

const auth = useAuthStore()

const loadError = ref('')
const isLoading = ref(false)

const allUsers = ref<UserDetailListItem[]>([])
const roles = ref<Role[]>([])
const filteredUsers = ref<UserDetailListItem[]>([])
const banks = ref<BankDetail[]>([])
const items = ref<Item[]>([])

const headId = ref<number | null>(null)
const roleFilter = ref<string>('')
const userId = ref<number | null>(null)

// Date range filter for the history tables below — applies only once a
// Head + User pair is selected. Both cash-txn-details history endpoints
// (in-history/out-history) already accept from_date/to_date server-side;
// stock-details/cash-transaction-history does not, so StockCashHistoryTable
// stays unfiltered by date (backend gap, not a frontend omission).
const historyFromDate = ref('')
const historyToDate = ref('')

async function loadBaseData() {
  isLoading.value = true
  loadError.value = ''
  try {
    const [usersData, rolesData, banksData, itemsData] = await Promise.all([
      userDetailsApi.list(undefined, 'cash'),
      rolesApi.list(),
      bankDetailsApi.list(),
      itemsApi.list(),
    ])
    allUsers.value = usersData
    roles.value = rolesData
    filteredUsers.value = usersData
    banks.value = banksData
    items.value = itemsData
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load Cash Management data.'
  } finally {
    isLoading.value = false
  }
  const mine = signedInHead(onlyHeads(allUsers.value), auth.user?.user_id, auth.isHead)
  if (headId.value === null && mine !== null) await onHeadChange(mine)
}

onMounted(loadBaseData)

// Dropdown reload buttons: each re-fetches one master with the same call
// loadBaseData() / onRoleFilterChange() make, leaving isLoading, loadError
// and every selection alone.
async function reloadHeads() {
  allUsers.value = await userDetailsApi.list(undefined, 'cash')
}
async function reloadRoles() {
  roles.value = await rolesApi.list()
}
// The User picker's list: the chosen head's assigned users (Head lists),
// narrowed by the Roles dropdown; before a head is chosen, the usual list.
async function fetchUserChoices(role: string): Promise<UserDetailListItem[]> {
  const rows = await userDetailsApi.list(role || undefined, 'cash', { headId: headId.value })
  return withoutUser(rows, headId.value)
}
async function reloadFilteredUsers() {
  filteredUsers.value = await fetchUserChoices(roleFilter.value)
  userId.value = keepIfOffered(userId.value, filteredUsers.value)
}
async function reloadBanks() {
  banks.value = await bankDetailsApi.list()
}
async function reloadItems() {
  items.value = await itemsApi.list()
}

async function onRoleFilterChange(role: string) {
  roleFilter.value = role
  userId.value = null
  try {
    filteredUsers.value = await fetchUserChoices(role)
  } catch {
    // Keep the previous list rather than blanking the picker on a transient failure.
  }
}

const headOptions = computed(() =>
  onlyHeads(allUsers.value).map((h) => ({ value: h.id, label: cashUserLabel(h) })),
)
const roleOptions = computed(() => [
  { value: '', label: 'All roles' },
  ...roles.value.map((r) => ({ value: r.role, label: r.role })),
])
const userOptions = computed(() =>
  filteredUsers.value.map((u) => ({ value: u.id, label: cashUserLabel(u) })),
)

const headUser = computed(() => allUsers.value.find((h) => h.id === headId.value) ?? null)
const selectedUser = computed(() => filteredUsers.value.find((u) => u.id === userId.value) ?? null)

/*
|--------------------------------------------------------------------------
| Balance badges — fetched on selection (list rows don't carry balances)
|--------------------------------------------------------------------------
*/

const headBalance = reactive({ loading: false, cash: 0, rtgs: 0 })
const userBalance = reactive({ loading: false, cash: 0, rtgs: 0 })

// Only heads see other users' balances; for anyone else the API leaves the
// fields out, so they arrive as undefined.
function balanceText(value: number | null | undefined): string {
  return value === null || value === undefined || !Number.isFinite(value)
    ? '—'
    : value.toLocaleString()
}

async function refreshHeadBalance() {
  if (headId.value === null) return
  headBalance.loading = true
  try {
    const { user } = await userDetailsApi.get(headId.value)
    headBalance.cash = user.rak_cash_balance
    headBalance.rtgs = user.rak_rtgs_balance
  } catch {
    // Balance badge is a convenience, not required for the flow to work.
  } finally {
    headBalance.loading = false
  }
}

async function refreshUserBalance() {
  if (userId.value === null) return
  userBalance.loading = true
  try {
    const { user } = await userDetailsApi.get(userId.value)
    userBalance.cash = user.rak_cash_balance
    userBalance.rtgs = user.rak_rtgs_balance
  } catch {
    // Balance badge is a convenience, not required for the flow to work.
  } finally {
    userBalance.loading = false
  }
}

watch(headId, refreshHeadBalance)
watch(userId, refreshUserBalance)

/*
|--------------------------------------------------------------------------
| Salary green box (2026-12-17, the legacy screen)
|--------------------------------------------------------------------------
| When the picked user is a salary person: their latest salary period saved
| on Salary Details (console) and its total, and their cash balance,
| "Bal(-)" while the company still owes them. Saving a period puts it in
| the head's In history (type SALARY) and takes the total off the person's
| cash; a Pay to them brings it back. Nothing shows before a period is saved.
*/

const salarySummary = ref<CashSalarySummary | null>(null)
const salaryBox = computed(() => salaryBoxText(salarySummary.value))
let salaryRequest = 0

async function refreshSalarySummary() {
  const request = ++salaryRequest
  const user = selectedUser.value
  if (!user?.is_salary_person) {
    salarySummary.value = null
    return
  }
  try {
    const summary = await cashTxnDetailsApi.getSalarySummary(user.id)
    // A later pick wins over a slow answer for an earlier one.
    if (request === salaryRequest) salarySummary.value = summary
  } catch {
    // The box is a convenience; the page works without it.
    if (request === salaryRequest) salarySummary.value = null
  }
}

watch(selectedUser, refreshSalarySummary)

async function onHeadChange(id: number | null) {
  headId.value = id
  try {
    await reloadFilteredUsers()
  } catch {
    // Keep the previous list rather than blanking the picker on a transient failure.
  }
}

/*
|--------------------------------------------------------------------------
| Quick-action modals
|--------------------------------------------------------------------------
*/

type ActiveModal =
  | 'out'
  | 'in'
  | 'cash-to-gold'
  | 'gold-to-cash'
  | 'sale-gold'
  | 'purchase-gold'
  | 'auto-entry'
  | null

const activeModal = ref<ActiveModal>(null)
const canQuickCreate = computed(
  () => headId.value !== null && userId.value !== null && headId.value !== userId.value,
)

// Only the buttons the picked user's role allows (2026-12-19): set per role
// on the console's Roles page; SALARY starts on PAY and RECEIVE only. The
// server refuses the rest anyway (lib/cashActions.ts).
const allowedActions = computed(() => allowedCashActions(selectedUser.value))
const allows = (action: CashActionKey) => allowedActions.value.has(action)
const payGroupShown = computed(() => PAY_ACTIONS.some(allows))
const receiveGroupShown = computed(() => RECEIVE_ACTIONS.some(allows))

// History reveals on Head alone, same as the legacy screen — the backend
// accepts a head-only query as of PR #46 (2026-09-22, backend commit
// 60b3816: PENDING_WORK.md #36, fixed). Picking a User still narrows it to
// that one counterparty; it is no longer required to see anything at all.
const canShowHistory = computed(() => headId.value !== null)

function openModal(modal: ActiveModal) {
  activeModal.value = modal
}
function closeModal() {
  activeModal.value = null
}

// Bumped so CashTxnHistoryTable re-fetches page 1 and picks up whatever
// was just recorded, without needing a full page reload.
const historyRefreshKey = ref(0)

async function handleSaved() {
  activeModal.value = null
  historyRefreshKey.value += 1
  await Promise.all([refreshHeadBalance(), refreshUserBalance(), refreshSalarySummary()])
}

// ---- Print (2026-12-19) ----------------------------------------------------
// Every Paid line (Out history), then every Received line (In history) on a
// new page, for the Head, User and dates picked: all pages, not only the 10
// shown. The browser's print dialog makes the PDF (lib/cashHistoryPrint.ts).
const toast = useToastStore()
const companyName = useCompanyName(api)
const historyColumns = useTableColumns(CASH_HISTORY_TABLE_KEY, CASH_HISTORY_COLUMNS)
const PRINT_BODY_CLASS = 'printing-cash-history'

interface CashPrintData {
  paid: CashTxnHistoryRow[]
  received: CashTxnHistoryRow[]
  printedAt: string
  headName: string
  userName: string | null
  fromDate: string
  toDate: string
}
const printData = ref<CashPrintData | null>(null)
const isPrinting = ref(false)

async function printHistory() {
  if (headId.value === null || isPrinting.value) return
  isPrinting.value = true
  try {
    const query = {
      head_id: headId.value,
      cash_user_id: userId.value ?? undefined,
      from_date: historyFromDate.value || undefined,
      to_date: historyToDate.value || undefined,
    }
    const [paid, received] = await Promise.all([
      fetchAllCashHistory('out', query),
      fetchAllCashHistory('in', query),
    ])
    printData.value = {
      paid,
      received,
      printedAt: nowTimestamp(),
      headName: headUser.value?.name ?? '',
      userName: selectedUser.value?.name ?? null,
      fromDate: historyFromDate.value,
      toDate: historyToDate.value,
    }
    document.body.classList.add(PRINT_BODY_CLASS)
    await nextTick()
    // afterprint, not right after the call: Safari returns from print() at once.
    window.addEventListener('afterprint', () => document.body.classList.remove(PRINT_BODY_CLASS), { once: true })
    window.print()
  } catch (err) {
    toast.show(err instanceof ApiError ? err.message : 'Failed to load the cash history for printing.', 'error')
  } finally {
    isPrinting.value = false
  }
}

// ---- ₹ buttons (legacy, 2026-12-26) ----------------------------------------
// The party's cash balance in words, as the legacy pop-up.
const words = ref<{ name: string; text: string } | null>(null)
function showWords(name: string, cash: number) {
  words.value = { name, text: amountInWords(cash) ?? '—' }
}

// ---- Hide a pair (legacy "Hidden" tick boxes, 2026-12-26) -------------------
// One In and one Out entry of the same amount: Hide takes both off the lists.
const tickedIn = ref<TickedEntry[]>([])
const tickedOut = ref<TickedEntry[]>([])
const hidePair = computed(() => hidePairState({ in: tickedIn.value, out: tickedOut.value }))
const isHiding = ref(false)
async function hideTickedPair() {
  const pair = hidePair.value
  if (!pair.ready || isHiding.value) return
  isHiding.value = true
  try {
    await cashTxnDetailsApi.hidePair(pair.inId, pair.outId)
    toast.show('Entries hidden.', 'success')
    tickedIn.value = []
    tickedOut.value = []
    historyRefreshKey.value += 1
  } catch (err) {
    toast.show(err instanceof ApiError ? err.message : 'Failed to hide the entries.', 'error')
  } finally {
    isHiding.value = false
  }
}
// A new head or user starts with nothing ticked.
watch([headId, userId], () => {
  tickedIn.value = []
  tickedOut.value = []
})

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader title="Cash Management" />

    <!--
      The legacy filter block (2026-12-26): Head, Roles and Users on one row,
      each party with a ₹ button (its cash in words); the salary box under
      Users; From Date and Date below, with Print (and Hide) beside them.
    -->
    <BaseCard :padded="false" class="mb-3">
      <div class="grid gap-x-[30px] gap-y-3 p-4 lg:grid-cols-3">
        <div class="space-y-1">
          <div class="flex items-end gap-1">
            <div class="min-w-0 flex-1">
              <BaseSelect
                id="head"
                :model-value="headId"
                label="Head"
                size="sm"
                placeholder="Select Head ..."
                plain-arrows
                :options="headOptions"
                :reload="reloadHeads"
                @update:model-value="(v) => onHeadChange(v as number | null)"
              />
            </div>
            <BaseButton
              v-if="headUser"
              size="sm"
              variant="secondary"
              class="shrink-0 px-2"
              title="Head's cash in words"
              aria-label="Head's cash in words"
              data-testid="cm-head-words"
              :disabled="headBalance.loading"
              @click="showWords(headUser.name, headBalance.cash)"
            >
              <IndianRupee class="h-4 w-4" />
            </BaseButton>
          </div>
          <p v-if="headUser && headBalance.loading" class="text-xs text-slate-500">Loading balance…</p>
          <dl v-else-if="headUser" class="flex flex-wrap gap-x-5 gap-y-1">
            <div class="flex items-baseline gap-1.5">
              <dt class="text-xs text-slate-500">Cash</dt>
              <dd class="font-figure text-sm font-medium tabular-nums text-ink-900">{{ balanceText(headBalance.cash) }}</dd>
            </div>
            <div class="flex items-baseline gap-1.5">
              <dt class="text-xs text-slate-500">RTGS</dt>
              <dd class="font-figure text-sm font-medium tabular-nums text-ink-900">{{ balanceText(headBalance.rtgs) }}</dd>
            </div>
          </dl>
        </div>

        <div>
          <BaseSelect
            id="role"
            :model-value="roleFilter"
            label="Roles :"
            size="sm"
            :options="roleOptions"
            :reload="reloadRoles"
            @update:model-value="(v) => onRoleFilterChange(v as string)"
          />
        </div>

        <div class="space-y-1">
          <div class="flex items-end gap-1">
            <div class="min-w-0 flex-1">
              <BaseSelect
                id="user"
                :model-value="userId"
                label="Users :"
                size="sm"
                placeholder="Choose User..."
                plain-arrows
                :options="userOptions"
                :reload="reloadFilteredUsers"
                @update:model-value="(v) => (userId = v as number | null)"
              />
            </div>
            <BaseButton
              v-if="selectedUser"
              size="sm"
              variant="secondary"
              class="shrink-0 px-2"
              title="User's cash in words"
              aria-label="User's cash in words"
              data-testid="cm-user-words"
              :disabled="userBalance.loading"
              @click="showWords(selectedUser.name, userBalance.cash)"
            >
              <IndianRupee class="h-4 w-4" />
            </BaseButton>
          </div>
          <p v-if="selectedUser && userBalance.loading" class="text-xs text-slate-500">Loading balance…</p>
          <dl v-else-if="selectedUser" class="flex flex-wrap gap-x-5 gap-y-1">
            <div class="flex items-baseline gap-1.5">
              <dt class="text-xs text-slate-500">Cash</dt>
              <dd class="font-figure text-sm font-medium tabular-nums text-ink-900">{{ balanceText(userBalance.cash) }}</dd>
            </div>
            <div class="flex items-baseline gap-1.5">
              <dt class="text-xs text-slate-500">RTGS</dt>
              <dd class="font-figure text-sm font-medium tabular-nums text-ink-900">{{ balanceText(userBalance.rtgs) }}</dd>
            </div>
          </dl>
          <!-- A salary person's latest saved salary and what's still owed (2026-12-17). -->
          <div v-if="selectedUser && salaryBox" class="flex justify-center pt-1">
            <div
              class="inline-block rounded-md bg-emerald-700 px-3 py-2 text-center text-sm leading-snug text-white"
              data-testid="cm-salary-box"
              role="status"
            >
              <p class="font-figure tabular-nums">{{ salaryBox.period }}</p>
              <p class="font-figure font-semibold tabular-nums">{{ salaryBox.total }}</p>
              <p v-if="salaryBox.balance" class="font-figure tabular-nums">({{ salaryBox.balance }})</p>
            </div>
          </div>
        </div>

        <BaseInput id="history-from-date" v-model="historyFromDate" label="From Date" type="date" size="sm" clearable />
        <BaseInput id="history-to-date" v-model="historyToDate" label="Date" type="date" size="sm" clearable />
        <div class="flex flex-wrap items-end gap-2">
          <BaseButton
            v-if="canShowHistory"
            size="sm"
            variant="outflow"
            :icon="Printer"
            :loading="isPrinting"
            title="Print every Out line, then every In line on a new page, for the Head, User and dates (Save as PDF in the print dialog)"
            @click="printHistory"
          >
            Print
          </BaseButton>
          <BaseButton
            v-if="hidePair.ready"
            size="sm"
            variant="secondary"
            :loading="isHiding"
            :disabled="isHiding"
            data-testid="cm-hide-pair"
            title="Hide the ticked In and Out entries from both lists"
            @click="hideTickedPair"
          >
            Hide
          </BaseButton>
          <p
            v-else-if="hidePair.message"
            class="text-xs font-medium text-red-600"
            role="status"
            data-testid="cm-hide-message"
          >
            {{ hidePair.message }}
          </p>
        </div>
      </div>
    </BaseCard>

    <div
      v-if="loadError"
      class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      {{ loadError }}
    </div>

    <div
      v-if="isLoading"
      class="rounded-lg border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
    >
      Loading…
    </div>

    <template v-else>
      <p
        v-if="canQuickCreate && !payGroupShown && !receiveGroupShown"
        data-testid="cash-no-actions"
        class="mb-3 rounded-lg border border-dashed border-slate-300 px-3 py-2 text-sm text-slate-600"
      >
        {{ selectedUser?.type ?? 'This user\'s role' }} users have no Cash Management buttons. They're set in the
        admin console (Roles).
      </p>
      <p
        v-else-if="!canQuickCreate && headId !== null && userId !== null"
        class="mb-3 rounded-lg border border-dashed border-slate-300 px-3 py-2 text-sm text-slate-600"
      >
        Pick a different User than the Head to record a transaction between them.
      </p>
      <p
        v-else-if="headId === null"
        class="rounded-lg border border-dashed border-slate-300 px-3 py-2 text-sm text-slate-600"
      >
        Select a Head above to get started.
      </p>

      <!--
        "Out :" and "In :" side by side (legacy): each group's buttons above
        its table, in the legacy order and labels; the stock Transaction
        History under the In table.
      -->
      <div v-if="canShowHistory" class="grid gap-x-[30px] gap-y-6 xl:grid-cols-2">
        <section aria-labelledby="cash-out-heading" class="min-w-0">
          <h2 id="cash-out-heading" class="mb-2 text-lg text-slate-900">Out :</h2>
          <div v-if="canQuickCreate && payGroupShown" data-testid="cash-pay-group" class="mb-2 flex flex-wrap gap-1">
            <BaseButton v-if="allows('PAY')" size="sm" variant="outflow" @click="openModal('out')">OUT</BaseButton>
            <BaseButton v-if="allows('PURCHASE_GOLD')" size="sm" variant="outflow-soft" @click="openModal('purchase-gold')">
              PurchaseGold
            </BaseButton>
            <BaseButton v-if="allows('GOLD_TO_CASH')" size="sm" variant="outflow-soft" title="( Head given cash for return GOLD )" @click="openModal('gold-to-cash')">
              GoldToCash
            </BaseButton>
          </div>
          <CashTxnHistoryTable
            v-model:selected="tickedOut"
            direction="out"
            :head-id="headId!"
            :user-id="userId"
            :from-date="historyFromDate"
            :to-date="historyToDate"
            :refresh-key="historyRefreshKey"
          />
        </section>

        <section aria-labelledby="cash-in-heading" class="min-w-0">
          <h2 id="cash-in-heading" class="mb-2 text-lg text-slate-900">In :</h2>
          <div v-if="canQuickCreate && receiveGroupShown" data-testid="cash-receive-group" class="mb-2 flex flex-wrap gap-1">
            <BaseButton v-if="allows('RECEIVE')" size="sm" variant="inflow" @click="openModal('in')">IN</BaseButton>
            <BaseButton v-if="allows('AUTO_ENTRY')" size="sm" variant="inflow-soft" @click="openModal('auto-entry')">
              AUTO_ENTRY
            </BaseButton>
            <BaseButton v-if="allows('CASH_TO_GOLD')" size="sm" variant="inflow-soft" title="( Customer given cash for giving GOLD )" @click="openModal('cash-to-gold')">
              CashToGold
            </BaseButton>
            <BaseButton v-if="allows('SALE_GOLD')" size="sm" variant="inflow-soft" @click="openModal('sale-gold')">
              SaleGold
            </BaseButton>
          </div>
          <CashTxnHistoryTable
            v-model:selected="tickedIn"
            direction="in"
            :head-id="headId!"
            :user-id="userId"
            :from-date="historyFromDate"
            :to-date="historyToDate"
            :refresh-key="historyRefreshKey"
          />

          <section class="mt-6" aria-labelledby="stock-history-heading">
            <h3 id="stock-history-heading" class="text-sm text-slate-900">Transaction History :</h3>
            <p class="mt-0.5 mb-2 text-xs text-slate-500">
              The gold side of Purchase Gold, Sale Gold, Cash To Gold and Gold To Cash. Not filtered by the dates above.
            </p>
            <StockCashHistoryTable :head-id="headId!" :user-id="userId" :refresh-key="historyRefreshKey" />
          </section>
        </section>
      </div>
    </template>

    <BaseModal v-if="words" :title="words.name" max-width="max-w-md" @close="words = null">
      <p class="text-center text-xl font-semibold capitalize text-ink-900" data-testid="cm-words-text">{{ words.text }}</p>
    </BaseModal>

    <CashTxnEntryModal
      v-if="(activeModal === 'out' || activeModal === 'in') && headUser && selectedUser"
      :head-id="headUser.id"
      :head-name="headUser.name"
      :user-id="selectedUser.id"
      :user-name="selectedUser.name"
      :direction="activeModal"
      :banks="banks"
      :reload-banks="reloadBanks"
      @close="closeModal"
      @saved="handleSaved"
    />

    <CashToGoldModal
      v-if="activeModal === 'cash-to-gold' && headUser && selectedUser"
      :head-id="headUser.id"
      :head-name="headUser.name"
      :customer-id="selectedUser.id"
      :customer-name="selectedUser.name"
      :items="items"
      :reload-items="reloadItems"
      :banks="banks"
      :reload-banks="reloadBanks"
      @close="closeModal"
      @saved="handleSaved"
    />

    <GoldToCashModal
      v-if="activeModal === 'gold-to-cash' && headUser && selectedUser"
      :head-id="headUser.id"
      :head-name="headUser.name"
      :customer-id="selectedUser.id"
      :customer-name="selectedUser.name"
      :banks="banks"
      :reload-banks="reloadBanks"
      @close="closeModal"
      @saved="handleSaved"
    />

    <SaleGoldModal
      v-if="activeModal === 'sale-gold' && headUser && selectedUser"
      :head-id="headUser.id"
      :head-name="headUser.name"
      :customer-id="selectedUser.id"
      :customer-name="selectedUser.name"
      :items="items"
      :reload-items="reloadItems"
      :banks="banks"
      :reload-banks="reloadBanks"
      @close="closeModal"
      @saved="handleSaved"
    />

    <PurchaseGoldModal
      v-if="activeModal === 'purchase-gold' && headUser && selectedUser"
      :head-id="headUser.id"
      :head-name="headUser.name"
      :customer-id="selectedUser.id"
      :customer-name="selectedUser.name"
      :items="items"
      :reload-items="reloadItems"
      :banks="banks"
      :reload-banks="reloadBanks"
      @close="closeModal"
      @saved="handleSaved"
    />

    <CashAutoEntryModal
      v-if="activeModal === 'auto-entry' && headUser && selectedUser"
      :head-id="headUser.id"
      :head-name="headUser.name"
      :cash-user-id="selectedUser.id"
      :cash-user-name="selectedUser.name"
      @close="closeModal"
      @saved="handleSaved"
    />

    <!-- Print-only (teleported to <body>): the Print button's Paid, then Received pages. -->
    <CashHistoryPrint
      v-if="printData"
      :company-name="companyName"
      :head-name="printData.headName"
      :user-name="printData.userName"
      :from-date="printData.fromDate"
      :to-date="printData.toDate"
      :printed-at="printData.printedAt"
      :columns="historyColumns.columns"
      :paid="printData.paid"
      :received="printData.received"
    />
  </div>
</template>
