<template>
  <div class="d-flex flex-column bg-grey-lighten-4 dark:bg-grey-900 message-window h-100" style="position: relative; overflow: hidden;">
    
    <!-- HEADER -->
    <v-toolbar color="surface" density="compact" height="48" class="border-b px-2 elevation-1 flex-shrink-0" style="z-index: 10;">
      <v-btn icon="mdi-arrow-left" variant="text" size="small" class="d-md-none mr-1" @click="$emit('back')"></v-btn>
      
      <v-avatar size="32" class="mr-2 border cursor-pointer" @click="showContactSidebar = true">
        <v-img :src="conversation?.participant_avatar || '/images/default-avatar.png'" cover></v-img>
      </v-avatar>
      
      <div class="d-flex flex-column cursor-pointer" style="line-height: 1.1;" @click="showContactSidebar = true">
        <span class="text-caption font-weight-bold text-high-emphasis">{{ conversation?.participant_name }}</span>
        <div class="d-flex align-center">
            <v-icon size="10" :color="getPlatformColor(conversation?.platform)" class="mr-1">mdi-{{ conversation?.platform }}</v-icon>
            <span class="text-caption text-medium-emphasis" style="font-size: 0.65rem;">{{ conversation?.platform }}</span>
        </div>
      </div>
      
      <v-spacer></v-spacer>
      
      <v-tooltip :text="conversation?.is_archived ? 'Unarchive' : 'Archive'" location="bottom">
        <template v-slot:activator="{ props }">
            <v-btn 
                v-bind="props"
                :icon="conversation?.is_archived ? 'mdi-archive-arrow-up' : 'mdi-archive-outline'" 
                variant="text" 
                size="small" 
                color="medium-emphasis"
                @click="chatStore.toggleArchive(conversation.id)"
            ></v-btn>
        </template>
      </v-tooltip>
      <v-btn icon="mdi-magnify" variant="text" size="small" :color="showSearch ? 'primary' : 'grey-darken-1'" @click="toggleSearch"></v-btn>
      <v-btn icon="mdi-phone" variant="text" size="small" color="grey-darken-1" @click="chatStore.openPreCall()"></v-btn>
      <v-btn icon="mdi-video" variant="text" size="small" color="grey-darken-1" @click="initiateCall('video')"></v-btn>
      <v-btn icon="mdi-information-outline" variant="text" size="small" color="grey-darken-1" @click="showContactSidebar = true"></v-btn>
    </v-toolbar>

    <!-- SEARCH BAR -->
    <v-expand-transition>
        <div v-if="showSearch" class="bg-surface border-b px-4 py-2 flex-shrink-0" style="z-index: 9;">
            <v-text-field
                v-model="chatSearchQuery"
                placeholder="Search in conversation..."
                variant="solo"
                density="compact"
                hide-details
                prepend-inner-icon="mdi-magnify"
                clearable
                autofocus
                rounded="lg"
                class="chat-search-field"
                @click:clear="chatSearchQuery = ''"
            >
                <template v-slot:append-inner>
                    <span v-if="chatSearchQuery" class="text-caption text-grey mr-2">
                        {{ filteredMessagesCount }} matches
                    </span>
                </template>
            </v-text-field>
        </div>
    </v-expand-transition>

    <!-- MESSAGES AREA -->
    <div 
        ref="scrollContainer"
        class="flex-grow-1 overflow-y-auto overflow-x-hidden pa-2 chat-background" 
        style="scroll-behavior: smooth;"
    >
        <div v-if="loading" class="d-flex justify-center align-center h-100">
            <v-progress-circular indeterminate color="primary" size="24"></v-progress-circular>
        </div>

        <template v-else>
            <div v-if="showSearch && chatSearchQuery && displayMessages.length === 0" class="d-flex flex-column align-center justify-center h-100 opacity-50 mt-10">
                <v-icon size="48">mdi-magnify-close</v-icon>
                <div class="text-subtitle-1 mt-2">No messages found for "{{ chatSearchQuery }}"</div>
            </div>

            <div v-for="(msg, index) in displayMessages" :key="msg.id" class="d-flex flex-column mb-1">
                
                <!-- Date Separator -->
                <div v-if="shouldShowDate(msg, messages[index - 1])" class="d-flex justify-center my-2">
                    <span class="text-caption font-weight-bold bg-surface-variant text-medium-emphasis px-2 py-0 rounded-pill shadow-sm" style="font-size: 0.6rem;">
                        {{ formatDate(msg.sent_at) }}
                    </span>
                </div>

                <div :class="['d-flex w-100', msg.is_from_me ? 'justify-end' : 'justify-start']">
                    
                    <!-- Avatar (Incoming only) -->
                    <v-avatar v-if="!msg.is_from_me" size="24" class="mr-1 align-self-end mb-1">
                        <v-img :src="conversation?.participant_avatar || '/images/default-avatar.png'"></v-img>
                    </v-avatar>

                    <!-- Message Bubble -->
                    <div 
                        :class="[
                            'px-2 py-1 shadow-sm position-relative message-bubble',
                            msg.is_from_me 
                                ? 'bg-primary text-white rounded-t-lg rounded-bl-lg rounded-br-0' 
                                : 'bg-surface text-high-emphasis rounded-t-lg rounded-br-lg rounded-bl-0'
                        ]"
                        style="max-width: 85%; min-width: 40px; transition: all 0.2s;"
                        @contextmenu.prevent="onMessageContextMenu($event, msg)"
                        @touchstart="startLongPress($event, msg)"
                        @touchend="cancelLongPress"
                        @touchmove="cancelLongPress"
                    >
                        
                        <!-- Attachments -->
                        <div v-if="msg.attachment_url" class="mb-1 mt-0">
                            <v-img 
                                v-if="msg.attachment_type === 'image'"
                                :src="msg.attachment_url"
                                max-width="180"
                                max-height="200"
                                rounded="lg"
                                cover
                                class="bg-grey-lighten-2 cursor-pointer hover-scale"
                                @click="previewImage(msg.attachment_url)"
                                @load="scrollToBottom"
                            ></v-img>
                            
                            <video 
                                v-else-if="msg.attachment_type === 'video'"
                                :src="msg.attachment_url"
                                controls
                                class="rounded-lg w-100"
                                style="max-width: 200px;"
                            ></video>
                            
                            <div v-else-if="msg.attachment_type === 'audio'" class="d-flex align-center gap-1" style="min-width: 140px;">
                                <v-btn 
                                    icon="mdi-play" 
                                    size="x-small" 
                                    variant="flat" 
                                    :color="msg.is_from_me ? 'white' : 'primary'"
                                    class="text-primary-darken-1"
                                    @click="playAudio(msg.attachment_url)"
                                ></v-btn> 
                                <audio :src="msg.attachment_url" controls class="d-none" :id="'audio-' + msg.id"></audio>
                                <div class="text-caption font-weight-bold" style="font-size: 0.65rem;">Voice Message</div>
                            </div>
                            
                            <div v-else class="d-flex align-center bg-grey-lighten-4 pa-1 rounded border">
                                <v-icon icon="mdi-file-document-outline" size="small" class="mr-1 text-primary"></v-icon>
                                <div>
                                    <a :href="msg.attachment_url" target="_blank" class="text-decoration-none text-caption font-weight-bold text-high-emphasis">
                                        Attachment
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Text Content -->
                        <div v-if="msg.content" class="text-body-2 mb-0 overflow-hidden" style="word-break: break-word;">
                            <span v-if="showSearch && chatSearchQuery" v-html="highlightText(msg.content, chatSearchQuery)"></span>
                            <span v-else>{{ msg.content }}</span>
                        </div>
                        <!-- Three dot menu trigger (hover) -->
                        <div class="message-actions-overlay">
                            <v-btn 
                                icon="mdi-dots-horizontal" 
                                size="x-small" 
                                variant="text" 
                                density="compact"
                                color="grey-darken-1"
                                @click.stop="onMessageContextMenu($event, msg)"
                            ></v-btn>
                        </div>

                        <!-- metadata logic... -->
                        <div :class="['text-caption mt-0 d-flex align-center justify-end', msg.is_from_me ? 'text-white alpha-70' : 'text-medium-emphasis']" style="font-size: 0.6rem; gap: 2px; line-height: 1;">
                            {{ formatTime(msg.sent_at) }}
                            <v-icon v-if="msg.is_from_me" size="10">
                                {{ msg.read_at ? 'mdi-check-all' : 'mdi-check' }}
                            </v-icon>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    <!-- AI Suggestions Bar -->
    <v-expand-transition>
        <div v-if="(smartReplies.length > 0 || fetchingReplies) && !replyingTo" class="px-3 py-2 bg-white border-t d-flex align-center gap-2 overflow-x-auto no-scrollbar">
            <v-icon size="small" color="amber-darken-2" class="mr-1">mdi-sparkles</v-icon>
            <template v-if="fetchingReplies">
                <div class="text-caption text-grey italic" style="font-size: 0.65rem;">Thinking of replies...</div>
            </template>
            <template v-else>
                <v-chip 
                    v-for="(reply, i) in smartReplies" 
                    :key="i"
                    size="small" 
                    variant="outlined" 
                    color="primary" 
                    class="text-caption font-weight-bold"
                    @click="useSmartReply(reply)"
                    style="font-size: 0.65rem;"
                >{{ reply }}</v-chip>
            </template>
            <v-spacer></v-spacer>
            <v-btn icon="mdi-close" size="x-small" variant="text" density="compact" @click="smartReplies = []"></v-btn>
        </div>
    </v-expand-transition>

    <!-- Reply Preview Bar -->
    <v-expand-transition>
        <div v-if="replyingTo" class="px-3 py-1 bg-grey-lighten-3 border-t d-flex align-center gap-2">
            <v-icon size="small" color="primary">mdi-reply</v-icon>
            <div class="flex-grow-1 overflow-hidden">
                <div class="text-caption font-weight-bold text-primary" style="font-size: 0.65rem;">Replying to {{ replyingTo.is_from_me ? 'yourself' : conversation?.participant_name }}</div>
                <div class="text-caption text-truncate text-medium-emphasis" style="font-size: 0.65rem;">{{ replyingTo.content || 'Attachment' }}</div>
            </div>
            <v-btn icon="mdi-close" size="x-small" variant="text" density="compact" @click="replyingTo = null"></v-btn>
        </div>
    </v-expand-transition>

    <!-- INPUT AREA -->
    <div class="pa-2 bg-surface border-t flex-shrink-0">
        <!-- Attachment Previews -->
        <v-slide-y-transition>
            <div v-if="attachment" class="d-flex align-center mb-1 pa-1 bg-grey-lighten-4 rounded-lg border">
                <v-icon icon="mdi-paperclip" size="x-small" class="mr-1 text-primary"></v-icon>
                <span class="text-caption text-truncate font-weight-medium" style="font-size: 0.7rem;">{{ attachment.name }}</span>
                <v-btn icon="mdi-close" size="x-small" variant="text" class="ml-auto" density="compact" @click="clearAttachment"></v-btn>
            </div>
        </v-slide-y-transition>

        <!-- Voice Recording UI -->
        <div v-if="isRecording" class="d-flex align-center justify-space-between bg-error-lighten-5 px-2 py-1 rounded-pill mb-1 border border-error">
            <div class="d-flex align-center text-error animate-pulse">
                <v-icon icon="mdi-microphone" size="small" class="mr-1"></v-icon>
                <span class="font-weight-bold text-caption">{{ formatDuration(recordingDuration) }}</span>
            </div>
            <div class="text-caption text-error" style="font-size: 0.7rem;">Recording...</div>
             <v-btn icon="mdi-close" size="small" density="compact" color="grey" variant="text" @click="cancelRecording"></v-btn>
             <v-btn icon="mdi-send" size="small" density="compact" color="error" variant="flat" @click="stopRecordingAndSend"></v-btn>
        </div>

        <!-- Main Input Bar -->
        <div v-else class="d-flex align-center gap-1 bg-grey-lighten-4 pa-1 rounded-pill shadow-inner">
            <v-btn icon="mdi-plus" size="small" density="compact" variant="text" color="grey-darken-1" class="rounded-circle" @click="$refs.fileInput.click()"></v-btn>
            <input type="file" ref="fileInput" class="d-none" @change="handleFileSelect">
            
            <div class="position-relative">
                <v-btn 
                    icon="mdi-emoticon-outline" 
                    size="small"
                    density="compact"
                    variant="text" 
                    color="grey-darken-1" 
                    class="rounded-circle"
                    @click.stop="showEmojiPicker = !showEmojiPicker"
                ></v-btn>
                
                <!-- Emoji Picker -->
                <v-card v-if="showEmojiPicker" class="position-absolute bottom-100 left-0 mb-2 elevation-4 rounded-xl" style="z-index: 100;" @click.stop>
                     <EmojiPicker :native="true" @select="onSelectEmoji" class="emoji-picker-compact" />
                </v-card>
            </div>

            <v-textarea
                v-model="newMessage"
                placeholder="Type a message..."
                variant="plain"
                density="compact"
                hide-details
                auto-grow
                rows="1"
                max-rows="3"
                class="flex-grow-1 align-self-center py-1 text-caption"
                style="font-size: 0.8rem;"
                @keydown.enter.prevent="sendMessage"
                @focus="showEmojiPicker = false"
            ></v-textarea>
            
            <v-btn 
                v-if="newMessage.trim() || attachment"
                icon="mdi-send" 
                size="small"
                density="compact"
                color="primary" 
                variant="flat" 
                class="rounded-circle mb-0 mr-0" 
                :loading="sending" 
                @click="sendMessage"
            ></v-btn>

            <v-btn 
                v-else
                icon="mdi-microphone" 
                size="small"
                density="compact"
                color="primary" 
                variant="tonal" 
                class="rounded-circle mb-0 mr-0"
                @click="startRecording"
            ></v-btn>
        </div>
    </div>

    <!-- IMAGE PREVIEW MODAL -->
    <v-dialog v-model="showPreview" max-width="90vh" scrim="black">
        <div class="position-relative">
            <v-btn icon="mdi-close" variant="plain" color="white" class="position-absolute top-0 right-0 z-10" @click="showPreview = false" style="z-index: 10;"></v-btn>
            <v-img :src="previewUrl" cover max-height="90vh"></v-img>
        </div>
    </v-dialog>

    <!-- PRE-CALL OVERLAY -->
    <v-fade-transition>
        <div v-if="chatStore.showPreCall" class="position-absolute fill-height w-100 d-flex align-center justify-center pt-10 px-4" style="z-index: 1001; background: rgba(0,0,0,0.8); backdrop-filter: blur(12px); top: 0; left: 0;">
            <div class="d-flex flex-column align-center text-white" @click.stop style="max-width: 320px; width: 100%;">
                <v-avatar size="120" class="elevation-12 mb-6 border border-white border-md ring-white ring-2">
                    <v-img :src="conversation?.participant_avatar || '/images/default-avatar.png'" cover></v-img>
                </v-avatar>
                
                <h2 class="text-h5 font-weight-bold mb-1">{{ conversation?.participant_name }}</h2>
                <p class="text-subtitle-1 opacity-70 mb-10 text-center">Ready to start an audio call?</p>

                <v-btn 
                    block
                    size="x-large"
                    color="success"
                    rounded="pill"
                    prepend-icon="mdi-phone"
                    class="mb-4 py-6 font-weight-bold text-none"
                    elevation="4"
                    @click="chatStore.initiateCall(conversation.id)"
                >
                    Start Audio Call
                </v-btn>

                <v-btn 
                    block
                    variant="text"
                    color="white"
                    class="text-none opacity-80"
                    @click="chatStore.showPreCall = false"
                >
                    Cancel
                </v-btn>
            </div>
        </div>
    </v-fade-transition>

    <!-- CALL OVERLAY (Ongoing/Connecting/Incoming) -->
    <v-fade-transition>
        <div v-if="chatStore.isCalling || chatStore.callStatus === 'Ended'" class="position-absolute fill-height w-100 d-flex align-center justify-center pt-10 px-4" style="z-index: 1000; background: rgba(0,0,0,0.9); backdrop-filter: blur(10px); top: 0; left: 0;">
            <div class="d-flex flex-column align-center text-white w-100" @click.stop>
                <!-- Avatar Ring Animation -->
                <div class="position-relative mb-6">
                    <div :class="{'call-pulse-ring': chatStore.callStatus === 'Connecting' || chatStore.callStatus === 'Incoming'}"></div>
                    <v-avatar size="100" class="elevation-10 border border-white border-md">
                        <v-img :src="(chatStore.isIncoming ? chatStore.callerAvatar : conversation?.participant_avatar) || '/images/default-avatar.png'" cover></v-img>
                    </v-avatar>
                </div>

                <div class="text-h6 font-weight-bold mb-1">{{ chatStore.isIncoming ? (chatStore.callerName || 'Unknown Caller') : conversation?.participant_name }}</div>
                <div class="text-subtitle-2 opacity-70 mb-6 uppercase tracking-widest">{{ chatStore.callStatus }}</div>

                <div v-if="chatStore.callStatus !== 'Ended' && chatStore.callStatus !== 'Idle'" class="text-h4 font-weight-light mb-10 font-mono">
                    {{ formatDuration(chatStore.callDuration) }}
                </div>

                <div class="d-flex gap-8">
                    <!-- Reject / End Call Button -->
                    <v-btn 
                        icon="mdi-phone-hangup" 
                        size="x-large" 
                        color="error" 
                        elevation="12"
                        style="z-index: 101; pointer-events: auto;"
                        @click="handleEndCall"
                    ></v-btn>

                    <!-- Accept Button (Only for Incoming) -->
                    <v-btn 
                        v-if="chatStore.isIncoming && chatStore.callStatus === 'Incoming'"
                        icon="mdi-phone-check" 
                        size="x-large" 
                        color="success" 
                        elevation="12"
                        class="pulse-success"
                        style="z-index: 101; pointer-events: auto;"
                        @click="handleAcceptCall"
                    ></v-btn>
                </div>
                
                <div v-if="chatStore.callStatus === 'Ended'" class="mt-6 text-caption opacity-50 bg-white-transparent px-4 py-1 rounded-pill">Call Ended</div>
            </div>
        </div>
    </v-fade-transition>

    <!-- Message Context Menu Anchor -->
    <div ref="msgMenuAnchor" :style="{ position: 'fixed', left: msgMenu.x + 'px', top: msgMenu.y + 'px', width: '1px', height: '1px', pointerEvents: 'none', zIndex: -1 }"></div>
    
    <!-- Message Actions Menu -->
    <v-menu
        v-model="msgMenu.show"
        :activator="msgMenuAnchor"
        location="bottom end"
        offset="5"
        rounded="lg"
    >
        <v-list density="compact" min-width="120" class="pa-0 tiny-menu">
            <v-list-item 
                prepend-icon="mdi-reply-outline" 
                title="Reply" 
                @click="handleReply(msgMenu.message)"
                min-height="32"
            ></v-list-item>
            <v-list-item 
                prepend-icon="mdi-arrow-right-bold-outline" 
                title="Forward" 
                @click="handleForward(msgMenu.message)"
                min-height="32"
            ></v-list-item>
            <v-divider class="my-0"></v-divider>
            <v-list-item 
                v-if="msgMenu.message?.is_from_me"
                prepend-icon="mdi-delete-outline" 
                title="Unsend" 
                class="text-error"
                @click="handleUnsend(msgMenu.message)"
                min-height="32"
            ></v-list-item>
        </v-list>
    </v-menu>

    <!-- Participant Detail Sidebar -->
    <ContactSidebar 
        v-model="showContactSidebar"
        :participant="{ 
            name: conversation?.participant_name, 
            avatar: conversation?.participant_avatar, 
            email: conversation?.participant_email,
            phone: conversation?.participant_phone,
            location: conversation?.participant_location,
            notes: conversation?.notes
        }"
        :platform="conversation?.platform"
        :social-account="conversation?.socialAccount || conversation?.social_account"
        :conversation-id="conversation?.id"
        :email="conversation?.participant_email"
        @saved="onContactSaved"
    />

  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, nextTick, watch, onUnmounted } from 'vue'
