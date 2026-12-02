<script setup lang="ts">
import CompanyCompletedHistoryView from '@/views/CompanyCompletedHistoryView.vue'
import { adminCompleteHistorySource } from '../../lib/reportSources'

// The Completed History Report in the console (2026-12-02): the heads'
// screen with the console's data source, every user's records.
</script>

<template>
  <CompanyCompletedHistoryView :source="adminCompleteHistorySource" />
</template>
