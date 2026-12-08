<script setup lang="ts">
import { computed } from 'vue'
import { Eye } from 'lucide-vue-next'
import { maskSalary, useSalaryReveal } from '../../lib/salaryMask'

/*
| A per-day salary, masked until the special password reveals the page's
| salaries (admin/lib/salaryMask.ts). The eye asks for the password; the
| prompt itself is UsersView's.
*/
const props = defineProps<{ value: string | number | null | undefined }>()

const { revealed, ask } = useSalaryReveal()

const hasValue = computed(() => String(props.value ?? '').trim() !== '')
const shown = computed(() =>
  Number(props.value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
)
</script>

<template>
  <span v-if="!hasValue">—</span>
  <span v-else-if="revealed" class="tabular-nums">₹{{ shown }}</span>
  <span v-else class="inline-flex items-center gap-1">
    <span class="tabular-nums tracking-wider text-slate-500" data-testid="masked-salary">{{ maskSalary(value) }}</span>
    <button
      type="button"
      class="rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
      aria-label="Show salaries"
      title="Show salaries (special password)"
      @click.stop="ask"
    >
      <Eye class="h-3.5 w-3.5" />
    </button>
  </span>
</template>
