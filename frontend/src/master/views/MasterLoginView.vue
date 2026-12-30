<script setup lang="ts">
import SignInCard from '@/components/auth/SignInCard.vue'
import { useMasterAuthStore } from '../stores/masterAuth'

const masterAuth = useMasterAuthStore()
</script>

<template>
  <SignInCard
    variant="master"
    title="Master console"
    description="For the team that runs the system: companies and their admins."
    :sign-in="masterAuth.login"
    home-path="/master"
    redirect-scope="/master"
  />
</template>
