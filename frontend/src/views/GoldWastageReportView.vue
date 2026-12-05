<script setup lang="ts">
import WastageReportPage from '@/components/reports/WastageReportPage.vue'
import type { WastageReportSource } from '@/lib/reportSources'

// The Gold Wastage Report (2026-12-03): heads only in the app; the console
// passes its own `source`.
const props = defineProps<{ source?: WastageReportSource }>()
</script>

<template>
  <WastageReportPage kind="gold" :source="props.source" />
</template>
