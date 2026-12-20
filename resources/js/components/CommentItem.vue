<template>
  <div class="comment-item">
    <!-- Main Comment -->
    <div class="d-flex align-start mb-4">
      <v-avatar size="40" class="mr-3">
        <v-img :src="comment.author_avatar || '/images/default-avatar.png'" alt="Author Avatar"></v-img>
      </v-avatar>
      
      <div class="flex-grow-1">
        <!-- Header -->
        <div class="d-flex align-center justify-space-between mb-1">
          <div>
            <span class="font-weight-bold mr-2">{{ comment.author_name }}</span>
            <span class="text-caption text-grey">via {{ comment.platform }} &bull; {{ formatDate(comment.published_at) }}</span>
          </div>
          
          <!-- Actions -->
          <div class="d-flex">
            <v-btn size="small" variant="text" icon="mdi-reply" @click="showReplyForm = !showReplyForm" title="Reply"></v-btn>
            <v-menu v-if="comment.platform === 'youtube'">
              <template v-slot:activator="{ props }">
                <v-btn size="small" variant="text" icon="mdi-dots-vertical" v-bind="props"></v-btn>
              </template>
              <v-list>
                <v-list-item @click="$emit('delete', comment)" class="text-error">
                  <template v-slot:prepend>
                    <v-icon icon="mdi-delete"></v-icon>
                  </template>
                  <v-list-item-title>Delete</v-list-item-title>
                </v-list-item>
              </v-list>
            </v-menu>
          </div>
        </div>

        <!-- Content -->
        <div class="v-card v-card--flat bg-grey-lighten-4 pa-3 rounded-lg mb-2">
            <div class="text-body-2" style="white-space: pre-wrap;">{{ comment.content }}</div>
        </div>
        
        <!-- Context (Which post is this?) -->
        <div v-if="comment.post" class="d-flex align-center mt-2 pa-2 bg-grey-lighten-5 rounded border-sm">
            <v-img 
                 v-if="comment.post.thumbnail_url" 
                 :src="comment.post.thumbnail_url" 
                 width="40" 
                 height="40" 
                 cover 
                 class="rounded mr-2"
            ></v-img>
            <div class="text-caption text-truncate" style="max-width: 300px;">
                Reference: <strong>{{ comment.post.title || 'Untitled Post' }}</strong>
            </div>
        </div>

        <!-- Reply Form -->
        <v-expand-transition>
          <div v-if="showReplyForm" class="mt-3 ml-2 pl-3 border-s-lg border-primary">
            <v-textarea
              v-model="replyText"
              label="Write a reply..."
              rows="2"
              variant="outlined"
              hide-details="auto"
              class="mb-2"
              auto-grow
            ></v-textarea>
            
            <div class="d-flex justify-space-between align-center">
              <v-btn 
                size="small" 
                variant="tonal" 
                color="purple" 
                prepend-icon="mdi-robot" 
                @click="generateAiReply"
                :loading="aiLoading"
              >
                AI Reply
              </v-btn>
              
              <div>
                <v-btn size="small" variant="text" class="mr-2" @click="showReplyForm = false">Cancel</v-btn>
                <v-btn 
                  size="small" 
                  color="primary" 
                  @click="submitReply" 
                  :loading="replying"
                  :disabled="!replyText.trim()"
                >
                  Send Reply
                </v-btn>
              </div>
            </div>
          </div>
        </v-expand-transition>

        <!-- Nested Replies -->
        <div v-if="comment.all_replies && comment.all_replies.length" class="mt-4 pl-4 border-s">
             <comment-item 
                v-for="reply in comment.all_replies" 
                :key="reply.id" 
                :comment="reply"
                @reply="$emit('reply', $event)" 
             ></comment-item>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import dayjs from 'dayjs';
import relativeTime from 'dayjs/plugin/relativeTime';
import apiClient from '@/api';

dayjs.extend(relativeTime);

const props = defineProps({
  comment: {
    type: Object,
    required: true
  }
});

const emit = defineEmits(['reply', 'delete']);

const showReplyForm = ref(false);
const replyText = ref('');
const replying = ref(false);
const aiLoading = ref(false);

const formatDate = (date) => {
  return dayjs(date).fromNow();
};

const submitReply = async () => {
    if (!replyText.value.trim()) return;
    
    replying.value = true;
    try {
        await apiClient.post(`/inbox/${props.comment.id}/reply`, {
            content: replyText.value
        });
        
        emit('reply', { 
            commentId: props.comment.id, 
            text: replyText.value,
            // Optimistic update handled by parent usually, but we could emit success
        });
        
        replyText.value = '';
        showReplyForm.value = false;
        // Ideally prompt parent to refresh or push new reply to list
        window.dispatchEvent(new CustomEvent('snackbar-success', { detail: 'Reply sent!' }));
    } catch (error) {
        console.error('Reply failed:', error);
        window.dispatchEvent(new CustomEvent('snackbar-error', { detail: 'Failed to send reply.' }));
    } finally {
        replying.value = false;
    }
};

const generateAiReply = async () => {
    aiLoading.value = true;
    try {
        const response = await apiClient.post('/inbox/ai-reply', {
            content: props.comment.content,
            platform: props.comment.platform
        });
        replyText.value = response.data.reply;
    } catch (error) {
        window.dispatchEvent(new CustomEvent('snackbar-error', { detail: 'AI generation failed.' }));
    } finally {
        aiLoading.value = false;
    }
};
</script>

<style scoped>
.comment-item {
    transition: background-color 0.2s;
}
</style>
