<script setup lang="ts">
import CompanyCustomersView from '@/views/CompanyCustomersView.vue'
import { adminCustomersSource } from '../../lib/reportSources'

// The company group's Customers page in the console (2026-12-02): the
// heads' screen with the console's data source.
</script>

<template>
  <CompanyCustomersView :source="adminCustomersSource" />
</template>
