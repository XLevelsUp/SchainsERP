<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseMultiSelect from '@/components/ui/BaseMultiSelect.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import { rolesApi } from '@/lib/rolesApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { onlyHeads } from '@/lib/headUsers'
import { PHONE_LENGTH, phoneDigits } from '@/lib/phone'
import { quickAddErrors, quickAddRoles, withMe, type QuickAddUserForm } from '@/lib/quickAddUser'
import { ApiError } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { Role, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Add User on the Stocks page (agreed 2026-12-24)
|--------------------------------------------------------------------------
| Four fields, all required: Role (every active role but ADMIN and HEAD),
| Name, Phone and Head lists (HEAD users; the signed-in user is ticked and
| can't be removed, so the new user is in their own Users dropdown at once).
| POST /user-details/quick-add: the server applies the role's defaults, sets
| no sign-in (random password), adds the user to the Phone Book and logs it.
| The admin fills in everything else in the console.
|--------------------------------------------------------------------------
*/

const emit = defineEmits<{ close: []; saved: [userId: number] }>()

const auth = useAuthStore()
const toast = useToastStore()
const myId = computed(() => auth.user?.user_id ?? null)

const roles = ref<Role[]>([])
const heads = ref<UserDetailListItem[]>([])
const loadError = ref('')
const isSaving = ref(false)
const formError = ref('')
const errors = ref<Partial<Record<keyof QuickAddUserForm, string>>>({})

const form = reactive<QuickAddUserForm>({ role_id: null, name: '', phone_no: '', head_ids: [] })

onMounted(async () => {
  form.head_ids = withMe([], myId.value)
  try {
    const [roleList, userList] = await Promise.all([rolesApi.list(), userDetailsApi.list('HEAD')])
    roles.value = quickAddRoles(roleList)
    heads.value = onlyHeads(userList)
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load roles and heads.'
  }
})

const roleOptions = computed(() => roles.value.map((role) => ({ value: role.id, label: role.role })))

// The signed-in user's own row is ticked and can't be unticked.
const headOptions = computed(() =>
  heads.value.map((head) => ({
    value: head.id,
    label: `${head.full_name || head.name} (${head.phone_number})`,
    disabled: head.id === myId.value,
  })),
)
const iAmListed = computed(() => heads.value.some((head) => head.id === myId.value))

function onHeadsChange(ids: number[]) {
  form.head_ids = withMe(ids, myId.value)
}

async function handleSubmit() {
  if (isSaving.value) return
  formError.value = ''
  errors.value = quickAddErrors(form)
  if (Object.keys(errors.value).length > 0 || form.role_id === null) return

  isSaving.value = true
  try {
    const result = await userDetailsApi.quickAdd({
      role_id: form.role_id,
      name: form.name.trim(),
      phone_no: form.phone_no.trim(),
      head_ids: form.head_ids,
    })
    toast.show('User added. The admin fills in the rest in the console.', 'success')
    emit('saved', result.user.user_id)
  } catch (err) {
    if (err instanceof ApiError && err.errors) {
      const fieldErrors: Partial<Record<keyof QuickAddUserForm, string>> = {}
      for (const [key, messages] of Object.entries(err.errors)) {
        const field = (key.startsWith('head_ids') ? 'head_ids' : key) as keyof QuickAddUserForm
        if (['role_id', 'name', 'phone_no', 'head_ids'].includes(field)) fieldErrors[field] ??= messages[0]
        else formError.value ||= messages[0] ?? err.message
      }
      errors.value = fieldErrors
      if (Object.keys(fieldErrors).length === 0 && !formError.value) formError.value = err.message
    } else {
      formError.value = err instanceof ApiError ? err.message : 'Failed to add the user.'
    }
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BaseModal title="Add User" max-width="max-w-md" @close="emit('close')">
    <p v-if="loadError || formError" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
      {{ loadError || formError }}
    </p>

    <form class="flex flex-col gap-4" novalidate @submit.prevent="handleSubmit">
      <BaseSelect
        id="quick_add_role"
        v-model="form.role_id"
        label="Role"
        required
        placeholder="Choose a role…"
        :options="roleOptions"
        :error="errors.role_id"
      />
      <BaseInput id="quick_add_name" v-model="form.name" label="Name" required maxlength="55" :error="errors.name" />
      <BaseInput
        id="quick_add_phone"
        v-model="form.phone_no"
        label="Phone Number"
        required
        inputmode="numeric"
        :maxlength="PHONE_LENGTH"
        placeholder="10 digits"
        :sanitize="phoneDigits"
        :error="errors.phone_no"
      />
      <div>
        <BaseMultiSelect
          id="quick_add_heads"
          :model-value="form.head_ids"
          label="Head lists"
          required
          placeholder="Choose heads…"
          :options="headOptions"
          :error="errors.head_ids"
          @update:model-value="onHeadsChange"
        />
        <p class="mt-1 text-xs text-slate-500">
          {{ iAmListed ? 'You are always one of the heads.' : `You (${auth.user?.name}) are added as a head too.` }}
          The admin fills in everything else in the console; the user has no sign-in until then.
        </p>
      </div>

      <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" type="button" :disabled="isSaving" @click="emit('close')">Close</BaseButton>
        <BaseButton type="submit" :disabled="isSaving || Boolean(loadError)">
          {{ isSaving ? 'Saving…' : 'Save' }}
        </BaseButton>
      </div>
    </form>
  </BaseModal>
</template>
