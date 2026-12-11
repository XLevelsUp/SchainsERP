<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { LOGIN_PASSWORD_PROMPT, useConfirmedDelete } from '@/lib/confirmDelete'
import { computed, onMounted, reactive, ref } from 'vue'
import { Search, Plus, Pencil, Trash2, X, RefreshCw } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseCheckbox from '@/components/ui/BaseCheckbox.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DataTable from '@/components/ui/DataTable.vue'
import { useTableColumns } from '@/lib/useTableColumns'
import { fitemBoxesApi } from '@/lib/fitemBoxesApi'
import { itemsApi } from '@/lib/itemsApi'
import { ApiError } from '@/lib/api'
import { formatDateTime } from '@/lib/date'
import type { DataTableColumn, FitemBox, FitemBoxFormValues, Item } from '@/types'

// Until real auth wiring exists, attribute changes to the seeded user (id 1).
const CURRENT_USER_ID = 1

const boxes = ref<FitemBox[]>([])
const items = ref<Item[]>([])
const isLoading = ref(false)
const loadError = ref('')
const searchQuery = ref('')

const columns: DataTableColumn<FitemBox>[] = [
  { key: 'box_name', label: 'Box Name', locked: true },
  { key: 'item_id', label: 'Item' },
  { key: 'is_active', label: 'Status' },
  { key: 'added_at', label: 'Added' },
  { key: 'box_id', label: '', pinned: 'end' },
]
const tableColumns = useTableColumns('fitem-boxes', columns)

const itemNameById = computed(() => {
  const map = new Map<number, string>()
  for (const item of items.value) map.set(item.item_id, item.item_name)
  return map
})

function itemLabel(box: FitemBox): string {
  return box.item?.item_name ?? itemNameById.value.get(box.item_id) ?? `#${box.item_id}`
}

async function loadData() {
  isLoading.value = true
  loadError.value = ''
  try {
    const [boxesData, itemsData] = await Promise.all([fitemBoxesApi.list(), itemsApi.list()])
    boxes.value = boxesData
    items.value = itemsData
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load fitem boxes.'
  } finally {
    isLoading.value = false
  }
}

onMounted(loadData)

// The Item dropdown's reload button: re-fetches items alone, without the
// boxes table or its loading state.
async function reloadItems() {
  items.value = await itemsApi.list()
}

const filteredBoxes = computed(() => {
  const query = searchQuery.value.trim().toLowerCase()
  if (!query) return boxes.value
  return boxes.value.filter(
    (box) =>
      box.box_name.toLowerCase().includes(query) || itemLabel(box).toLowerCase().includes(query),
  )
})

const emptyForm: FitemBoxFormValues = {
  box_name: '',
  item_id: null,
  is_active: true,
  added_by: CURRENT_USER_ID,
  updated_by: null,
}

const isFormOpen = ref(false)
const editingId = ref<number | null>(null)
const form = reactive<FitemBoxFormValues>({ ...emptyForm })
const formError = ref('')
const isSaving = ref(false)

function openCreateForm() {
  editingId.value = null
  Object.assign(form, emptyForm)
  formError.value = ''
  isFormOpen.value = true
}

function openEditForm(box: FitemBox) {
  editingId.value = box.box_id
  Object.assign(form, {
    box_name: box.box_name,
    item_id: box.item_id,
    is_active: box.is_active,
    added_by: box.added_by,
    updated_by: box.updated_by,
  })
  formError.value = ''
  isFormOpen.value = true
}

function closeForm() {
  isFormOpen.value = false
}

async function handleSubmit() {
  if (!form.box_name.trim()) {
    formError.value = 'Box name is required.'
    return
  }
  if (form.item_id === null) {
    formError.value = 'Please select an item.'
    return
  }

  isSaving.value = true
  formError.value = ''
  try {
    if (editingId.value !== null) {
      await fitemBoxesApi.update(editingId.value, {
        box_name: form.box_name,
        item_id: form.item_id,
        is_active: form.is_active,
        updated_by: CURRENT_USER_ID,
      })
    } else {
      await fitemBoxesApi.create({
        box_name: form.box_name,
        item_id: form.item_id,
        is_active: form.is_active,
        added_by: CURRENT_USER_ID,
        updated_by: null,
      })
    }
    isFormOpen.value = false
    await loadData()
  } catch (err) {
    formError.value = err instanceof ApiError ? err.message : 'Failed to save fitem box.'
  } finally {
    isSaving.value = false
  }
}