import { format, isSameDay } from 'date-fns'
import EmojiPicker from 'vue3-emoji-picker'
import 'vue3-emoji-picker/css'
import ContactSidebar from './ContactSidebar.vue'
import { useChatStore } from '@/stores/useChatStore'
import axios from '@/api'

const props = defineProps({
  conversation: Object,
  messages: Array,
  loading: Boolean,
  sending: Boolean
})

const emit = defineEmits(['sendMessage', 'back'])

// Search State
const showSearch = ref(false)
const chatSearchQuery = ref('')

const toggleSearch = () => {
    showSearch.value = !showSearch.value
    if (!showSearch.value) {
        chatSearchQuery.value = ''
    }
}

const displayMessages = computed(() => {
    if (!chatSearchQuery.value.trim()) return props.messages
    
    const query = chatSearchQuery.value.toLowerCase()
    return props.messages.filter(m => 
        m.content?.toLowerCase().includes(query) || 
        m.attachment_name?.toLowerCase().includes(query)
    )
})

const filteredMessagesCount = computed(() => {
    if (!chatSearchQuery.value.trim()) return 0
    return displayMessages.value.length
})

const highlightText = (text, query) => {
    if (!query) return text
    const escapedQuery = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
    const regex = new RegExp(`(${escapedQuery})`, 'gi')
    return text.replace(regex, '<mark class="bg-yellow-accent-2 px-1 rounded">$1</mark>')
}

