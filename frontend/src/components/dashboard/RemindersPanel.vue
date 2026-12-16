<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { Bell, Check, Plus, RotateCcw, Trash2 } from 'lucide-vue-next'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { ApiError } from '@/lib/api'
import { LOGIN_PASSWORD_PROMPT, useConfirmedDelete } from '@/lib/confirmDelete'
import { dueReminderCount, reminderDue, sortReminders } from '@/lib/dashboard'
import { formatDateOnly, todayDateInputValue } from '@/lib/date'
import { remindersApi } from '@/lib/remindersApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { userOptionLabel } from '@/lib/userLabel'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { Reminder, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| The Dashboard's Reminders (2026-12-16), saved through the reminders API:
| the same notes as the Stocks page's View Notes, so a note added on either
| shows on both. Only the signed-in user's notes: added by them or assigned
| to them (agreed "Mine everywhere"). A note has a due date only, no repeat
| (agreed). Open notes first, earliest due first; the completed ones are
| behind "Show completed".
|
| Assign to: the user themself (the default) or one of their mapped users,
| the Stocks page's list. Delete asks for the login password, as every app
| delete.
|--------------------------------------------------------------------------
*/

const props = withDefaults(defineProps<{ today?: string }>(), { today: undefined })

const auth = useAuthStore()
const toast = useToastStore()

const todayValue = computed(() => props.today ?? todayDateInputValue())
const myId = computed(() => auth.user?.user_id ?? null)

const reminders = ref<Reminder[]>([])
const users = ref<UserDetailListItem[]>([])
const isLoading = ref(false)
const hasLoaded = ref(false)
const loadError = ref('')
const showCompleted = ref(false)
const busyId = ref<number | null>(null)

const openNotes = computed(() => reminders.value.filter((r) => !r.is_completed))
const completedNotes = computed(() => reminders.value.filter((r) => r.is_completed))
const dueCount = computed(() => dueReminderCount(reminders.value, todayValue.value))
const shown = computed(() => (showCompleted.value ? reminders.value : openNotes.value))

async function reload() {
  isLoading.value = true
  loadError.value = ''
  try {
    reminders.value = sortReminders(await remindersApi.list())
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load reminders.'
  } finally {
    isLoading.value = false
    hasLoaded.value = true
  }
}

// The Assign to list; without it the note can still go to the user themself.
async function loadUsers() {
  try {
    users.value = await userDetailsApi.list(undefined, 'stock', { mappedOnly: true })
  } catch {
    users.value = []
  }
}

onMounted(() => {
  void reload()
  void loadUsers()
})

defineExpose({ reload })

const assignOptions = computed(() => {
  const me = myId.value
  const options = me !== null ? [{ value: me, label: 'Me' }] : []
  return options.concat(users.value.filter((u) => u.id !== me).map((u) => ({ value: u.id, label: userOptionLabel(u) })))
})

function dueLabel(row: Reminder): string {
  const due = reminderDue(row, todayValue.value)
  if (due === 'today') return 'Due today'
  if (due === 'overdue') return `Overdue · ${formatDateOnly(row.remainder_at)}`
  if (due === 'undated') return 'No due date'
  return formatDateOnly(row.remainder_at)
}

function dueClass(row: Reminder): string {
  const due = reminderDue(row, todayValue.value)
  if (due === 'overdue') return 'bg-red-50 text-red-600'
  if (due === 'today') return 'bg-amber-50 text-amber-700'
  return 'bg-slate-100 text-slate-600'
}

/** Who else the note involves: who added it, or whom it is for. */
function partyLine(row: Reminder): string {
  const parts: string[] = []
  if (row.added_by !== myId.value && row.added_by_name) parts.push(`From ${row.added_by_name}`)
  if (row.assign_to !== myId.value && row.assign_to_name) parts.push(`For ${row.assign_to_name}`)
  return parts.join(' · ')
}