const deletion = useConfirmedDelete<FitemBox>({
  run: async (row, password) => {
    await fitemBoxesApi.remove(row.box_id, password)
    await loadData()
  },
  onError: (err) => {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to delete fitem box.'
  },
})

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader title="Fitem Boxes" description="Manage storage boxes and the gold item each holds.">
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="loadData">Refresh</BaseButton>
        <BaseButton :icon="Plus" @click="openCreateForm">New box</BaseButton>
      </template>
    </PageHeader>

    <BaseCard v-if="isFormOpen" class="mb-3">
      <div class="mb-3 flex items-center justify-between">
        <h2 class="text-sm font-semibold text-slate-900">
          {{ editingId !== null ? 'Edit box' : 'New box' }}
        </h2>
        <button
          type="button"
          class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
          aria-label="Close form"
          @click="closeForm"
        >
          <X class="h-4 w-4" />
        </button>
      </div>

      <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="handleSubmit">
        <BaseInput
          id="box_name"
          v-model="form.box_name"
          label="Box name"
          placeholder="Gold Box"
          required
          :error="formError"
        />

        <BaseSelect
          id="item_id"
          v-model="form.item_id"
          label="Item"
          required
          placeholder="Select an item…"
          :options="items.map((item) => ({ value: item.item_id, label: item.item_name }))"
          :reload="reloadItems"
        />

        <BaseCheckbox v-model="form.is_active" label="Active" class="sm:col-span-2" />

        <div class="flex items-center gap-3 sm:col-span-2">
          <BaseButton type="submit" :disabled="isSaving">
            {{ isSaving ? 'Saving…' : editingId !== null ? 'Save changes' : 'Create box' }}
          </BaseButton>
          <BaseButton variant="secondary" type="button" @click="closeForm">Cancel</BaseButton>
        </div>
      </form>
    </BaseCard>

    <div class="mb-3 flex items-center gap-2">
      <BaseInput
        v-model="searchQuery"
        type="search"
        :icon="Search"
        placeholder="Search boxes…"
        aria-label="Search boxes"
        class="w-full max-w-xs"
      />
    </div>

    <div
      v-if="loadError"
      class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      {{ loadError }}
    </div>

    <div
      v-if="isLoading && !boxes.length"
      class="rounded-lg border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
    >
      Loading fitem boxes…
    </div>

    <LoadingOverlay v-else :loading="isLoading">
    <div class="mb-2 flex justify-end">
      <ColumnPicker :table="tableColumns" />
    </div>
    <DataTable
      :columns="tableColumns.columns"
      :rows="filteredBoxes"
      empty-message="No boxes yet. Add your first box to get started."
    >
      <template #item_id="{ row }">
        {{ itemLabel(row as FitemBox) }}
      </template>

      <template #added_at="{ value }">{{ formatDateTime(value as string) }}</template>

      <template #is_active="{ value }">
        <span
          class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
          :class="value ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'"
        >
          {{ value ? 'Active' : 'Inactive' }}
        </span>
      </template>

      <template #box_id="{ row }">
        <div class="flex items-center justify-end gap-1">
          <button
            type="button"
            class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
            aria-label="Edit box"
            @click="openEditForm(row as FitemBox)"
          >
            <Pencil class="h-4 w-4" />
          </button>
          <button
            type="button"
            class="rounded-md p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
            aria-label="Delete box"
            @click="deletion.ask(row as FitemBox)"
          >
            <Trash2 class="h-4 w-4" />
          </button>
        </div>
      </template>
    </DataTable>
    </LoadingOverlay>

    <SpecialPasswordDialog
      v-if="deletion.target"
      v-bind="LOGIN_PASSWORD_PROMPT"
      title="Delete box"
      :message="`Delete ${deletion.target.box_name}?`"
      confirm-label="Delete"
      destructive
      :submitting="deletion.submitting"
      :error="deletion.error"
      @confirm="deletion.confirm"
      @cancel="deletion.cancel"
    />
  </div>
</template>