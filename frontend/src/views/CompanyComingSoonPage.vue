<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import CompanyPageGate from '@/components/company/CompanyPageGate.vue'
import ComingSoonView from '@/views/ComingSoonView.vue'
import { companyPasswordApi } from '@/lib/companyPassword'

// A company group page not built yet, in the app (2026-12-02): an admin's
// special password each time it opens. Keyed by the route, so moving from
// one company page to another asks again.
const route = useRoute()
const title = computed(() => String(route.meta.title ?? 'Coming soon'))
</script>

<template>
  <CompanyPageGate :key="route.fullPath" :title="title" :is-console="false" :verify="companyPasswordApi.verify">
    <ComingSoonView />
  </CompanyPageGate>
</template>
