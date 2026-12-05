<script setup lang="ts">
import CompanyRetailersView from '@/views/CompanyRetailersView.vue'
import { adminRetailersSource } from '../../lib/reportSources'

// The company group's Retailers page in the console (2026-12-02): the
// heads' screen with the console's data source.
</script>

<template>
  <CompanyRetailersView :source="adminRetailersSource" />
</template>
