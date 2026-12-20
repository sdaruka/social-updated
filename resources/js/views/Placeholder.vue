<template>
  <v-container fluid class="fill-height d-flex flex-column align-center justify-center">
    <v-icon size="64" color="primary" class="mb-4">mdi-clock-outline</v-icon>
    <h2 class="text-h4 font-weight-bold text-white mb-2">Coming Soon</h2>
    <p class="text-subtitle-1 text-white opacity-60">
      We are currently working hard to bring the <strong>{{ title }}</strong> feature to life.
    </p>
    <v-btn color="primary" class="mt-6 px-8" rounded="pill" to="/dashboard">
      Back to Dashboard
    </v-btn>
  </v-container>
</template>

<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';

const route = useRoute();
const title = computed(() => route.meta.title || 'this feature');
</script>