// ---------------------------------------------------------------------------
// Add
// ---------------------------------------------------------------------------
const isAdding = ref(false)
const isSaving = ref(false)
const form = reactive({ description: '', remainder_at: '', assign_to: null as number | null })
const errors = reactive({ description: '', remainder_at: '', assign_to: '' })

function openAdd() {
  form.description = ''
  form.remainder_at = todayValue.value
  form.assign_to = myId.value
  errors.description = errors.remainder_at = errors.assign_to = ''
  isAdding.value = true
}

async function save() {
  if (isSaving.value) return
  errors.description = form.description.trim() ? '' : 'Enter what to remember.'
  errors.remainder_at = form.remainder_at ? '' : 'Pick a due date.'
  errors.assign_to = form.assign_to !== null ? '' : 'Pick who it is for.'
  if (errors.description || errors.remainder_at || errors.assign_to || form.assign_to === null) return

  isSaving.value = true
  try {
    const created = await remindersApi.create({
      description: form.description.trim(),
      remainder_at: form.remainder_at,
      assign_to: form.assign_to,
    })
    reminders.value = sortReminders([created, ...reminders.value])
    isAdding.value = false
    toast.show('Reminder added.', 'success')
  } catch (err) {
    if (err instanceof ApiError && err.status === 422 && err.errors) {
      errors.description = err.errors.description?.[0] ?? ''
      errors.remainder_at = err.errors.remainder_at?.[0] ?? ''
      errors.assign_to = err.errors.assign_to?.[0] ?? ''
    }
    toast.show(err instanceof ApiError ? err.message : 'Failed to add the reminder.', 'error')
  } finally {
    isSaving.value = false
  }
}

// ---------------------------------------------------------------------------
// Complete / reopen, delete
// ---------------------------------------------------------------------------
async function toggleCompleted(row: Reminder) {
  if (busyId.value !== null) return
  busyId.value = row.id
  try {
    const updated = await remindersApi.update(row.id, { is_completed: !row.is_completed })
    reminders.value = sortReminders(reminders.value.map((r) => (r.id === updated.id ? updated : r)))
  } catch (err) {
    toast.show(err instanceof ApiError ? err.message : 'Failed to update the reminder.', 'error')
  } finally {
    busyId.value = null
  }
}

const deletion = useConfirmedDelete<Reminder>({
  run: async (row, password) => {
    await remindersApi.remove(row.id, password)
    reminders.value = reminders.value.filter((r) => r.id !== row.id)
    toast.show('Reminder deleted.', 'success')
  },
  onError: (err) => toast.show(err instanceof ApiError ? err.message : 'Failed to delete the reminder.', 'error'),
})
</script>

