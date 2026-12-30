<script setup lang="ts">
import { reactive, ref } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { formatDateTime } from '@/lib/date'
import { useCompactPage } from '@/lib/density'
import { useToastStore } from '@/stores/toast'
import type { FormErrors } from '../lib/companyForm'
import { readErrors } from '../lib/errors'
import { masterAccountApi } from '../lib/masterApi'
import { useMasterAuthStore } from '../stores/masterAuth'

// A forgotten password is reset on the server: php artisan master:create <user> --reset.
const masterAuth = useMasterAuthStore()
const toast = useToastStore()
const account = ref(masterAuth.user)

const form = reactive({ current_password: '', password: '', password_confirmation: '' })
const errors = ref<FormErrors>({})
const message = ref('')
const isSaving = ref(false)

async function save() {
  if (isSaving.value) return
  errors.value = {}
  message.value = ''
  if (form.password !== form.password_confirmation) {
    errors.value = { password_confirmation: "The two new passwords don't match." }
    return
  }
  isSaving.value = true
  try {
    account.value = await masterAccountApi.changePassword({ ...form })
    Object.assign(form, { current_password: '', password: '', password_confirmation: '' })
    toast.show('Password changed.', 'success')
  } catch (err) {
    const read = readErrors(err, 'Could not change the password.')
    errors.value = read.errors
    message.value = read.message
  } finally {
    isSaving.value = false
  }
}

useCompactPage()
</script>

<template>
  <div>
    <PageHeader title="My account" :description="account ? `${account.name} · ${account.user_name}` : undefined" />
    <BaseCard class="max-w-lg">
      <h2 class="text-sm font-semibold text-slate-900">Login password</h2>
      <p class="mt-1 mb-3 text-xs text-slate-500">
        At least 8 characters.
        <template v-if="account?.password_changed_at">Last changed {{ formatDateTime(account.password_changed_at) }}.</template>
      </p>
      <form class="flex flex-col gap-3" @submit.prevent="save">
        <BaseInput id="current_password" v-model="form.current_password" label="Current password" type="password" autocomplete="current-password" required :error="errors.current_password" />
        <BaseInput id="new_password" v-model="form.password" label="New password" type="password" autocomplete="new-password" required :error="errors.password" />
        <BaseInput id="new_password_confirmation" v-model="form.password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required :error="errors.password_confirmation" />
        <p v-if="message" class="text-sm text-red-600">{{ message }}</p>
        <div><BaseButton type="submit" :disabled="isSaving">{{ isSaving ? 'Saving…' : 'Change password' }}</BaseButton></div>
      </form>
    </BaseCard>
  </div>
</template>
