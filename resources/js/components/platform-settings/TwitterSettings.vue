<template>
  <div>
    <v-textarea
      v-model="modelValue.content"
      label="X (Twitter) Post"
      placeholder="What's happening?"
      variant="outlined"
      rows="3"
      color="primary"
      bg-color="rgba(0,0,0,0.2)"
      class="premium-input"
      counter="280"
      :rules="[v => v.length <= 280 || 'Max 280 characters']"
    ></v-textarea>
    
    <div class="d-flex align-center gap-2 mt-2">
        <v-alert
          v-if="modelValue.content.length > 280"
          type="error"
          density="compact"
          variant="tonal"
          class="flex-grow-1"
        >
          Post is too long for X (Twitter).
        </v-alert>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  modelValue: {
    type: Object,
    required: true,
    default: () => ({
      content: ''
    })
  }
});

const emit = defineEmits(['update:modelValue']);
</script>
