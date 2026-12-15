<script setup lang="ts">
import { useControlSize, useIsCompact } from '@/lib/density'
import type { Component } from 'vue'
import { computed, onBeforeUnmount, ref, useAttrs } from 'vue'
import { Check, Copy, Eye, EyeOff, X } from 'lucide-vue-next'
import { copyText } from '@/lib/clipboard'
import DateTextInput from '@/components/ui/DateTextInput.vue'

defineOptions({ inheritAttrs: false })

const props = withDefaults(
  defineProps<{
    modelValue?: string
    id?: string
    label?: string
    type?: string
    placeholder?: string
    error?: string
    required?: boolean
    autocomplete?: string
    icon?: Component
    size?: 'md' | 'sm'
    // Every number field project-wide defaults to 3-decimal precision
    // unless a caller opts into something else (e.g. step="1" for a
    // genuinely integer field like an ID or a piece count).
    step?: string
    // Opt-in inline "x" that resets the value to ''. Meant for filter
    // fields — date ranges, as-of dates — where "no value" is a real
    // state the operator has to be able to get back to, and where the
    // native date input gives no consistent way to do it (Chrome hides
    // its own clear affordance, Firefox shows one, neither is reachable
    // in a compact filter row). Entry fields (added_at, due_date, …)
    // deliberately leave this off: an empty value there is a validation
    // problem, not a filter reset. Renders the same glyph/hover styling
    // as BaseSelect's clear button so a filter row reads consistently.
    clearable?: boolean
    // Opt-in filter for what the field keeps as the user types or pastes,
    // e.g. phoneDigits (lib/phone.ts). Characters it drops never show.
    sanitize?: (value: string) => string
    // A second password typed to confirm an action (the special password,
    // 2026-12-05). Masked like a password, but not a password field, so the
    // browser and password managers don't offer to save it as the login
    // password or fill it in. Browsers that can't mask a text field
    // (no -webkit-text-security) fall back to a password field.
    secret?: boolean
  }>(),
  {
    modelValue: '',
    id: undefined,
    label: undefined,
    type: 'text',
    placeholder: '',
    error: undefined,
    required: false,
    autocomplete: undefined,
    icon: undefined,
    size: undefined,
    step: undefined,
    clearable: false,
    sanitize: undefined,
    secret: false,
  },
)

// Own size, else the page's density (lib/density.ts).
const sz = useControlSize(() => props.size)
const compact = useIsCompact()

const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const attrs = useAttrs()

// With `sanitize`, the field is put back to the filtered text straight away:
// when the filter drops a character the bound value doesn't change, so Vue
// wouldn't re-render and the dropped character would stay on screen.
function handleInput(event: Event) {
  const el = event.target as HTMLInputElement
  if (props.sanitize) {
    const kept = props.sanitize(el.value)
    if (kept !== el.value) el.value = kept
  }
  emit('update:modelValue', el.value)
}

const masksText = typeof CSS !== 'undefined' && typeof CSS.supports === 'function' && CSS.supports('-webkit-text-security', 'disc')

// A secret field has an eye to show what was typed and a copy button
// (2026-12-10). Shown text stays out of password managers: the field is
// still a text field, just without the mask.
const revealed = ref(false)
const masked = computed(() => props.secret && !revealed.value)

const copyState = ref<'idle' | 'copied' | 'failed'>('idle')
let copyTimer: ReturnType<typeof setTimeout> | undefined

async function copySecret() {
  if (!props.modelValue) return
  copyState.value = (await copyText(props.modelValue)) ? 'copied' : 'failed'
  clearTimeout(copyTimer)
  copyTimer = setTimeout(() => (copyState.value = 'idle'), 1500)
}

onBeforeUnmount(() => clearTimeout(copyTimer))

const effectiveType = computed(() => (props.secret ? (masksText || revealed.value ? 'text' : 'password') : props.type))
const effectiveAutocomplete = computed(() => (props.secret ? (masksText ? 'off' : 'new-password') : props.autocomplete))
// Tell the common password managers to leave a secret field alone.
const secretAttrs = computed(() =>
  props.secret
    ? {
        'data-lpignore': 'true',
        'data-1p-ignore': 'true',
        'data-bwignore': 'true',
        'data-form-type': 'other',
        spellcheck: false,
        autocapitalize: 'off',
        autocorrect: 'off',
      }
    : {},
)

// A masked secret can't be copied out of the field as plain text: the copy
// button (or showing it first) is the deliberate way.
function blockCopy(event: Event) {
  if (masked.value) event.preventDefault()
}

const effectiveStep = computed(() => props.step ?? (props.type === 'number' ? '0.001' : undefined))

// disabled/readonly have no props here — they ride in through $attrs, where
// a bare `disabled` arrives as "" (falsy), so test for presence, not truth.
function isAttrSet(value: unknown) {
  return value !== undefined && value !== null && value !== false
}

