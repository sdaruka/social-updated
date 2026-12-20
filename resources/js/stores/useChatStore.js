import { defineStore } from 'pinia'
import axios from '@/api'

export const useChatStore = defineStore('chat', {
    state: () => ({
        conversations: [],
        activeConversation: null,
        messages: [],
        loading: false,
        sending: false,
        hasMoreMessages: false,
        page: 1,
        searchQuery: '',
        searchResults: [],
        showArchived: false,
        syncing: false,
        filters: {
            platform: null,
        },
        // Calling state
        showPreCall: false,
        isCalling: false,
        callStatus: 'Idle', // Idle, Connecting, Incoming, Connected, Ended
        callDuration: 0,
        callTimer: null,
        isIncoming: false,
        callerName: null,
        ringtone: null,
    }),

    actions: {
        async fetchConversations(page = 1) {
            this.loading = true
            try {
                const response = await axios.get('/chat', {
                    params: {
                        page,
                        is_archived: this.showArchived ? 1 : 0,
                        platform: this.filters.platform
                    }
                })
                if (page === 1) {
                    this.conversations = response.data.data
                } else {
                    this.conversations = [...this.conversations, ...response.data.data]
                }
            } catch (error) {
                console.error('Failed to fetch conversations:', error)
            } finally {
                this.loading = false
            }
        },

        async syncConversations() {
            this.syncing = true
            try {
                await axios.post('/chat/sync')
                await this.fetchConversations(1)
            } catch (error) {
                console.error('Sync failed:', error)
            } finally {
                this.syncing = false
            }
        },

        async toggleArchive(id) {
            try {
                const response = await axios.post(`/chat/${id}/archive`)
                if (response.data.success) {
                    const isArchived = response.data.data.is_archived
                    if (isArchived !== this.showArchived) {
                        this.conversations = this.conversations.filter(c => c.id !== id)
                        if (this.activeConversation?.id === id) {
                            this.activeConversation = null
                            this.messages = []
                        }
                    } else {
                        const conv = this.conversations.find(c => c.id === id)
                        if (conv) conv.is_archived = isArchived
                    }
                }
            } catch (error) {
                console.error('Archive toggle failed:', error)
            }
        },

        toggleShowArchived() {
            this.showArchived = !this.showArchived
            this.fetchConversations(1)
        },

        setFilter(key, value) {
            this.filters[key] = value
            this.fetchConversations(1)
        },

        async searchConversations(query) {
            if (!query.trim()) {
                this.searchResults = []
                return
            }
            this.loading = true
            try {
                const response = await axios.get('/chat/search', { params: { q: query } })
                this.searchResults = response.data.data
            } catch (error) {
                console.error('Search failed:', error)
            } finally {
                this.loading = false
            }
        },

        async selectConversation(id) {
            if (this.activeConversation?.id === id) return
            const localConv = this.conversations.find(c => c.id === id) || this.searchResults.find(c => c.id === id)
            this.activeConversation = localConv || null
            this.messages = []
            this.page = 1
            this.hasMoreMessages = true
            await this.fetchMessages(id)
        },

        async fetchMessages(id, page = 1) {
            try {
                const response = await axios.get(`/chat/${id}`, { params: { page } })
                if (response.data.success) {
                    this.activeConversation = response.data.data.conversation
                    const newMessages = response.data.data.messages.reverse()
                    if (page === 1) {
                        this.messages = newMessages
                    } else {
                        this.messages = [...newMessages, ...this.messages]
                    }
                    this.hasMoreMessages = response.data.data.meta.has_more

                    const listIndex = this.conversations.findIndex(c => c.id === id)
                    if (listIndex !== -1) {
                        this.conversations[listIndex].unread_count = 0
                    }
                }
            } catch (error) {
                console.error('Failed to fetch messages:', error)
            }
        },

        async sendMessage(formData) {
            if (!this.activeConversation) return
            this.sending = true
            try {
                const response = await axios.post(`/chat/${this.activeConversation.id}/send`, formData, {
                    headers: { 'Content-Type': 'multipart/form-data' }
                })
                if (response.data.success) {
                    const message = response.data.data
                    this.messages.push(message)
                    const listIndex = this.conversations.findIndex(c => c.id === this.activeConversation.id)
                    if (listIndex !== -1) {
                        this.conversations[listIndex].last_message = message
                        this.conversations[listIndex].last_message_at = message.sent_at
                        const conv = this.conversations.splice(listIndex, 1)[0]
                        this.conversations.unshift(conv)
                    }
                }
            } catch (error) {
                console.error('Send failed:', error)
                throw error
            } finally {
                this.sending = false
            }
        },

        async unsendMessage(conversationId, messageId) {
            try {
                const response = await axios.post(`/chat/${conversationId}/message/${messageId}/unsend`)
                if (response.data.success) {
                    this.messages = this.messages.filter(m => m.id !== messageId)
                }
            } catch (error) {
                console.error('Unsend failed:', error)
                throw error
            }
        },

        playRingtone() {
            // Force stop any existing audio first
            this.stopRingtone()

            this.ringtone = new Audio('https://codeskulptor-demos.commondatastorage.googleapis.com/pang/pop.mp3')
            this.ringtone.loop = true
            this.ringtone.play().catch(e => console.warn('Audio play failed:', e))

            // Auto stop after 60 seconds
            setTimeout(() => {
                if (this.callStatus === 'Incoming' || this.callStatus === 'Connecting') {
                    this.endCall()
                }
            }, 60000)
        },

        stopRingtone() {
            if (this.ringtone) {
                this.ringtone.pause()
                this.ringtone.src = ""
                this.ringtone.load()
                this.ringtone = null
            }
        },

        openPreCall() {
            this.showPreCall = true
            this.isCalling = false
            this.isIncoming = false
            this.callStatus = 'Idle'
            this.callDuration = 0
            if (this.callTimer) {
                clearInterval(this.callTimer)
                this.callTimer = null
            }
        },

        async initiateCall(conversationId) {
            this.showPreCall = false // Close pre-call window
            this.isCalling = true
            this.isIncoming = false
            this.callStatus = 'Connecting'
            this.callDuration = 0

            try {
                const response = await axios.post(`/chat/${conversationId}/call/initiate`)
                if (response.data.success) {
                    this.startCallTimer()
                }
            } catch (error) {
                console.error('Call init failed:', error)
                this.endCallUI()
                throw error
            }
        },

        async acceptCall(conversationId) {
            this.stopRingtone()
            const id = conversationId || this.activeConversation?.id
            if (!id) return

            try {
                await axios.post(`/chat/${id}/call/accept`)
                this.isIncoming = false
                this.isCalling = true
                this.callStatus = 'Connected'
                if (!this.callTimer) this.startCallTimer()
            } catch (error) {
                console.error('Failed to accept call:', error)
            }
        },

        async endCall(conversationId) {
            this.stopRingtone()
            const id = conversationId || this.activeConversation?.id

            // Notification to backend - only if connected or actually calling
            if (id && (this.callStatus === 'Connected' || this.callStatus === 'Connecting' || this.callStatus === 'Incoming')) {
                try {
                    // Only send duration if it was connected
                    const finalDuration = this.callStatus === 'Connected' ? this.callDuration : 0

                    await axios.post(`/chat/${id}/call/end`, {
                        duration: finalDuration
                    })
                } catch (error) {
                    console.error('Failed to notify backend of call end:', error)
                }
            }

            this.endCallUI()
        },

        startCallTimer() {
            if (this.callTimer) clearInterval(this.callTimer)
            this.callTimer = setInterval(() => {
                this.callDuration++
            }, 1000)
        },

        endCallUI() {
            this.isCalling = false
            this.isIncoming = false
            this.showPreCall = false
            this.callStatus = 'Ended'
            this.stopRingtone()
            if (this.callTimer) {
                clearInterval(this.callTimer)
                this.callTimer = null
            }
            // Reset durations after delay
            setTimeout(() => {
                if (this.callStatus === 'Ended') {
                    this.callStatus = 'Idle'
                    this.callDuration = 0
                }
            }, 3000)
        },

        async sendSignal(conversationId, data) {
            try {
                await axios.post(`/chat/${conversationId}/call/signal`, { data })
            } catch (error) {
                console.error('Signal failed:', error)
            }
        },

        handleRealtimeMessage(event) {
            if (event.event === 'CallInitiated') {
                const userId = window.userId || document.querySelector('meta[name="user-id"]')?.content || localStorage.getItem('user_id')

                if (String(event.callingUserId) !== String(userId)) {
                    if (this.callStatus === 'Incoming' || this.callStatus === 'Connected') return

                    this.isIncoming = true
                    this.isCalling = true
                    this.callStatus = 'Incoming'
                    this.callerName = event.callerName
                    this.callDuration = 0
                    this.startCallTimer()
                    this.playRingtone()
                }
                return
            }

            if (event.event === 'CallAccepted') {
                this.stopRingtone()
                this.callStatus = 'Connected'
                if (!this.callTimer) this.startCallTimer()
                return
            }

            if (event.event === 'CallEnded') {
                this.stopRingtone()
                this.endCallUI()
                return
            }

            const message = event.message
            if (this.activeConversation && this.activeConversation.id === message.conversation_id) {
                if (!this.messages.find(m => m.id === message.id)) {
                    this.messages.push(message)
                }
            }
            const listIndex = this.conversations.findIndex(c => c.id === message.conversation_id)
            if (listIndex !== -1) {
                const conv = this.conversations[listIndex]
                conv.last_message = message
                conv.last_message_at = message.sent_at
                if (!this.activeConversation || this.activeConversation.id !== message.conversation_id) {
                    conv.unread_count = (conv.unread_count || 0) + 1
                }
                this.conversations.splice(listIndex, 1)
                this.conversations.unshift(conv)
            } else {
                this.fetchConversations(1)
            }
        }
    }
})
