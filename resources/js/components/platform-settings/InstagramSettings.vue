<template>
  <div>
    <v-textarea
      v-model="modelValue.content"
      label="Instagram Caption Override"
      placeholder="Write a specific caption for Instagram..."
      variant="outlined"
      rows="4"
      color="primary"
      bg-color="rgba(0,0,0,0.2)"
      class="premium-input"
      hint="Leave empty to use main caption"
      persistent-hint
    ></v-textarea>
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
