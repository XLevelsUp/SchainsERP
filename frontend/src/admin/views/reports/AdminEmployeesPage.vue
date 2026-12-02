<script setup lang="ts">
import CompanyEmployeesView from '@/views/CompanyEmployeesView.vue'
import { adminEmployeesSource } from '../../lib/reportSources'

// The company group's Employees page in the console (2026-12-02): the
// heads' screen with the console's data source.
</script>

<template>
  <CompanyEmployeesView :source="adminEmployeesSource" />
</template>
