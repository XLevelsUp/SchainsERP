<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Check, Plus } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import AddUserModal from '@/components/stock/AddUserModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { stockUserLabel } from '@/lib/stockUserLabel'
import { exactPhoneMatch, phoneSearchMatches } from '@/lib/phoneUserSearch'
import { useAuthStore } from '@/stores/auth'
import { ApiError } from '@/lib/api'
import type { UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Users picker — GET /user-details?module=stock (API doc #17-20)
|--------------------------------------------------------------------------
| Legacy "Stock Details" screen's left-side Users dropdown: picks a HEAD,
| EMPLOYEE, or CUSTOMER to scope the Transaction History table by (see
| TransactionHistoryPanel's employeeId prop) and drive CustomerContextPanel.
| No `type` filter is sent — unlike the doc's per-type examples, this
| picker needs every role in one list, matching the legacy screen showing
| HEAD/EMPLOYEE/CUSTOMER rows together. It is limited to the users mapped
| to the signed-in user (mapped_only), not every user in the system.
|
| The option label reproduces the legacy format exactly:
|   "{name}({type}, {phone}) ==> P = {purity}, D = {last_txn_date} |
|    Order Tot : 0  P : 0"
| "Order Tot"/"P" are always 0 — there's no backend field for them yet
| (order_details table doesn't exist, same known gap as HeadStockSummary-
| Panel's "Active Orders" row).
|
| The signed-in operator is filtered out of the list: they are the head
| this screen already acts as (StockManagementView passes their user_id
| as headId to every panel/modal), so picking themselves here would scope
| Transaction History / CustomerContextPanel to a self-transaction that
| the panels below cannot produce. The API has no "exclude me" filter, so
| this is a client-side filter over the same GET /user-details?module=stock
| response.
|
| Phone Number Search is a client-side lookup over the already-loaded
| list (no dedicated search-by-phone endpoint exists). Since 2026-12-24
| typing opens a list under it, as wide as the Users dropdown and with its
| labels: the users whose phone holds the typed digits (lib/phoneUserSearch
| .ts). Picking one picks it in Users; a full 10-digit number of one user
| picks it at once (the legacy search). The other way round, the Users
| dropdown's search matches phone numbers (they're in its labels), and a
| user picked there fills in this box.
|--------------------------------------------------------------------------
*/

const selectedUserId = defineModel<number | null>({ default: null })

// Set by StockManagementView when a submit was attempted with no user (and,
// for panels that accept one, no retailer) selected — see that file's
// comment for the full mechanism. Shown on the dropdown itself rather than
// a toast, per the 2026-10 request to let people fill in every other field
// first and only find out about this one at submit time.
const props = defineProps<{ error?: string }>()
// Add User (2026-12-24): tells the page its users list changed.
const emit = defineEmits<{ usersChanged: [] }>()
const showAddUser = ref(false)

const auth = useAuthStore()

const users = ref<UserDetailListItem[]>([])
const isLoading = ref(false)
const loadError = ref('')
const phoneSearch = ref('')

// The legacy label, shared with the GMS dialog (lib/stockUserLabel.ts).
const formatUserLabel = stockUserLabel

const selectableUsers = computed(() =>
  users.value.filter((user) => user.id !== auth.user?.user_id),
)

const userOptions = computed(() =>
  selectableUsers.value.map((user) => ({ value: user.id, label: formatUserLabel(user) })),
)

// Only the users mapped to the signed-in user (see StockManagementView's
// "mapped to the signed-in user" note) — the backend filters from the token.
const fetchMappedUsers = () => userDetailsApi.list(undefined, 'stock', { mappedOnly: true })

async function load() {
  isLoading.value = true
  loadError.value = ''
  try {
    users.value = await fetchMappedUsers()
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load users.'
  } finally {
    isLoading.value = false
  }
}

onMounted(load)

// The dropdown's reload button: same fetch as load(), but without the
// disabled/loading state or panel error, so the open picker stays usable.
async function reloadUsers() {
  users.value = await fetchMappedUsers()
}

watch(selectedUserId, (id) => {
  const user = selectableUsers.value.find((u) => u.id === id)
  phoneSearch.value = user?.phone_number ?? ''
})

// --- Phone Number Search's list -------------------------------------------
const rootRef = ref<HTMLElement | null>(null)
const phoneBoxRef = ref<HTMLElement | null>(null)
const phoneListRef = ref<HTMLElement | null>(null)
const phoneListOpen = ref(false)
const phoneHighlight = ref(0)
const phoneListPosition = ref({ top: 0, left: 0, width: 0 })
const phoneMatches = computed(() => phoneSearchMatches(selectableUsers.value, phoneSearch.value, formatUserLabel))

function placePhoneList() {
  const box = phoneBoxRef.value?.getBoundingClientRect()
  const root = rootRef.value?.getBoundingClientRect()
  if (!box || !root) return
  const height = phoneListRef.value?.getBoundingClientRect().height ?? 0
  const upward = window.innerHeight - box.bottom < height + 4 && box.top > height + 4
  phoneListPosition.value = {
    top: upward ? box.top - height - 4 : box.bottom + 4,
    left: box.left,
    width: Math.max(root.width, box.width),
  }
}
function onPhoneOutside(event: MouseEvent) {
  const target = event.target as Node
  if (phoneListRef.value?.contains(target) || phoneBoxRef.value?.contains(target)) return
  closePhoneList()
}
function openPhoneList() {
  if (phoneListOpen.value) return
  phoneListOpen.value = true
  document.addEventListener('mousedown', onPhoneOutside)
  window.addEventListener('scroll', placePhoneList, true)
  window.addEventListener('resize', placePhoneList)
}
function closePhoneList() {
  if (!phoneListOpen.value) return
  phoneListOpen.value = false
  document.removeEventListener('mousedown', onPhoneOutside)
  window.removeEventListener('scroll', placePhoneList, true)
  window.removeEventListener('resize', placePhoneList)
}
onBeforeUnmount(closePhoneList)

function pickFromPhone(user: UserDetailListItem) {
  selectedUserId.value = user.id
  phoneSearch.value = user.phone_number ?? ''
  closePhoneList()
}

async function onPhoneInput(value: string) {
  phoneSearch.value = value
  phoneHighlight.value = 0
  const exact = exactPhoneMatch(selectableUsers.value, value)
  if (exact) {
    pickFromPhone(exact)
    return
  }
  if (!value.trim()) {
    closePhoneList()
    return
  }
  openPhoneList()
  await nextTick()
  placePhoneList()
}

function onPhoneKeydown(event: KeyboardEvent) {
  const count = phoneMatches.value.length
  if (event.key === 'ArrowDown' && count) {
    event.preventDefault()
    if (!phoneListOpen.value) openPhoneList()
    phoneHighlight.value = (phoneHighlight.value + 1) % count
  } else if (event.key === 'ArrowUp' && count) {
    event.preventDefault()
    phoneHighlight.value = (phoneHighlight.value - 1 + count) % count
  } else if (event.key === 'Enter') {
    event.preventDefault()
    const user = phoneMatches.value[phoneHighlight.value]
    if (phoneListOpen.value && user) pickFromPhone(user)
  } else if (event.key === 'Escape') {
    closePhoneList()
  } else if (event.key === 'Tab') {
    closePhoneList()
  }
}

// A new user from Add User: reload the list, pick them, tell the page.
async function handleUserAdded(userId: number) {
  showAddUser.value = false
  await reloadUsers().catch(() => undefined)
  selectedUserId.value = userId
  emit('usersChanged')
}

defineExpose({ refresh: load })
</script>

<template>
  <!--
    The legacy layout (2026-12-24, 1366 × 768): "+ Add User" (heads and
    act-as-head users: role, name, phone and Head lists; the admin adds the
    rest in the console), the bold "Users" label, a 452px select; Phone
    Number Search sits 91px under it, below the photo row.
  -->
  <div ref="rootRef" class="w-full">
    <BaseButton
      size="xs"
      variant="secondary"
      :icon="Plus"
      class="w-[71px]"
      :disabled="!auth.canActAsHead"
      :title="auth.canActAsHead ? 'Add a user: role, name, phone and heads' : 'Only heads can add users here.'"
      @click="showAddUser = true"
    >
      Add User
    </BaseButton>
    <AddUserModal v-if="showAddUser" @close="showAddUser = false" @saved="handleUserAdded" />
    <label for="stock-user-picker" class="mt-0 block h-[25px] pt-[3px] text-[14px] font-bold text-slate-800">Users</label>
    <div class="legacy-h34">
      <BaseSelect
        id="stock-user-picker"
        v-model="selectedUserId"
        placeholder="Choose User"
        :options="userOptions"
        :reload="reloadUsers"
        :disabled="isLoading"
        :error="props.error"
      />
    </div>
    <p v-if="loadError" class="text-sm text-red-700">{{ loadError }}</p>
    <label for="stock-phone-search" class="mt-[91px] block h-[18px] text-[14px] font-bold text-slate-800">
      Phone Number Search
    </label>
    <div ref="phoneBoxRef" class="legacy-h34 w-[162px]">
      <BaseInput
        id="stock-phone-search"
        :model-value="phoneSearch"
        placeholder="Phone no…"
        autocomplete="off"
        role="combobox"
        aria-controls="stock-phone-search-list"
        :aria-expanded="phoneListOpen"
        @update:model-value="(v) => onPhoneInput(String(v))"
        @keydown="onPhoneKeydown"
      />
    </div>
    <!-- The users the typed digits match, listed as in the Users dropdown. -->
    <Teleport to="body">
      <ul
        v-if="phoneListOpen"
        id="stock-phone-search-list"
        ref="phoneListRef"
        role="listbox"
        aria-label="Users with this phone number"
        class="fixed z-50 max-h-72 overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg"
        :style="{
          top: `${phoneListPosition.top}px`,
          left: `${phoneListPosition.left}px`,
          width: `${phoneListPosition.width}px`,
        }"
      >
        <li v-if="phoneMatches.length === 0" class="px-3 py-2 text-sm text-slate-400">No matches.</li>
        <li
          v-for="(user, index) in phoneMatches"
          :key="user.id"
          role="option"
          :aria-selected="user.id === selectedUserId"
          class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm"
          :class="index === phoneHighlight ? 'bg-brand-50 text-brand-700' : 'text-slate-700 hover:bg-slate-50'"
          @mousedown.prevent="pickFromPhone(user)"
          @mouseenter="phoneHighlight = index"
        >
          <span class="min-w-0 flex-1 truncate">{{ formatUserLabel(user) }}</span>
          <Check v-if="user.id === selectedUserId" class="h-4 w-4 shrink-0" />
        </li>
      </ul>
    </Teleport>
  </div>
</template>
