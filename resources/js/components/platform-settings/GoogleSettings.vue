<template>
  <div>
    <v-textarea
      v-model="modelValue.content"
      label="Google Business Update"
      placeholder="Share news, events, or offers..."
      variant="outlined"
      rows="4"
      color="primary"
      bg-color="rgba(0,0,0,0.2)"
      class="premium-input"
      hint="Updates will be posted to your Business Profile feed"
      persistent-hint
    ></v-textarea>
    
    <!-- Future: Add Event/Offer specific fields like start/end date, coupon code, link -->
    <v-alert
      type="info"
      variant="tonal"
      density="compact"
      class="mt-4"
    >
      Links in your update will be clickable.
    </v-alert>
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