<template>
  <BaseCard data-testid="dashboard-reminders">
    <div class="mb-2 flex items-center justify-between gap-2">
      <div class="flex items-center gap-2">
        <span class="relative inline-flex">
          <Bell class="h-4 w-4 text-slate-500" aria-hidden="true" />
          <span
            v-if="dueCount > 0"
            class="absolute -top-1.5 -right-2 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-semibold text-white"
            data-testid="reminders-due-count"
          >
            {{ dueCount }}
          </span>
        </span>
        <h2 class="ml-1 text-sm font-semibold text-slate-900">Reminders</h2>
        <span v-if="dueCount > 0" class="sr-only">{{ dueCount }} due today or overdue</span>
      </div>
      <BaseButton v-if="!isAdding" variant="secondary" size="sm" :icon="Plus" @click="openAdd">New</BaseButton>
    </div>

    <!-- Add -->
    <form
      v-if="isAdding"
      class="mb-3 flex flex-col gap-2 rounded-lg border border-slate-200 bg-slate-50 p-2.5"
      novalidate
      @submit.prevent="save"
    >
      <BaseTextarea
        id="reminder_description"
        v-model="form.description"
        label="Note"
        :rows="2"
        required
        placeholder="What to remember"
        :error="errors.description"
      />
      <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
        <BaseInput
          id="reminder_due"
          v-model="form.remainder_at"
          type="date"
          label="Due date"
          required
          :error="errors.remainder_at"
        />
        <BaseSelect
          id="reminder_assign_to"
          v-model="form.assign_to"
          label="Assign to"
          required
          :options="assignOptions"
          :error="errors.assign_to"
        />
      </div>
      <div class="flex items-center gap-2">
        <BaseButton type="submit" size="sm" :loading="isSaving" :disabled="isSaving">Save</BaseButton>
        <BaseButton variant="ghost" size="sm" :disabled="isSaving" @click="isAdding = false">Cancel</BaseButton>
      </div>
    </form>

    <!-- States -->
    <p v-if="!hasLoaded" class="py-6 text-center text-sm text-slate-500">Loading reminders…</p>
    <div v-else-if="loadError" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-600">
      {{ loadError }}
      <button type="button" class="ml-1 font-medium underline" :disabled="isLoading" @click="reload">Retry</button>
    </div>
    <p v-else-if="shown.length === 0" class="py-6 text-center text-sm text-slate-500" data-testid="reminders-empty">
      {{ completedNotes.length ? 'Nothing open. Every reminder is done.' : 'No reminders yet. Add one with New.' }}
    </p>

    <!-- List -->
    <ul v-else class="max-h-[24rem] divide-y divide-slate-100 overflow-y-auto" :class="isLoading ? 'opacity-60' : ''">
      <li v-for="row in shown" :key="row.id" class="flex items-start gap-2 py-1.5" data-testid="reminder-row">
        <button
          type="button"
          class="mt-0.5 rounded-md p-1 disabled:opacity-50"
          :class="row.is_completed ? 'text-slate-400 hover:bg-slate-100 hover:text-slate-700' : 'text-slate-400 hover:bg-emerald-50 hover:text-emerald-700'"
          :aria-label="row.is_completed ? 'Reopen reminder' : 'Mark reminder done'"
          :title="row.is_completed ? 'Reopen' : 'Mark done'"
          :disabled="busyId !== null"
          @click="toggleCompleted(row)"
        >
          <RotateCcw v-if="row.is_completed" class="h-4 w-4" />
          <Check v-else class="h-4 w-4" />
        </button>
        <div class="min-w-0 flex-1">
          <p
            class="line-clamp-2 text-[13px] break-words"
            :class="row.is_completed ? 'text-slate-400 line-through' : 'text-slate-900'"
            :title="row.description"
          >
            {{ row.description }}
          </p>
          <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5">
            <span
              v-if="!row.is_completed"
              class="inline-flex rounded px-1.5 py-0.5 text-[11px] leading-4 font-medium"
              :class="dueClass(row)"
            >
              {{ dueLabel(row) }}
            </span>
            <span v-else class="text-[11px] text-slate-400">Done · due {{ formatDateOnly(row.remainder_at) }}</span>
            <span v-if="partyLine(row)" class="text-[11px] text-slate-500">{{ partyLine(row) }}</span>
          </div>
        </div>
        <button
          type="button"
          class="mt-0.5 rounded-md p-1 text-slate-400 hover:bg-red-50 hover:text-red-600"
          aria-label="Delete reminder"
          title="Delete"
          @click="deletion.ask(row)"
        >
          <Trash2 class="h-4 w-4" />
        </button>
      </li>
    </ul>

    <button
      v-if="hasLoaded && !loadError && completedNotes.length > 0"
      type="button"
      class="mt-2 text-xs font-medium text-brand-700 hover:text-brand-600 hover:underline"
      @click="showCompleted = !showCompleted"
    >
      {{ showCompleted ? 'Hide completed' : `Show completed (${completedNotes.length})` }}
    </button>

    <SpecialPasswordDialog
      v-if="deletion.target"
      v-bind="LOGIN_PASSWORD_PROMPT"
      title="Delete reminder"
      :message="`Delete “${deletion.target.description}”?`"
      confirm-label="Delete"
      destructive
      :submitting="deletion.submitting"
      :error="deletion.error"
      @confirm="deletion.confirm"
      @cancel="deletion.cancel"
    />
  </BaseCard>
</template>