const chatStore = useChatStore()
const scrollContainer = ref(null)
const fileInput = ref(null)

const newMessage = ref('')
const attachment = ref(null)
const showEmojiPicker = ref(false)
const showPreview = ref(false)
const previewUrl = ref('')
const showContactSidebar = ref(false)

// Message Menu & Reply State
const msgMenuAnchor = ref(null)
const replyingTo = ref(null)
const msgMenu = reactive({
    show: false,
    x: 0,
    y: 0,
    message: null
})

const smartReplies = ref([])
const fetchingReplies = ref(false)

const fetchSmartReplies = async () => {
    if (!props.conversation?.id) return
    fetchingReplies.value = true
    try {
        const response = await axios.get(`/chat/${props.conversation.id}/replies/smart`)
        if (response.data.success) {
            smartReplies.value = response.data.data
        }
    } catch (error) {
        console.error('Smart replies failed:', error)
        smartReplies.value = []
    } finally {
        fetchingReplies.value = false
    }
}

const useSmartReply = (content) => {
    newMessage.value = content
    smartReplies.value = []
    sendMessage()
}

const onContactSaved = (updatedConv) => {
    // Refresh active conversation in store
    chatStore.fetchMessages(props.conversation.id) 
    showContactSidebar.value = false
}

const initiateCall = async (type) => {
    if (type === 'audio') {
        try {
            await chatStore.initiateCall(props.conversation.id)
        } catch (error) {
            console.error('Failed to initiate call:', error)
        }
    } else {
        alert(`${type.charAt(0).toUpperCase() + type.slice(1)} call functionality coming soon!`)
    }
}

