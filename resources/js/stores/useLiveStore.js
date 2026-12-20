import { defineStore } from 'pinia'
import axios from '@/api'

export const useLiveStore = defineStore('live', {
    state: () => ({
        videos: [],
        selectedVideos: new Set(),
        currentMode: 'library', // 'library' or 'webcam'
        broadcastStatus: 'idle', // 'idle', 'setting-up', 'live', 'ending'
        activeBroadcast: null,
        chatMessages: [],
        chatPollingInterval: null,
        chatPageToken: null,
        loading: false,
        error: null
    }),

    getters: {
        selectedVideosList: (state) => Array.from(state.selectedVideos),
        selectedCount: (state) => state.selectedVideos.size,
        isLive: (state) => state.broadcastStatus === 'live',
        canGoLive: (state) => {
            if (state.currentMode === 'webcam') return true
            return state.selectedVideos.size > 0
        },
        nextVideo: (state) => {
            const videos = Array.from(state.selectedVideos)
            if (videos.length > 1) {
                return state.videos.find(v => v.id === videos[1])
            }
            return null
        }
    },

    actions: {
        async fetchVideos() {
            this.loading = true
            this.error = null
            try {
                const response = await axios.get('/media', {
                    params: { type: 'video', per_page: 50 }
                })
                this.videos = response.data.data || []
            } catch (error) {
                this.error = error.response?.data?.message || 'Failed to load videos'
                console.error('Failed to fetch videos:', error)
            } finally {
                this.loading = false
            }
        },

        toggleVideoSelection(videoId) {
            if (this.selectedVideos.has(videoId)) {
                this.selectedVideos.delete(videoId)
            } else {
                this.selectedVideos.add(videoId)
            }
        },

        clearSelection() {
            this.selectedVideos.clear()
        },

        switchMode(mode) {
            this.currentMode = mode
            if (mode === 'library') {
                // Stop webcam if active
                this.stopWebcam()
            } else if (mode === 'webcam') {
                this.clearSelection()
            }
        },

        stopWebcam() {
            // This will be handled by the component
            // Just update state here
        },

        async createBroadcast(accountId, title, description) {
            this.broadcastStatus = 'setting-up'
            this.error = null
            try {
                const response = await axios.post('/live/broadcast', {
                    account_id: accountId,
                    title,
                    description
                })

                if (response.data.success) {
                    this.activeBroadcast = {
                        id: response.data.broadcast_id,
                        accountId,
                        serverUrl: response.data.server_url,
                        streamKey: response.data.stream_key
                    }
                    this.broadcastStatus = 'live'
                    return response.data
                }
            } catch (error) {
                this.broadcastStatus = 'idle'
                this.error = error.response?.data?.error || 'Failed to create broadcast'
                throw error
            }
        },

        async streamPlaylist(accountId, title, description, shouldLoop = true) {
            this.broadcastStatus = 'setting-up'
            this.error = null
            try {
                const response = await axios.post('/live/playlist', {
                    account_id: accountId,
                    title,
                    description,
                    should_loop: shouldLoop,
                    media_ids: this.selectedVideosList
                })

                if (response.data.success) {
                    this.activeBroadcast = {
                        id: response.data.details.broadcast_id,
                        accountId,
                        shareUrl: response.data.details.share_url,
                        liveChatId: response.data.details.live_chat_id
                    }
                    this.broadcastStatus = 'live'

                    // Start chat polling if YouTube
                    if (this.activeBroadcast.liveChatId) {
                        this.startChatPolling()
                    }

                    return response.data
                }
            } catch (error) {
                this.broadcastStatus = 'idle'
                this.error = error.response?.data?.error || 'Failed to start stream'
                throw error
            }
        },

        async endBroadcast() {
            if (!this.activeBroadcast) return

            this.broadcastStatus = 'ending'
            this.error = null
            try {
                await axios.post('/live/end', {
                    broadcast_id: this.activeBroadcast.id,
                    account_id: this.activeBroadcast.accountId
                })

                this.stopChatPolling()
                this.activeBroadcast = null
                this.broadcastStatus = 'idle'
                this.clearSelection()
            } catch (error) {
                this.broadcastStatus = 'live'
                this.error = error.response?.data?.error || 'Failed to end broadcast'
                throw error
            }
        },

        startChatPolling() {
            if (this.chatPollingInterval) return

            this.fetchChat() // Initial fetch

            this.chatPollingInterval = setInterval(() => {
                this.fetchChat()
            }, 5000) // Poll every 5 seconds
        },

        stopChatPolling() {
            if (this.chatPollingInterval) {
                clearInterval(this.chatPollingInterval)
                this.chatPollingInterval = null
            }
            this.chatPageToken = null
            this.chatMessages = []
        },

        async fetchChat() {
            if (!this.activeBroadcast?.liveChatId) return

            try {
                const response = await axios.post('/live/chat', {
                    live_chat_id: this.activeBroadcast.liveChatId,
                    account_id: this.activeBroadcast.accountId,
                    page_token: this.chatPageToken
                })

                if (response.data.success && response.data.messages) {
                    this.chatMessages.push(...response.data.messages)
                    this.chatPageToken = response.data.nextPageToken
                }
            } catch (error) {
                console.error('Failed to fetch chat:', error)
                // Silently fail - don't interrupt the stream
            }
        },

        async sendChatMessage(message) {
            if (!this.activeBroadcast?.liveChatId) return

            try {
                await axios.post('/live/chat/send', {
                    live_chat_id: this.activeBroadcast.liveChatId,
                    account_id: this.activeBroadcast.accountId,
                    message
                })
            } catch (error) {
                this.error = error.response?.data?.error || 'Failed to send message'
                throw error
            }
        }
    }
})
