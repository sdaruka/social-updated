<template>
  <div class="d-flex bg-background elevation-2 rounded-lg my-1 mx-4" style="height: calc(100vh - 160px); max-height: calc(100vh - 160px); width: calc(100% - 32px); overflow: hidden !important;">
    
    <!-- LEFT PANE: Conversation List -->
    <div 
        :class="[
            'd-flex flex-column border-r h-100 bg-surface',
            mobile && activeConversation ? 'd-none' : 'd-flex w-100',
            !mobile ? 'w-33' : ''
        ]"
        style="min-width: 320px; max-width: 400px;"
    >
      <!-- Header / Search -->
      <div class="pa-3 border-b">
        <div class="d-flex align-center gap-2">
            <v-text-field
                v-model="searchQuery"
                prepend-inner-icon="mdi-magnify"
                placeholder="Search..."
                variant="outlined"
                density="compact"
                hide-details
                bg-color="grey-lighten-5"
                rounded="lg"
                class="flex-grow-1"
                @update:model-value="handleSearch"
            ></v-text-field>
            
            <v-tooltip text="Sync Conversations" location="bottom">
                <template v-slot:activator="{ props }">
                    <v-btn 
                        v-bind="props"
                        icon="mdi-sync" 
                        size="small" 
                        variant="tonal" 
                        color="primary" 
                        :loading="syncing"
                        @click="chatStore.syncConversations()"
                    ></v-btn>
                </template>
            </v-tooltip>

            <v-tooltip :text="showArchived ? 'View Active' : 'View Archived'" location="bottom">
                <template v-slot:activator="{ props }">
                    <v-btn 
                        v-bind="props"
                        :icon="showArchived ? 'mdi-archive' : 'mdi-archive-outline'" 
                        size="small" 
                        variant="tonal" 
                        :color="showArchived ? 'amber-darken-2' : 'grey-darken-1'"
                        @click="chatStore.toggleShowArchived()"
                    ></v-btn>
                </template>
            </v-tooltip>

            <v-menu location="bottom end" :close-on-content-click="true">
                <template v-slot:activator="{ props: menu }">
                    <v-tooltip text="Filter by Platform" location="bottom">
                        <template v-slot:activator="{ props: tooltip }">
                            <v-btn 
                                v-bind="mergeProps(menu, tooltip)"
                                :icon="filters.platform ? 'mdi-filter' : 'mdi-filter-outline'"
                                size="small" 
                                variant="tonal" 
                                :color="filters.platform ? 'success' : 'grey-darken-1'"
                            ></v-btn>
                        </template>
                    </v-tooltip>
                </template>
                <v-list density="compact" min-width="150" rounded="lg">
                    <v-list-item 
                        title="All Platforms" 
                        prepend-icon="mdi-apps"
                        :active="!filters.platform"
                        @click="chatStore.setFilter('platform', null)"
                    ></v-list-item>
                    <v-divider class="my-1"></v-divider>
                    <v-list-item 
                        v-for="platform in ['facebook', 'instagram', 'youtube', 'tiktok', 'linkedin']" 
                        :key="platform"
                        :title="platform.charAt(0).toUpperCase() + platform.slice(1)"
                        :prepend-icon="'mdi-' + platform"
                        :active="filters.platform === platform"
                        @click="chatStore.setFilter('platform', platform)"
                    ></v-list-item>
                </v-list>
            </v-menu>
        </div>
      </div>

      <!-- List -->
      <div class="flex-grow-1 overflow-y-auto px-2 py-2">
        <div v-if="loading && page === 1" class="d-flex justify-center mt-4">
            <v-progress-circular indeterminate color="primary"></v-progress-circular>
        </div>
        
        <div v-else-if="conversations.length === 0" class="text-center mt-8 text-grey">
            <v-icon size="48" class="mb-2">mdi-chat-processing-outline</v-icon>
            <div>No conversations found</div>
        </div>

        <v-list v-else bg-color="transparent">
           <ConversationItem
             v-for="conv in conversations"
             :key="conv.id"
             :conversation="conv"
             :is-active="activeConversation?.id === conv.id"
             @click="selectConversation(conv.id)"
             @contextmenu="onContextMenu($event, conv)"
           />
        </v-list>
      </div>
    </div>

    <!-- RIGHT PANE: Chat Window -->
    <div 
        :class="[
            'flex-grow-1 h-100 bg-white overflow-hidden', 
            mobile && !activeConversation ? 'd-none' : 'd-flex flex-column'
        ]"
    >
        <div v-if="!activeConversation" class="d-flex flex-column align-center justify-center h-100 text-grey">
            <v-icon size="64" class="mb-4 text-grey-lighten-2">mdi-forum</v-icon>
            <div class="text-h6">Select a conversation</div>
            <div class="text-body-2">Choose a chat from the left to start messaging</div>
        </div>

        <ChatWindow 
            v-else
            :conversation="activeConversation"
            :messages="messages"
            :loading="loadingMessages"
            :sending="sending"
            @sendMessage="sendMessage"
            @back="activeConversation = null"
        />
    </div>

  </div>

  <!-- Hidden Anchor for Context Menu -->
  <div 
    ref="menuAnchor"
    :style="{
        position: 'fixed',
        left: contextMenu.x + 'px',
        top: contextMenu.y + 'px',
        width: '1px',
        height: '1px',
        pointerEvents: 'none',
        zIndex: -1
    }"
  ></div>

  <!-- Conversation Context Menu -->
  <v-menu
    v-model="contextMenu.show"
    :activator="menuAnchor"
    location="bottom start"
    offset="5"
    rounded="lg"
  >
    <v-list density="compact" min-width="150">
      <v-list-item 
        prepend-icon="mdi-chat" 
        title="Open Chat" 
        @click="selectConversation(contextMenu.id)"
      ></v-list-item>
      <v-list-item 
        :prepend-icon="contextMenu.isArchived ? 'mdi-archive-arrow-up' : 'mdi-archive'" 
        :title="contextMenu.isArchived ? 'Unarchive' : 'Archive'" 
        @click="chatStore.toggleArchive(contextMenu.id)"
      ></v-list-item>
      <v-list-item 
        prepend-icon="mdi-sync" 
        title="Refresh" 
        @click="chatStore.fetchMessages(contextMenu.id)"
      ></v-list-item>
      <v-divider></v-divider>
      <v-list-item 
        prepend-icon="mdi-delete" 
        title="Delete" 
        color="error"
        @click="deleteConversation(contextMenu.id)"
      ></v-list-item>
    </v-list>
  </v-menu>