const handleEndCall = () => {
    chatStore.endCall(props.conversation?.id)
}

const handleAcceptCall = () => {
    chatStore.acceptCall(props.conversation?.id)
}

// Echo Listeners for Real-time Call Events
watch(() => props.conversation?.id, (newId, oldId) => {
    if (oldId && window.Echo) {
        window.Echo.leave(`chat.${oldId}`)
    }
    if (newId && window.Echo) {
        window.Echo.private(`chat.${newId}`)
            .listen('.call.initiated', (e) => {
                chatStore.handleRealtimeMessage({ ...e, event: 'CallInitiated' })
            })
            .listen('.call.accepted', (e) => {
                chatStore.handleRealtimeMessage({ ...e, event: 'CallAccepted' })
            })
            .listen('.call.ended', (e) => {
                chatStore.handleRealtimeMessage({ ...e, event: 'CallEnded' })
            })
            .listen('.message.sent', (e) => {
                chatStore.handleRealtimeMessage(e)
            })
    }
}, { immediate: true })

onUnmounted(() => {
    chatStore.stopRingtone()
    if (props.conversation?.id && window.Echo) {
        window.Echo.leave(`chat.${props.conversation.id}`)
    }
})

const onMessageContextMenu = (e, message) => {
    e.preventDefault()
    msgMenu.show = false
    msgMenu.x = e.clientX
    msgMenu.y = e.clientY
    
    nextTick(() => {
        msgMenu.message = message
        msgMenu.show = true
    })
}

