<script setup lang="ts">
import CompanyClosingStockView from '@/views/CompanyClosingStockView.vue'
import { adminClosingStockSource } from '../../lib/reportSources'

// Closing Stock in the console (2026-12-02): the heads' screen with the
// console's data source and the admin's own special password.
</script>

<template>
  <CompanyClosingStockView :source="adminClosingStockSource" />
</template>
