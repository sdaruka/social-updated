<template>
  <div class="live-chat-panel d-flex flex-column border-s bg-surface-variant" style="width: 350px; min-width: 350px;">
    <!-- Header -->
    <div class="pa-3 border-b d-flex align-items-center justify-content-between">
      <h6 class="text-h6 font-weight-bold ma-0">
        <v-icon color="primary" class="mr-2">mdi-chat-processing</v-icon>
        Live Comments
      </h6>
      <v-chip size="x-small" color="success" variant="flat">ONLINE</v-chip>
    </div>

    <!-- Messages Area -->
    <div ref="messagesContainer" class="flex-grow-1 overflow-auto pa-3">
      <div v-if="liveStore.chatMessages.length === 0" class="h-100 d-flex flex-column align-items-center justify-center text-center opacity-50">
        <v-icon size="48" color="grey">mdi-chat-question</v-icon>
        <p class="text-caption text-grey mt-2">
          Comments will appear here<br>once you go live
        </p>
      </div>

      <div
        v-for="(msg, index) in liveStore.chatMessages"
        :key="index"
        class="chat-message pa-2 border-b"
      >
        <div class="d-flex gap-2">
          <v-avatar size="32">
            <v-img
              :src="msg.authorDetails?.profileImageUrl || '/images/default-avatar.png'"
              :alt="msg.authorDetails?.displayName"
            ></v-img>
          </v-avatar>
          <div class="flex-grow-1">
            <div class="text-body-2 font-weight-bold">
              {{ msg.authorDetails?.displayName || 'Unknown' }}
            </div>
            <div class="text-caption text-grey">
              {{ msg.snippet?.displayMessage || '' }}
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Input Area -->
    <div class="pa-3 border-t bg-surface">
      <div class="d-flex gap-2">
        <v-text-field
          v-model="replyMessage"
          density="compact"
          variant="outlined"
          placeholder="Type a reply..."
          hide-details
          @keypress.enter="sendMessage"
        ></v-text-field>
        <v-btn
          icon
          color="primary"
          :disabled="!replyMessage.trim()"
          :loading="sending"
          @click="sendMessage"
        >
          <v-icon>mdi-send</v-icon>
        </v-btn>
      </div>
      <small class="text-caption text-grey d-block text-center mt-2 opacity-50">
        YouTube Live Chat
      </small>
    </div>
  </div>
</template>

<script setup>
import { ref, watch, nextTick } from 'vue'
import { useLiveStore } from '@/stores/useLiveStore'

const liveStore = useLiveStore()

const replyMessage = ref('')
const sending = ref(false)
const messagesContainer = ref(null)

const sendMessage = async () => {
  if (!replyMessage.value.trim()) return

  sending.value = true
  try {
    await liveStore.sendChatMessage(replyMessage.value)
    replyMessage.value = ''
  } catch (error) {
    alert(error.response?.data?.error || 'Failed to send message')
  } finally {
    sending.value = false
  }
}

// Auto-scroll to bottom when new messages arrive
watch(() => liveStore.chatMessages.length, async () => {
  await nextTick()
  if (messagesContainer.value) {
    messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight
  }
})
</script>

<style scoped>
.live-chat-panel {
  height: 100%;
}

.chat-message {
  transition: background 0.2s;
}

.chat-message:hover {
  background: rgba(var(--v-theme-primary), 0.05);
}
</style>