const handleReply = (message) => {
    replyingTo.value = message
    // Focus textarea
    nextTick(() => {
        const textarea = document.querySelector('.message-window textarea')
        if (textarea) textarea.focus()
    })
}

const handleForward = (message) => {
    alert('Forward functionality coming soon!')
}

const handleUnsend = async (message) => {
    if (confirm('Are you sure you want to unsend this message?')) {
        try {
            await chatStore.unsendMessage(props.conversation.id, message.id)
        } catch (error) {
            alert('Failed to unsend message')
        }
    }
}

// Long Press for Messages
let longPressTimer = null
const startLongPress = (e, message) => {
    longPressTimer = setTimeout(() => {
        const touch = e.touches[0]
        onMessageContextMenu({
            preventDefault: () => {},
            clientX: touch.clientX,
            clientY: touch.clientY
        }, message)
    }, 600)
}

const cancelLongPress = () => {
    if (longPressTimer) {
        clearTimeout(longPressTimer)
        longPressTimer = null
    }
}


// Voice Recording Logic
const isRecording = ref(false)
const recordingDuration = ref(0)
let mediaRecorder = null
let audioChunks = []
let recordingTimer = null

const startRecording = async () => {
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
        mediaRecorder = new MediaRecorder(stream)
        
        mediaRecorder.ondataavailable = (event) => {
            audioChunks.push(event.data)
        }
        
        mediaRecorder.onstop = () => {
            // Handled in stopRecordingAndSend
        }

        audioChunks = []
        mediaRecorder.start()
        isRecording.value = true
        
        recordingDuration.value = 0
        recordingTimer = setInterval(() => {
            recordingDuration.value++
        }, 1000)
    } catch (err) {
        console.error("Microphone access denied:", err)
        alert("Could not access microphone.")
    }
}

