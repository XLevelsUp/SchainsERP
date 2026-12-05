<script setup lang="ts">
import WastageReportView from '@/views/WastageReportView.vue'
import { adminWastageSource } from '../../lib/reportSources'

// In the console (2026-12-03): the heads' screen with the console's data source.
</script>

<template>
  <WastageReportView :source="adminWastageSource" />
</template>
