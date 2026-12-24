<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { specialPasswordRequired } from '@/lib/specialPasswordSwitch'
import { ShieldAlert } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'

/*
| Confirms a one-click sensitive change (e.g. deleting a user) with the
| admin's special password. App deletes use it too, asking for the user's
| login password (LOGIN_PASSWORD_PROMPT, lib/confirmDelete.ts). Changes made through a form (assigning heads)
| ask for it in the form instead, so there's never a modal on a modal.
|
| The parent runs the change on `confirm` and passes back `error` (e.g. the
| 422 on special_password) to keep the dialog open, or closes it.
|
| While the special password is switched off (SPECIAL_PASSWORD_ENABLED=false,
| lib/specialPasswordSwitch.ts) a `special` prompt confirms itself as it opens
| (or, after a browser reload, once the first API response says it is off),
| with an empty password, and shows nothing; it appears only if the server
| still refuses. A `login` prompt always shows.
*/
const props = withDefaults(
  defineProps<{
    kind?: 'special' | 'login'
    title: string
    message: string
    confirmLabel?: string
    destructive?: boolean
    submitting?: boolean
    error?: string
    label?: string
    inputId?: string
    emptyMessage?: string
  }>(),
  {
    kind: 'special',
    confirmLabel: 'Confirm',
    destructive: false,
    submitting: false,
    error: '',
    label: 'Special password',
    inputId: 'special_password_confirm',
    emptyMessage: 'Enter your special password.',
  },
)

const emit = defineEmits<{ confirm: [specialPassword: string]; cancel: [] }>()

const password = ref('')
const localError = ref('')

// Switched off: confirm at once instead of asking (see above).
const skipped = computed(() => props.kind === 'special' && !specialPasswordRequired.value)
// At most once, and never on top of a password already sent. The switch may
// arrive after the prompt opened (a page reloaded in the browser).
let sent = false
function confirmIfSkipped() {
  if (!skipped.value || sent || props.submitting) return
  sent = true
  emit('confirm', '')
}
onMounted(confirmIfSkipped)
watch(skipped, confirmIfSkipped)

// A new error from the parent means the password was rejected: clear the
// field for the next try.
watch(
  () => props.error,
  (next) => {
    if (next) password.value = ''
  },
)

function submit() {
  if (props.submitting) return
  localError.value = ''
  if (!password.value) {
    localError.value = props.emptyMessage
    return
  }
  sent = true
  emit('confirm', password.value)
}

function cancel() {
  if (props.submitting) return
  emit('cancel')
}
</script>

<template>
  <BaseModal v-if="!skipped || error" :title="title" max-width="max-w-md" @close="cancel">
    <form class="flex flex-col gap-4" @submit.prevent="submit">
      <div class="flex items-start gap-3">
        <ShieldAlert class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" aria-hidden="true" />
        <p class="text-sm text-slate-700">{{ message }}</p>
      </div>
      <BaseInput
        :id="inputId"
        v-model="password"
        :label="label"
        secret
        required
        :error="localError || error"
      />
      <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" type="button" :disabled="submitting" @click="cancel">
          Cancel
        </BaseButton>
        <BaseButton :variant="destructive ? 'outflow' : 'primary'" type="submit" :disabled="submitting">
          {{ submitting ? 'Working…' : confirmLabel }}
        </BaseButton>
      </div>
    </form>
  </BaseModal>
</template>