const cancelRecording = () => {
    if (mediaRecorder && isRecording.value) {
        mediaRecorder.stop()
        mediaRecorder.stream.getTracks().forEach(track => track.stop())
    }
    clearInterval(recordingTimer)
    isRecording.value = false
    audioChunks = []
}

const stopRecordingAndSend = () => {
    if (!mediaRecorder) return

    mediaRecorder.onstop = () => {
        const audioBlob = new Blob(audioChunks, { type: 'audio/webm' })
        const audioFile = new File([audioBlob], 'voice_message.webm', { type: 'audio/webm' })
        
        attachment.value = audioFile
        emit('sendMessage', createFormData(null, audioFile)) // Send without text
        
        clearAttachment() // Reset state
    }

    mediaRecorder.stop()
    mediaRecorder.stream.getTracks().forEach(track => track.stop())
    clearInterval(recordingTimer)
    isRecording.value = false
}

// Format duration mm:ss
const formatDuration = (seconds) => {
    const m = Math.floor(seconds / 60)
    const s = seconds % 60
    return `${m}:${s.toString().padStart(2, '0')}`
}

const handleFileSelect = (event) => {
    if (event.target.files.length > 0) {
        attachment.value = event.target.files[0]
    }
}

const onSelectEmoji = (emoji) => {
    newMessage.value += emoji.i
}

