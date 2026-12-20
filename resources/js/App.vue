<template>
  <v-app>
    <router-view></router-view>
  </v-app>
</template>

<script setup>
import { useEscapeKey } from '@/composables/useEscapeKey';
import { useRouter } from 'vue-router';

// Global ESC handler
const router = useRouter();

useEscapeKey(() => {
  // If there are specific global windows or overlays to close, do it here.
  // For now, we provide a hook for future global needs.
});
</script>

<style>
/* Global SPA Styles */
body {
  margin: 0;
  padding: 0;
  overflow-x: hidden;
}
</style>
