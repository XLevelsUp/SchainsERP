<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { LockKeyhole } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { ApiError } from '@/lib/api'
import { specialPasswordError, specialPasswordMessage } from '@/lib/companyPassword'

/*
| A company group page that loads nothing yet (2026-12-02): asks for the
| special password each time it opens, checks it on the server, then shows
| the page. Pages that load data ask on every load themselves instead
| (RolesHistoryView). Key it by the route so each menu click asks again.
*/
const props = defineProps<{
  title: string
  isConsole: boolean
  verify: (specialPassword: string) => Promise<unknown>
}>()

const unlocked = ref(false)
const prompting = ref(false)
const submitting = ref(false)
const error = ref('')
const failure = ref('')

function ask() {
  error.value = ''
  failure.value = ''
  prompting.value = true
}

async function confirm(specialPassword: string) {
  if (submitting.value) return
  submitting.value = true
  error.value = ''
  try {
    await props.verify(specialPassword)
    prompting.value = false
    unlocked.value = true
  } catch (err) {
    const message = specialPasswordError(err)
    if (message) {
      error.value = message
    } else {
      prompting.value = false
      failure.value = err instanceof ApiError ? err.message : "Couldn't check the password."
    }
  } finally {
    submitting.value = false
  }
}

onMounted(ask)
</script>

<template>
  <slot v-if="unlocked" />
  <div v-else class="rounded-lg border border-slate-200 bg-white px-4 py-10 text-center" data-testid="company-locked">
    <LockKeyhole class="mx-auto h-6 w-6 text-slate-400" aria-hidden="true" />
    <h1 class="mt-3 text-base font-semibold text-slate-900">{{ title }}</h1>
    <p class="mt-1 text-sm text-slate-500">This page needs the special password.</p>
    <p v-if="failure" class="mt-2 text-sm text-red-700">{{ failure }}</p>
    <BaseButton class="mt-4" type="button" @click="ask">Enter special password</BaseButton>
  </div>

  <SpecialPasswordDialog
    v-if="prompting"
    :title="title"
    :message="specialPasswordMessage(title, isConsole)"
    confirm-label="Open"
    :submitting="submitting"
    :error="error"
    @confirm="confirm"
    @cancel="prompting = false"
  />
</template>
