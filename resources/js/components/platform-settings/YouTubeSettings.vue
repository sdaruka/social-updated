<template>
  <div>
    <v-text-field
      v-model="modelValue.title"
      label="Video Title *"
      variant="outlined"
      color="primary"
      bg-color="rgba(0,0,0,0.2)"
      class="mb-4 premium-input"
      :rules="[v => !!v || 'Title is required for YouTube']"
    ></v-text-field>
    <v-textarea
      v-model="modelValue.description"
      label="Video Description"
      variant="outlined"
      rows="4"
      color="primary"
      bg-color="rgba(0,0,0,0.2)"
      class="premium-input"
    ></v-textarea>
    <v-select
      v-model="modelValue.visibility"
      :items="['public', 'unlisted', 'private']"
      label="Visibility"
      variant="outlined"
      color="primary"
      class="mt-4 premium-input"
      bg-color="rgba(0,0,0,0.2)"
    ></v-select>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  modelValue: {
    type: Object,
    required: true,
    default: () => ({
      title: '',
      description: '',
      visibility: 'public'
    })
  }
});

const emit = defineEmits(['update:modelValue']);
</script>