const createFormData = (text, file) => {
    const formData = new FormData()
    if (text) formData.append('content', text)
    if (file) formData.append('attachment', file)
    // Optional: type hint for backend if needed, though simple blob detection mostly works
    // if (file && file.type.includes('audio')) formData.append('attachment_type', 'audio')
    return formData
}

const sendMessage = () => {
    if (!newMessage.value.trim() && !attachment.value) return

    const formData = createFormData(newMessage.value, attachment.value)
    if (replyingTo.value) {
        formData.append('reply_to_id', replyingTo.value.id)
    }

    emit('sendMessage', formData)
    
    newMessage.value = ''
    replyingTo.value = null
    clearAttachment()
    showEmojiPicker.value = false
}

const clearAttachment = () => {
    attachment.value = null
    if (fileInput.value) fileInput.value.value = ''
}

const previewImage = (url) => {
    previewUrl.value = url
    showPreview.value = true
}

const playAudio = (url) => {
    const audio = new Audio(url)
    audio.play()
}

// Helpers
const getPlatformColor = (platform) => {
    switch (platform) {
        case 'facebook': return '#1877F2'
        case 'instagram': return '#E1306C'
        case 'youtube': return '#FF0000'
        case 'tiktok': return '#ff0050'
        case 'linkedin': return '#0A66C2'
        default: return 'grey'
    }
}

