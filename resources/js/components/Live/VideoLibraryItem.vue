<template>
  <div 
    class="video-item d-flex align-items-center pa-1 mb-1 rounded position-relative"
    :class="{ 'selected': selected }"
    @click="$emit('preview', video)"
  >
    <div class="position-relative me-2" style="width: 40px; min-width: 40px;">
      <!-- Checkbox Overlay -->
      <v-checkbox
        :model-value="selected"
        density="compact"
        hide-details
        class="video-checkbox position-absolute top-0 start-0 ma-0"
        style="z-index: 10; transform: scale(0.8);"
        @click.stop
        @update:model-value="$emit('toggle')"
      ></v-checkbox>
      
      <div class="ratio ratio-1x1 bg-black rounded overflow-hidden">
        <video :src="video.url + '#t=1.0'" preload="metadata" muted style="height: 40px; object-fit: cover;"></video>
      </div>
    </div>
    
    <div class="flex-grow-1 min-w-0 pt-0">
      <div class="text-caption font-weight-bold mb-0 text-truncate" style="line-height: 1.2; font-size: 0.75rem !important;">
        {{ video.filename }}
      </div>
      <div class="d-flex align-items-center gap-1 mt-0">
        <v-chip size="x-small" density="compact" variant="outlined" color="grey" class="px-1" style="height: 16px; font-size: 9px;">MP4</v-chip>
        <small class="text-grey text-truncate" style="font-size: 9px;">
          {{ formatDate(video.created_at) }}
        </small>
      </div>
    </div>
  </div>
</template>

<script setup>
import { defineProps, defineEmits } from 'vue'

defineProps({
  video: {
    type: Object,
    required: true
  },
  selected: {
    type: Boolean,
    default: false
  }
})

defineEmits(['toggle', 'preview'])

const formatDate = (date) => {
  if (!date) return ''
  const d = new Date(date)
  const now = new Date()
  const diff = now - d
  const days = Math.floor(diff / (1000 * 60 * 60 * 24))
  
  if (days === 0) return 'Today'
  if (days === 1) return 'Yesterday'
  if (days < 7) return `${days}d ago`
  if (days < 30) return `${Math.floor(days / 7)}w ago`
  return `${Math.floor(days / 30)}mo ago`
}
</script>

<style scoped>
.video-item {
  transition: all 0.2s;
  border-left: 3px solid transparent;
  cursor: pointer;
}

.video-item:hover {
  background: rgba(var(--v-theme-primary), 0.1);
}

.video-item.selected {
  background: rgba(var(--v-theme-primary), 0.15);
  border-left-color: rgb(var(--v-theme-primary));
}

.video-checkbox {
  width: 18px;
  height: 18px;
}
</style>
