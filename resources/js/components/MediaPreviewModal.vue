<template>
  <v-dialog v-model="dialog" max-width="900" class="media-preview-modal">
    <v-card class="rounded-xl overflow-hidden glass-card">
      <!-- Toolbar -->
      <v-toolbar color="transparent" density="compact" class="px-2 border-bottom border-opacity-10">
        <v-toolbar-title class="text-subtitle-1 font-weight-bold text-white text-truncate" style="max-width: 300px">
          {{ media?.filename }}
        </v-toolbar-title>
        <v-spacer></v-spacer>
        <v-btn icon="mdi-download" variant="text" color="white" :href="media?.url" download target="_blank"></v-btn>
        <v-btn icon="mdi-close" variant="text" color="white" @click="dialog = false"></v-btn>
      </v-toolbar>

      <v-card-text class="pa-0 bg-black d-flex align-center justify-center" style="min-height: 400px; max-height: 80vh;">
        
        <!-- Image Preview -->
        <v-img
          v-if="media?.type !== 'video'"
          :src="media?.url"
          max-height="80vh"
          contain
          class="preview-image"
        >
            <template v-slot:placeholder>
                <div class="d-flex align-center justify-center fill-height">
                    <v-progress-circular indeterminate color="white opacity-10"></v-progress-circular>
                </div>
            </template>
        </v-img>

        <!-- Video Preview -->
        <video
          v-else
          :src="media?.url"
          controls
          autoplay
          class="w-100 h-100"
          style="max-height: 80vh;"
        >
          Your browser does not support the video tag.
        </video>
      </v-card-text>

      <!-- Footer / Metadata -->
      <v-card-actions class="bg-surface-darken-1 pa-4 border-top border-opacity-10">
        <v-row dense class="w-100">
           <v-col cols="6" md="3">
              <div class="text-caption text-grey">Type</div>
              <div class="text-body-2 font-weight-bold text-white">{{ media?.type?.toUpperCase() || 'IMAGE' }}</div>
           </v-col>
           <v-col cols="6" md="3">
              <div class="text-caption text-grey">Size</div>
              <div class="text-body-2 font-weight-bold text-white">{{ formatSize(media?.size) }}</div>
           </v-col>
           <v-col cols="6" md="3">
              <div class="text-caption text-grey">Uploaded</div>
              <div class="text-body-2 font-weight-bold text-white">{{ formatDate(media?.created_at) }}</div>
           </v-col>
            <v-col cols="6" md="3">
              <div class="text-caption text-grey">Dimensions</div>
               <!-- Placeholder for dimensions if available in metadata -->
              <div class="text-body-2 font-weight-bold text-white">-</div>
           </v-col>
        </v-row>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed } from 'vue'
import dayjs from 'dayjs'

const props = defineProps({
  modelValue: Boolean,
  media: Object
})

const emit = defineEmits(['update:modelValue'])

const dialog = computed({
  get: () => props.modelValue,
  set: (value) => emit('update:modelValue', value)
})

const formatSize = (bytes) => {
  if (bytes === 0) return '0 B'
  const k = 1024
  const sizes = ['B', 'KB', 'MB', 'GB']
  const i = Math.floor(Math.log(bytes) / Math.log(k))
  return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i]
}

const formatDate = (date) => dayjs(date).format('MMM D, YYYY h:mm A')
</script>

<style scoped>
.glass-card {
    background: rgba(20, 20, 20, 0.95);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255, 255, 255, 0.1);
}
.bg-surface-darken-1 {
    background: rgba(0, 0, 0, 0.3);
}
.preview-image {
    max-width: 100%;
}
</style>