const formatTime = (dateStr) => {
    if (!dateStr) return ''
    return format(new Date(dateStr), 'h:mm a')
}

const formatDate = (dateStr) => {
     return format(new Date(dateStr), 'MMM d')
}

const shouldShowDate = (current, previous) => {
    if (!previous) return true
    return !isSameDay(new Date(current.sent_at), new Date(previous.sent_at))
}

const scrollToBottom = async () => {
    await nextTick()
    if (scrollContainer.value) {
        scrollContainer.value.scrollTop = scrollContainer.value.scrollHeight
    }
}

watch(() => props.messages, scrollToBottom, { deep: true })
watch(() => props.conversation, () => {
    scrollToBottom()
    smartReplies.value = []
    fetchSmartReplies()
}, { immediate: true })
const closeEmojiPicker = (e) => {
    if (showEmojiPicker.value) {
        showEmojiPicker.value = false
    }
}

onMounted(() => {
    scrollToBottom()
    document.addEventListener('click', closeEmojiPicker)
    if (props.conversation) fetchSmartReplies()
})

onUnmounted(() => {
    document.removeEventListener('click', closeEmojiPicker)
})
</script>

<style scoped>
.chat-background {
    background-color: #f3f4f6; /* Tailwind gray-100 */
    /* Optional: Add a subtle pattern */
    background-image: radial-gradient(#e5e7eb 1px, transparent 1px);
    background-size: 20px 20px;
}
.shadow-sm {
    box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); /* reduced shadow */
}
.shadow-inner {
    box-shadow: inset 0 2px 4px 0 rgba(0, 0, 0, 0.06);
}

.message-bubble {
    position: relative;
    cursor: pointer;
}

.message-actions-overlay {
    position: absolute;
    top: -12px;
    right: 0px;
    opacity: 0;
    transition: opacity 0.2s;
    background: white;
    border-radius: 50%;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    z-index: 5;
}

.message-bubble:hover .message-actions-overlay {
    opacity: 1;
}

.hover-scale:hover {
    transform: scale(1.02);
    transition: transform 0.2s;
}
.animate-pulse {
    animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
}
@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: .5; }
}

/* Custom Scrollbar */
.overflow-y-auto::-webkit-scrollbar {
  width: 4px; /* Thin scrollbar */
}
.overflow-y-auto::-webkit-scrollbar-track {
  background: transparent;
}
.overflow-y-auto::-webkit-scrollbar-thumb {
  background-color: rgba(0,0,0,0.2);
  border-radius: 2px;
}

/* Hide horizontal scrollbar */
.overflow-y-auto {
    overflow-x: hidden !important;
}
.overflow-y-auto::-webkit-scrollbar:horizontal {
    display: none;
    height: 0;
}

.emoji-picker-compact {
    --v3-emoji-picker-width: 280px;
    --v3-emoji-picker-height: 320px;
    --v3-emoji-picker-font-size: 0.8rem;
    border: none !important;
}

/* Tiny Context Menu */
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}

.tiny-menu :deep(.v-list-item-title) {
    font-size: 0.7rem !important;
    font-weight: 500;
}
.tiny-menu :deep(.v-list-item__prepend .v-icon) {
    font-size: 14px !important;
}
.tiny-menu :deep(.v-list-item) {
    padding-inline: 8px !important;
}

/* Call Overlay Pulse Animation */
.call-pulse-ring {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 140px;
    height: 140px;
    border-radius: 50%;
    border: 2px solid rgba(255, 255, 255, 0.4);
    animation: call-pulse 2s infinite;
}

@keyframes call-pulse {
    0% { transform: translate(-50%, -50%) scale(0.6); opacity: 0; }
    50% { opacity: 0.5; }
    100% { transform: translate(-50%, -50%) scale(1.1); opacity: 0; }
}

.pulse-success {
    animation: success-pulse 1.5s infinite;
}

@keyframes success-pulse {
    0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(76, 175, 80, 0.7); }
    70% { transform: scale(1.1); box-shadow: 0 0 0 15px rgba(76, 175, 80, 0); }
    100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(76, 175, 80, 0); }
}

.bg-white-transparent {
    background: rgba(255, 255, 255, 0.1);
}

.font-mono {
    font-family: 'Inter', 'Courier New', Courier, monospace;
}
</style>
