<script setup lang="ts">
import CompanyCustomerFitemView from '@/views/CompanyCustomerFitemView.vue'
import { adminCustomerFitemSource } from '../../lib/reportSources'

// Customer FITEM in the console (2026-12-10): the heads' screen with the
// console's data source.
</script>

<template>
  <CompanyCustomerFitemView :source="adminCustomerFitemSource" />
</template>