</template>

<script setup>
import { ref, reactive, nextTick, computed, onMounted, watch, mergeProps } from 'vue'
import { useDisplay } from 'vuetify'
import { storeToRefs } from 'pinia'
import { useChatStore } from '@/stores/useChatStore'
import ConversationItem from '@/components/Chat/ConversationItem.vue'
import ChatWindow from '@/components/Chat/ChatWindow.vue'

const { mobile } = useDisplay()
const chatStore = useChatStore()
const { conversations, activeConversation, messages, loading, sending, showArchived, syncing, filters } = storeToRefs(chatStore)

const searchQuery = ref('')
const loadingMessages = ref(false)
const page = ref(1)

const menuAnchor = ref(null)
const contextMenu = reactive({
    show: false,
    x: 0,
    y: 0,
    id: null,
    isArchived: false
})

const onContextMenu = (e, conversation) => {
    e.preventDefault()
    contextMenu.show = false
    
    contextMenu.x = e.clientX
    contextMenu.y = e.clientY

    nextTick(() => {
        contextMenu.id = conversation.id
        contextMenu.isArchived = conversation.is_archived
        contextMenu.show = true
    })
}

const deleteConversation = (id) => {
    if (confirm('Are you sure you want to delete this conversation localy? This will not delete messages on the platform.')) {
        chatStore.conversations = chatStore.conversations.filter(c => c.id !== id)
        if (activeConversation.value?.id === id) {
            chatStore.activeConversation = null
        }
    }
}

onMounted(() => {
    chatStore.fetchConversations()
    
    // Listen for Real-time events (if Echo is available globally)
    // Note: In a real app, you'd set this up in the Store or a Composable to avoid duplication
    if (window.Echo) {
        // We need to listen to private-chat.{id} for each conversation...
        // This scaling strategy is tricky. Usually we listen to a user-specific channel for new message notifications
        // e.g. App.Models.User.{id} -> MessageReceived event
    }
})

const handleSearch = (query) => {
    chatStore.searchConversations(query)
}

const selectConversation = async (id) => {
    loadingMessages.value = true
    await chatStore.selectConversation(id)
    loadingMessages.value = false
}

const sendMessage = async (formData) => {
    await chatStore.sendMessage(formData)
}

</script>

<style scoped>
/* Custom Scrollbar for Conversation List */
.overflow-y-auto::-webkit-scrollbar {
  width: 4px;
}
.overflow-y-auto::-webkit-scrollbar-track {
  background: transparent;
}
.overflow-y-auto::-webkit-scrollbar-thumb {
  background-color: rgba(0, 0, 0, 0.1);
  border-radius: 2px;
}
.overflow-y-auto {
  scrollbar-width: thin;
  scrollbar-color: rgba(0, 0, 0, 0.1) transparent;
}
</style>
