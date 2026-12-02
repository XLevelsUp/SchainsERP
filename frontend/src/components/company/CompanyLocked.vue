<script setup lang="ts">
import { LockKeyhole } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'

// A company page before its special password (2026-12-02): what it needs,
// and a button to open the prompt again after a Cancel.
defineProps<{ pageTitle: string; loading: boolean; prompting: boolean }>()
defineEmits<{ ask: [] }>()
</script>

<template>
  <div class="rounded-lg border border-slate-200 bg-white px-4 py-10 text-center" data-testid="company-locked">
    <LockKeyhole class="mx-auto h-6 w-6 text-slate-400" aria-hidden="true" />
    <p class="mt-3 text-sm text-slate-500">
      {{ loading ? 'Loading…' : `${pageTitle} needs the special password each time it loads.` }}
    </p>
    <BaseButton v-if="!loading && !prompting" class="mt-4" type="button" @click="$emit('ask')">
      Enter special password
    </BaseButton>
  </div>
</template>
