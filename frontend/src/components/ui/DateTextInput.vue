<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { CalendarDays } from 'lucide-vue-next'
import {
  caretAfterDigits,
  dateTextOf,
  dateTextPlaceholder,
  maskDateText,
  parseDateText,
  type DateTextKind,
} from '@/lib/dateText'

/*
|--------------------------------------------------------------------------
| A date (or date and time) typed as dd-mm-yyyy (2026-12-15)
|--------------------------------------------------------------------------
| Drawn by BaseInput for type="date" and type="datetime-local"; pages keep
| using BaseInput as before. A text field shows the value as dd-mm-yyyy
| (hh:mm, 24-hour, for a date and time), whatever the browser's language,
| and the calendar button opens the browser's own picker. See lib/dateText.ts.
|
| The model only changes when the text is a whole, real date (or is
| emptied), so half-typed text never reaches a page's watcher. Leaving
| the field with unfinished text puts the last good value back.
|--------------------------------------------------------------------------
*/

defineOptions({ inheritAttrs: false })

const props = defineProps<{
  modelValue: string
  kind: DateTextKind
  id?: string
  inputClass?: unknown
  disabled?: boolean
  readonly?: boolean
}>()

const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const text = ref(dateTextOf(props.modelValue, props.kind))
const nativeRef = ref<HTMLInputElement | null>(null)

// A value set from outside (a page default, Clear, the picker) replaces the
// text, unless the text already says the same thing.
watch(
  () => props.modelValue,
  (value) => {
    const shown = text.value === '' ? '' : parseDateText(text.value, props.kind)
    if (shown !== value) text.value = dateTextOf(value, props.kind)
  },
)

const unfinished = computed(() => text.value !== '' && parseDateText(text.value, props.kind) === null)
// Red only once every digit is in: a half-typed date isn't wrong yet.
const looksWrong = computed(() => {
  if (!unfinished.value) return false
  const digits = text.value.replace(/\D/g, '').length
  return digits >= (props.kind === 'date' ? 8 : 12)
})

function handleInput(event: Event) {
  const el = event.target as HTMLInputElement
  const caret = el.selectionStart ?? el.value.length
  const digitsBefore = el.value.slice(0, caret).replace(/\D/g, '').length
  const atEnd = caret >= el.value.length
  const tidy = maskDateText(el.value, props.kind)
  text.value = tidy
  if (el.value !== tidy) {
    el.value = tidy
    const pos = atEnd ? tidy.length : caretAfterDigits(tidy, digitsBefore)
    el.setSelectionRange(pos, pos)
  }

  if (tidy === '') {
    if (props.modelValue !== '') emit('update:modelValue', '')
    return
  }
  const value = parseDateText(tidy, props.kind)
  if (value !== null && value !== props.modelValue) emit('update:modelValue', value)
}

function handleBlur() {
  if (unfinished.value) text.value = dateTextOf(props.modelValue, props.kind)
}

function openPicker() {
  const el = nativeRef.value
  if (!el || props.disabled || props.readonly) return
  el.value = props.kind === 'date' ? props.modelValue.slice(0, 10) : props.modelValue.slice(0, 16)
  try {
    el.showPicker()
  } catch {
    // No showPicker (older browsers): focusing the hidden field is the best
    // available; the text field still takes typing.
    el.focus()
  }
}

function handlePicked(event: Event) {
  const raw = (event.target as HTMLInputElement).value
  const value = props.kind === 'date' ? raw.slice(0, 10) : raw.slice(0, 16)
  text.value = dateTextOf(value, props.kind)
  if (value !== props.modelValue) emit('update:modelValue', value)
}

function handleKeydown(event: KeyboardEvent) {
  // Alt+Down / F4: the picker, as on a native date field.
  if ((event.altKey && event.key === 'ArrowDown') || event.key === 'F4') {
    event.preventDefault()
    openPicker()
  }
}
</script>

<template>
  <input
    :id="id"
    type="text"
    inputmode="numeric"
    autocomplete="off"
    :value="text"
    :placeholder="dateTextPlaceholder(kind)"
    :maxlength="kind === 'date' ? 10 : 16"
    :disabled="disabled"
    :readonly="readonly"
    v-bind="$attrs"
    :class="[inputClass, looksWrong ? 'border-red-400 focus:border-red-500 focus:ring-red-500/20' : '']"
    :title="looksWrong ? 'Not a real date' : ($attrs.title as string | undefined)"
    @input="handleInput"
    @blur="handleBlur"
    @keydown="handleKeydown"
  />
  <button
    type="button"
    tabindex="-1"
    :disabled="disabled || readonly"
    :aria-label="kind === 'date' ? 'Open calendar' : 'Open date and time picker'"
    :title="kind === 'date' ? 'Open calendar' : 'Open date and time picker'"
    class="absolute top-1/2 right-1.5 -translate-y-1/2 rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
    @click="openPicker"
  >
    <CalendarDays class="h-4 w-4" aria-hidden="true" />
  </button>
  <!-- The browser's picker opens from this field, under the text field's bottom edge. -->
  <input
    ref="nativeRef"
    :type="kind === 'date' ? 'date' : 'datetime-local'"
    tabindex="-1"
    aria-hidden="true"
    class="pointer-events-none absolute bottom-0 left-0 h-px w-full opacity-0"
    @change="handlePicked"
  />
</template>
