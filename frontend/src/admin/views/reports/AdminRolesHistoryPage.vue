<script setup lang="ts">
import RolesHistoryView from '@/views/RolesHistoryView.vue'
import { adminRolesHistorySource } from '../../lib/reportSources'

// Roles History in the console (2026-12-01): the heads' screen with the
// console's data source, every user's balance.
</script>

<template>
  <RolesHistoryView :source="adminRolesHistorySource" />
</template>
