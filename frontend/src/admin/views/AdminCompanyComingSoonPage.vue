<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import CompanyPageGate from '@/components/company/CompanyPageGate.vue'
import ComingSoonView from '@/views/ComingSoonView.vue'
import { createCompanyPasswordApi } from '@/lib/companyPassword'
import { adminApi } from '../lib/adminApi'

// A company group page not built yet, in the console (2026-12-02): the
// admin's special password each time it opens. Keyed by the route, so
// moving from one company page to another asks again.
const route = useRoute()
const title = computed(() => String(route.meta.title ?? 'Coming soon'))
const { verify } = createCompanyPasswordApi(adminApi)
</script>

<template>
  <CompanyPageGate :key="route.fullPath" :title="title" :is-console="true" :verify="verify">
    <ComingSoonView />
  </CompanyPageGate>
</template>
