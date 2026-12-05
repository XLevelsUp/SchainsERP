<script setup lang="ts">
import GoldWastageReportView from '@/views/GoldWastageReportView.vue'
import { adminWastageSource } from '../../lib/reportSources'

// In the console (2026-12-03): the heads' screen with the console's data source.
</script>

<template>
  <GoldWastageReportView :source="adminWastageSource" />
</template>
