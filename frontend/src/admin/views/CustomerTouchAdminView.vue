<script setup lang="ts">
import CustomerTouchView from '@/views/CustomerTouchView.vue'
import { createCustomerTouchApi } from '@/lib/customerTouchApi'
import { adminApiWithSpecialPassword } from '../lib/adminApi'
import { customerTouchApi } from '../lib/resources'

// Customer Touch in the admin console (2026-11-24): the heads' screen on the
// console's client (POST/PUT/DELETE /admin/customer-touch, audit-logged).

const removeWithSpecialPassword = (id: number, specialPassword: string) =>
  createCustomerTouchApi(adminApiWithSpecialPassword(specialPassword)).remove(id)
</script>

<template>
  <CustomerTouchView :api="customerTouchApi" :remove-with-special-password="removeWithSpecialPassword" />
</template>
