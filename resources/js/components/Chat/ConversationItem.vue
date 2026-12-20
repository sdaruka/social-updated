<template>
  <v-list-item
    :value="conversation"
    :active="isActive"
    @click="$emit('click')"
    @contextmenu.prevent="$emit('contextmenu', $event)"
    @touchstart="startLongPress"
    @touchend="cancelLongPress"
    @touchmove="cancelLongPress"
    class="mb-1 rounded-lg"
    color="primary"
  >
    <template v-slot:prepend>
      <v-badge
        :content="conversation.unread_count"
        :model-value="conversation.unread_count > 0"
        color="error"
        offset-x="8"
        offset-y="8"
        size="small"
      >
        <v-avatar size="36">
          <v-img 
            :src="conversation.participant_avatar || '/images/default-avatar.png'" 
            cover
          ></v-img>
        </v-avatar>
      </v-badge>
    </template>

    <v-list-item-title class="font-weight-bold text-body-2" style="font-size: 0.8rem !important;">
      {{ conversation.participant_name || 'Unknown User' }}
    </v-list-item-title>

    <v-list-item-subtitle class="d-flex align-center mt-0">
      <v-icon 
        v-if="conversation.last_message?.is_from_me" 
        size="12" 
        class="mr-1"
        color="grey"
      >
        mdi-reply
      </v-icon>
      
      <span class="text-truncate text-caption" style="font-size: 0.7rem !important;">
        {{ getMessagePreview(conversation.last_message) }}
      </span>
    </v-list-item-subtitle>

    <template v-slot:append>
      <div class="d-flex flex-column align-end">
        <span class="text-caption text-grey mb-0" style="font-size: 0.65rem !important;">
          {{ formatTime(conversation.last_message_at) }}
        </span>
        <v-icon size="14" :color="getPlatformColor(conversation.platform)">
          mdi-{{ conversation.platform }}
        </v-icon>
      </div>
    </template>
  </v-list-item>
</template>

<script setup>
import { computed } from 'vue'
import { formatDistanceToNow } from 'date-fns'

const props = defineProps({
  conversation: {
    type: Object,
    required: true
  },
  isActive: Boolean
})

const emit = defineEmits(['click', 'contextmenu'])

let longPressTimer = null
const startLongPress = (e) => {
    longPressTimer = setTimeout(() => {
        const touch = e.touches[0]
        const mockEvent = {
            clientX: touch.clientX,
            clientY: touch.clientY,
            preventDefault: () => {}
        }
        emit('contextmenu', mockEvent)
    }, 600) // 600ms long press
}

const cancelLongPress = () => {
    if (longPressTimer) {
        clearTimeout(longPressTimer)
        longPressTimer = null
    }
}

const getMessagePreview = (message) => {
  if (!message) return 'No messages yet'
  if (message.content) return message.content
  if (message.attachment_type === 'image') return 'Sent an image'
  if (message.attachment_type === 'video') return 'Sent a video'
  if (message.attachment_type === 'audio') return 'Sent an audio clip'
  return 'Sent an attachment'
}

const formatTime = (time) => {
  if (!time) return ''
  return formatDistanceToNow(new Date(time), { addSuffix: true })
        .replace('about ', '')
        .replace('less than a minute ago', 'just now')
}

const getPlatformColor = (platform) => {
    switch (platform) {
        case 'facebook': return '#1877F2' // Facebook Blue
        case 'instagram': return '#E1306C' // Instagram Gradient/Pink
        case 'youtube': return '#FF0000' // YouTube Red
        case 'tiktok': return '#ff0050' // TikTok Red Accent (visible on dark)
        case 'linkedin': return '#0A66C2' // LinkedIn Blue
        default: return 'grey'
    }
}
</script>
