<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import CustomerTouchView from '@/views/CustomerTouchView.vue'
import { createCustomerTouchApi } from '@/lib/customerTouchApi'
import { adminApiWithSpecialPassword } from '../lib/adminApi'
import { customerTouchApi } from '../lib/resources'

// Customer Touch in the admin console (2026-11-24): the heads' screen on the
// console's client (POST/PUT/DELETE /admin/customer-touch, audit-logged).

const removeWithSpecialPassword = (id: number, specialPassword: string) =>
  createCustomerTouchApi(adminApiWithSpecialPassword(specialPassword)).remove(id)

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <CustomerTouchView :api="customerTouchApi" :remove-with-special-password="removeWithSpecialPassword" />
</template>