// Dates are typed as dd-mm-yyyy, whatever the browser's language
// (2026-12-15): DateTextInput.vue. The bound value is unchanged.
const dateKind = computed(() =>
  props.secret ? null : props.type === 'date' ? 'date' : props.type === 'datetime-local' ? 'datetime' : null,
)

const showClear = computed(
  () =>
    props.clearable &&
    props.modelValue !== '' &&
    !isAttrSet(attrs.disabled) &&
    !isAttrSet(attrs.readonly),
)
</script>

<template>
  <div class="flex flex-col" :class="sz === 'sm' ? 'gap-1' : 'gap-1.5'">
    <label v-if="label" :for="id" class="font-medium text-slate-700" :class="compact ? 'text-xs' : 'text-sm'">
      {{ label }}
      <span v-if="required" class="text-brand-600">*</span>
    </label>
    <div class="relative">
      <component
        :is="icon"
        v-if="icon"
        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
        aria-hidden="true"
      />
      <DateTextInput
        v-if="dateKind"
        :id="id"
        :model-value="modelValue"
        :kind="dateKind"
        :required="required"
        v-bind="$attrs"
        :input-class="[
          'w-full rounded-lg border border-slate-300 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500',
          error ? 'border-red-400 focus:border-red-500 focus:ring-red-500/20' : '',
          sz === 'sm' ? 'px-2.5 py-1.5' : 'px-3 py-2',
          showClear ? 'pr-12' : 'pr-7',
        ]"
        :aria-invalid="Boolean(error)"
        :aria-describedby="error && id ? `${id}-error` : undefined"
        @update:model-value="(v: string) => emit('update:modelValue', v)"
      />
      <input
        v-else
        :id="id"
        :type="effectiveType"
        :value="modelValue"
        :placeholder="placeholder"
        :required="required"
        :autocomplete="effectiveAutocomplete"
        :step="effectiveStep"
        v-bind="{ ...secretAttrs, ...$attrs }"
        class="w-full rounded-lg border border-slate-300 text-sm text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20"
        :class="[
          error ? 'border-red-400 focus:border-red-500 focus:ring-red-500/20' : '',
          sz === 'sm' ? 'px-2.5 py-1.5' : 'px-3 py-2',
          icon ? (sz === 'sm' ? 'pl-8' : 'pl-9') : '',
          showClear ? (sz === 'sm' ? 'pr-7' : 'pr-9') : '',
          secret ? (sz === 'sm' ? 'pr-14' : 'pr-16') : '',
          masked ? 'secret-input' : '',
        ]"
        :aria-invalid="Boolean(error)"
        :aria-describedby="error && id ? `${id}-error` : undefined"
        @input="handleInput"
        @copy="blockCopy"
        @cut="blockCopy"
      />
      <button
        v-if="showClear"
        type="button"
        :aria-label="label ? `Clear ${label}` : 'Clear'"
        class="absolute top-1/2 -translate-y-1/2 rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
        :class="dateKind ? 'right-6.5' : sz === 'sm' ? 'right-1.5' : 'right-2'"
        @click="emit('update:modelValue', '')"
      >
        <X class="h-3.5 w-3.5" />
      </button>
      <div
        v-if="secret"
        class="absolute top-1/2 flex -translate-y-1/2 items-center gap-0.5"
        :class="sz === 'sm' ? 'right-1' : 'right-1.5'"
      >
        <button
          type="button"
          :aria-label="revealed ? 'Hide password' : 'Show password'"
          :title="revealed ? 'Hide password' : 'Show password'"
          :aria-pressed="revealed"
          :aria-controls="id"
          data-testid="secret-reveal"
          class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30"
          @click="revealed = !revealed"
        >
          <EyeOff v-if="revealed" class="h-4 w-4" aria-hidden="true" />
          <Eye v-else class="h-4 w-4" aria-hidden="true" />
        </button>
        <button
          type="button"
          :aria-label="copyState === 'copied' ? 'Copied' : 'Copy password'"
          :title="copyState === 'copied' ? 'Copied' : copyState === 'failed' ? 'The browser blocked the clipboard' : 'Copy password'"
          :disabled="!modelValue"
          data-testid="secret-copy"
          class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
          @click="copySecret"
        >
          <Check v-if="copyState === 'copied'" class="h-4 w-4 text-emerald-600" aria-hidden="true" />
          <X v-else-if="copyState === 'failed'" class="h-4 w-4 text-red-600" aria-hidden="true" />
          <Copy v-else class="h-4 w-4" aria-hidden="true" />
        </button>
      </div>
      <span class="sr-only" aria-live="polite">{{ copyState === 'copied' ? 'Password copied' : copyState === 'failed' ? "Couldn't copy the password" : '' }}</span>
    </div>
    <p v-if="error" :id="id ? `${id}-error` : undefined" class="text-sm text-red-600">{{ error }}</p>
  </div>
</template>

<style scoped>
.secret-input {
  -webkit-text-security: disc;
}
</style>
