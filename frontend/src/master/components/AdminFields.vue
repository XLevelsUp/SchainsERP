<script setup lang="ts">
import BaseInput from '@/components/ui/BaseInput.vue'
import type { AdminForm, FormErrors, NewCompanyForm } from '../lib/companyForm'

// The admin's name and two passwords, in New company and in Change admin.
defineProps<{
  errors: FormErrors
  // An existing admin: an empty password keeps the current one.
  keepEmpty?: boolean
}>()

const form = defineModel<AdminForm | NewCompanyForm>({ required: true })
</script>

<template>
  <div class="grid gap-3 sm:grid-cols-2">
    <BaseInput id="admin_name" v-model="form.admin_name" label="Admin's name" required :error="errors.admin_name" />
    <BaseInput
      id="admin_user_name"
      v-model="form.admin_user_name"
      label="User name"
      autocomplete="off"
      required
      :error="errors.admin_user_name"
    />
    <BaseInput
      id="admin_password"
      v-model="form.admin_password"
      :label="keepEmpty ? 'New login password' : 'Login password'"
      type="password"
      autocomplete="new-password"
      :required="!keepEmpty"
      :error="errors.admin_password"
    />
    <BaseInput
      id="admin_password_confirmation"
      v-model="form.admin_password_confirmation"
      label="Login password again"
      type="password"
      autocomplete="new-password"
      :required="!keepEmpty"
      :error="errors.admin_password_confirmation"
    />
    <BaseInput
      id="admin_special_password"
      v-model="form.admin_special_password"
      :label="keepEmpty ? 'New special password' : 'Special password'"
      type="password"
      autocomplete="new-password"
      :required="!keepEmpty"
      :error="errors.admin_special_password"
    />
    <BaseInput
      id="admin_special_password_confirmation"
      v-model="form.admin_special_password_confirmation"
      label="Special password again"
      type="password"
      autocomplete="new-password"
      :required="!keepEmpty"
      :error="errors.admin_special_password_confirmation"
    />
  </div>
</template>
