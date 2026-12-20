<template>
  <v-container fluid class="pa-4 fill-height studio-bg ">
    <div class="studio-container d-flex flex-column flex-lg-row rounded-xl overflow-hidden glass-panel elevation-10">
      <!-- Left Sidebar: Video Library / Webcam -->
      <div class="studio-sidebar d-flex flex-column border-e border-subtle">
        <!-- Mode Tabs -->
        <div class="d-flex border-b border-subtle">
          <v-btn
            :class="['flex-fill', 'studio-tab', { 'active': liveStore.currentMode === 'library' }]"
            variant="text"
            height="48"
            @click="liveStore.switchMode('library')"
          >
            <v-icon size="small" class="mr-2">mdi-collection-play</v-icon>
            Library
          </v-btn>
          <v-btn
            :class="['flex-fill', 'studio-tab', { 'active': liveStore.currentMode === 'webcam' }]"
            variant="text"
            height="48"
            @click="liveStore.switchMode('webcam')"
          >
            <v-icon size="small" class="mr-2">mdi-webcam</v-icon>
            Webcam
          </v-btn>
        </div>

        <!-- Library Tab -->
        <div v-if="liveStore.currentMode === 'library'" class="d-flex flex-column flex-grow-1 overflow-hidden bg-black-subtle">
          <div class="px-4 py-3 border-b border-subtle d-flex align-center justify-space-between">
            <span class="text-caption text-uppercase font-weight-bold text-white opacity-60 letter-spacing-1">Library</span>
            <div class="d-flex align-center ga-2">
              <v-chip v-if="liveStore.selectedCount > 0" size="x-small" color="primary" variant="flat" class="font-weight-bold">
                {{ liveStore.selectedCount }} Selected
              </v-chip>
              <v-chip size="x-small" variant="outlined" color="white" class="opacity-50 font-weight-bold">
                {{ liveStore.videos.length }} Total
              </v-chip>
            </div>
          </div>

          <div class="flex-grow-1 overflow-y-auto pa-2 custom-scrollbar">
            <VideoLibraryItem
              v-for="video in liveStore.videos"
              :key="video.id"
              :video="video"
              :selected="liveStore.selectedVideos.has(video.id)"
              @toggle="liveStore.toggleVideoSelection(video.id)"
              @preview="previewVideo(video)"
            />

            <div v-if="liveStore.videos.length === 0" class="text-center py-10 px-4">
              <div class="d-inline-flex pa-4 rounded-circle bg-white-subtle mb-3">
                 <v-icon size="32" color="white" class="opacity-50">mdi-film</v-icon>
              </div>
              <h4 class="text-body-2 font-weight-bold text-white mb-1">Library Empty</h4>
              <p class="text-caption text-white opacity-40 mb-3">Upload videos to start streaming.</p>
              <v-btn size="small" color="primary" variant="flat" to="/media" rounded="pill" class="font-weight-bold">
                Upload Media
              </v-btn>
            </div>
          </div>
        </div>

        <!-- Webcam Tab -->
        <div v-else class="d-flex flex-column flex-grow-1 overflow-hidden pa-4 text-center bg-black-subtle align-center justify-center">
          <div class="mb-4">
            <div class="d-inline-flex pa-4 rounded-circle bg-white-subtle mb-3 shadow-lg pulse-border">
              <v-icon size="32" :color="webcamActive ? 'success' : 'white'" :class="{'opacity-50': !webcamActive}">mdi-camera-video</v-icon>
            </div>
            <h6 class="text-subtitle-1 font-weight-bold text-white">Browser Streaming</h6>
            <p class="text-caption text-white opacity-50">Stream directly from your camera & mic</p>
          </div>

          <v-btn
            v-if="!webcamActive"
            color="primary"
            rounded="pill"
            class="font-weight-bold px-8 mb-4"
            @click="startWebcam"
          >
            <v-icon start>mdi-power</v-icon>
            Activate Camera
          </v-btn>
          <v-btn
            v-else
            color="error"
            variant="tonal"
            rounded="pill"
            class="font-weight-bold px-8 mb-4"
            @click="stopWebcam"
          >
            <v-icon start>mdi-stop-circle</v-icon>
            Stop Camera
          </v-btn>

          <v-divider class="w-100 mb-4 opacity-10"></v-divider>

          <div class="w-100 text-start">
            <label class="text-caption text-uppercase font-weight-bold text-white opacity-40 mb-1 d-block letter-spacing-1">Input Devices</label>
            <v-select
              v-model="selectedCamera"
              :items="cameras"
              item-title="label"
              item-value="deviceId"
              density="comfortable"
              variant="outlined"
              class="mb-2"
              hide-details
              bg-color="rgba(0,0,0,0.2)"
              base-color="white"
              color="primary"
            >
              <template v-slot:prepend-inner>
                 <v-icon size="small" class="opacity-50">mdi-camera</v-icon>
              </template>
            </v-select>
            <v-select
              v-model="selectedMic"
              :items="microphones"
              item-title="label"
              item-value="deviceId"
              density="comfortable"
              variant="outlined"
              hide-details
              bg-color="rgba(0,0,0,0.2)"
              base-color="white"
              color="primary"
            >
              <template v-slot:prepend-inner>
                 <v-icon size="small" class="opacity-50">mdi-microphone</v-icon>
              </template>
            </v-select>
          </div>
        </div>
      </div>

      <!-- Main Content Area -->
      <div class="studio-main flex-grow-1 d-flex bg-gradient-dark">
        <!-- Center: Preview & Controls -->
        <div class="flex-grow-1 pa-6 d-flex flex-column h-100" style="overflow: hidden;">
          <!-- Preview Area -->
          <div class="d-flex flex-column justify-center mb-2 w-100 flex-grow-1" style="min-height: 250px;">
            <div class="preview-container rounded-xl overflow-hidden d-flex align-center justify-center position-relative border-subtle w-100">
              <video
                ref="previewPlayer"
                controls
                class="preview-video"
                style="z-index: 5;"
                v-show="currentPreview"
                @ended="handleVideoEnded"
              ></video>
              <div 
                v-show="!currentPreview" 
                class="preview-placeholder d-flex flex-column align-center justify-center w-100 h-100"
              >
                <v-icon size="64" color="white" class="opacity-10 mb-4">mdi-broadcast</v-icon>
                <h6 class="text-h6 font-weight-bold text-white">Ready to Broadcast</h6>
                <p class="text-caption text-white opacity-50">Select a video from the library or activate webcam to begin</p>
              </div>
            </div>

            <!-- Playlist Controls & Queue -->
            <div class="mt-4 mb-4">
               <!-- Controls (Always show, disabled if empty) -->
               <div class="d-flex align-center justify-center gap-4 mb-1">
                  <v-btn icon="mdi-skip-previous" variant="text" size="small" color="white" @click="playPrevious" :disabled="!canPlayPrevious"></v-btn>
                   <div class="text-caption text-uppercase font-weight-bold text-white opacity-50 mx-2">
                      {{ playlistStatus }}
                   </div>
                  <v-btn icon="mdi-skip-next" variant="text" size="small" color="white" @click="playNext" :disabled="!canPlayNext"></v-btn>
               </div>

               <!-- Queue List -->
               <div class="overflow-x-auto pb-2 custom-scrollbar">
  <div class="d-flex gap-2 px-2 w-fit mx-auto mb-10 rounded-lg">
    <div 
      v-for="(videoId, index) in Array.from(liveStore.selectedVideos)" 
      :key="videoId"
      class="d-flex align-center gap-2 py-1 px-3 transition-all flex-shrink-0"
      :class="currentPreview === videoId
        ? 'bg-dark text-white elevation-2'
        : 'bg-grey-darken-3 text-white border border-subtle'"
      style="min-width: 120px; max-width: 180px; cursor: pointer;"
      @click="previewVideo(liveStore.videos.find(v => v.id === videoId))"
    >
      <div class="text-tiny font-weight-bold text-white text-truncate flex-grow-1">
        {{ index + 1 }}. {{ liveStore.videos.find(v => v.id === videoId)?.filename }}
      </div>

      <v-btn
        icon="mdi-close"
        variant="text"
        size="x-small"
        color="white"
        class="opacity-50 hover-opacity-100 ml-1"
        @click.stop="removeFromQueue(videoId)"
      />
    </div>
  </div>
</div>

            </div>
          </div>

          <!-- Broadcast Controls -->
          <div class="rounded-xl pa-6 glass-card border-subtle mt-auto">
            <v-form @submit.prevent="handleGoLive">
              <v-row>
                <v-col cols="12" md="4">
                   <div class="mb-4">
                      <label class="text-caption text-uppercase font-weight-bold text-white opacity-40 mb-1 d-block letter-spacing-1" style="font-size: 10px;">Destination</label>
                      <v-select
                        v-if="socialAccounts.length > 0"
                        v-model="selectedAccount"
                        :items="socialAccounts"
                        item-title="name"
                        item-value="id"
                        density="compact"
                        variant="outlined"
                        hide-details
                        bg-color="rgba(0,0,0,0.2)"
                        base-color="white"
                        color="primary"
                        placeholder="Select Account"
                        class="text-caption"
                      >
                        <template v-slot:item="{ props, item }">
                          <v-list-item v-bind="props" density="compact" class="py-1 min-height-0">
                            <template v-slot:prepend>
                              <v-icon :color="getPlatformColor(item.raw.provider)" size="x-small" class="mr-2">
                                {{ getPlatformIcon(item.raw.provider) }}
                              </v-icon>
                            </template>
                            <v-list-item-title class="text-caption">{{ item.title }}</v-list-item-title>
                          </v-list-item>
                        </template>
                        <template v-slot:selection="{ item }">
                           <div class="d-flex align-center">
                              <v-icon :color="getPlatformColor(item.raw.provider)" size="x-small" class="mr-2">
                                {{ getPlatformIcon(item.raw.provider) }}
                              </v-icon>
                              <span class="text-caption font-weight-medium">{{ item.title }}</span>
                           </div>
                        </template>
                      </v-select>
                      
                      <!-- Empty State Card if no accounts -->
                      <v-card v-else class="py-3 px-4 rounded-lg bg-error-subtle border-error-subtle d-flex align-center" elevation="0">
                         <v-icon color="error" class="mr-3" size="small">mdi-alert-circle-outline</v-icon>
                         <div>
                            <div class="text-caption font-weight-bold text-white opacity-90" style="font-size: 11px;">No Accounts Connected</div>
                            <router-link to="/social-accounts" class="text-caption font-weight-black text-white text-decoration-none hover-underline" style="font-size: 10px;">
                               CONNECT NOW →
                            </router-link>
                         </div>
                      </v-card>
                   </div>
                </v-col>

                <v-col cols="12" md="8">
                  <div class="d-flex flex-column h-100">
                    <label class="text-caption text-uppercase font-weight-bold text-white opacity-40 mb-1 d-block letter-spacing-1" style="font-size: 10px;">Stream Details</label>
                    <v-row dense>
                       <v-col cols="12" md="7">
                          <v-text-field
                            v-model="streamTitle"
                            density="compact"
                            variant="outlined"
                            placeholder="Stream Title"
                            hide-details
                            bg-color="rgba(0,0,0,0.2)"
                            base-color="white"
                            color="primary"
                            class="mb-2 text-caption"
                          ></v-text-field>
                          <v-text-field
                            v-model="streamDescription"
                            density="compact"
                            variant="outlined"
                            placeholder="Description (Optional)"
                            hide-details
                            bg-color="rgba(0,0,0,0.2)"
                            base-color="white"
                            color="primary"
                            class="text-caption"
                          ></v-text-field>
                       </v-col>
                       <v-col cols="12" md="5" class="d-flex flex-column justify-end pl-md-4">
                          <div class="d-flex flex-column gap-2 w-100">
                             <div class="d-flex justify-end" style="font-size: 10px;">
                                <v-checkbox
                                  v-if="liveStore.currentMode === 'library'"
                                  v-model="shouldLoop"
                                  label="Loop Playlist"
                                  density="compact"
                                  hide-details
                                  color="primary"
                                  class="text-white text-caption"
                                ></v-checkbox>
                             </div>

                             <v-btn
                               v-if="!liveStore.isLive"
                               type="submit"
                               color="error"
                               variant="flat"
                               height="40"
                               block
                               :disabled="!canGoLive"
                               :loading="liveStore.broadcastStatus === 'setting-up'"
                               class="font-weight-bold text-caption letter-spacing-1 rounded-lg"
                             >
                               <v-icon start size="small">mdi-broadcast</v-icon>
                               GO LIVE
                             </v-btn>

                             <v-btn
                               v-else
                               color="error"
                               variant="outlined"
                               height="40"
                               block
                               :loading="liveStore.broadcastStatus === 'ending'"
                               @click="handleEndStream"
                               class="font-weight-bold text-caption letter-spacing-1 rounded-lg"
                             >
                               <v-icon start size="small">mdi-stop-circle</v-icon>
                               END STREAM
                             </v-btn>
                          </div>
                       </v-col>
                    </v-row>
                  </div>
                </v-col>
              </v-row>
            </v-form>
          </div>
        </div>

        <!-- Right: Live Chat -->
        <div class="studio-chat border-s border-subtle bg-black-subtle d-flex flex-column overflow-hidden h-100" style="width: 320px; min-width: 320px;">
           <LiveChatPanel v-if="liveStore.isLive && liveStore.activeBroadcast?.liveChatId" class="flex-grow-1 h-100" />
           <div v-else class="d-flex flex-column h-100">
              <!-- Placeholder Messages -->
              <div class="flex-grow-1 d-flex flex-column align-center justify-center pa-6 text-center opacity-50">
                <v-icon size="48" color="white" class="mb-4">mdi-message-text-outline</v-icon>
                <h4 class="text-subtitle-2 font-weight-bold text-white">Live Chat</h4>
                <p class="text-caption text-white">Chat will appear here when you go live.</p>
              </div>
              
              <!-- Placeholder Input -->
              <div class="pa-3 border-t border-subtle bg-surface-transparent">
                <v-text-field
                  density="compact"
                  variant="outlined"
                  placeholder="Chat disabled"
                  hide-details
                  disabled
                  bg-color="rgba(255,255,255,0.05)"
                  class="rounded-lg"
                >
                  <template v-slot:append-inner>
                    <v-icon size="small" class="opacity-50">mdi-send</v-icon>
                  </template>
                </v-text-field>
              </div>
           </div>
        </div>
      </div>
    </div>

    <!-- RTMP Credentials Modal -->
    <v-dialog v-model="showCredentialsDialog" max-width="500">
      <v-card class="rounded-xl pa-2 bg-background border-subtle elevation-24">
        <v-card-title class="d-flex align-center text-white">
          <v-icon class="mr-3 p-2 rounded-circle bg-error-subtle" color="error" size="small">mdi-broadcast</v-icon>
          <span class="font-weight-bold">Broadcast Created</span>
        </v-card-title>
        <v-card-text class="pt-2">
          <p class="text-body-2 text-white opacity-70 mb-4">Use these credentials in OBS or your streaming software to start the feed.</p>
          
          <label class="text-caption font-weight-bold text-white opacity-50 mb-1 d-block">Server URL</label>
          <v-text-field
            :model-value="rtmpCredentials.serverUrl"
            readonly
            variant="outlined"
            density="compact"
            class="mb-3"
            bg-color="rgba(0,0,0,0.3)"
            hide-details
          >
            <template v-slot:append-inner>
              <v-btn icon="mdi-content-copy" size="small" variant="text" color="primary" @click="copyToClipboard(rtmpCredentials.serverUrl)"></v-btn>
            </template>
          </v-text-field>

          <label class="text-caption font-weight-bold text-white opacity-50 mb-1 d-block">Stream Key</label>
          <v-text-field
            :model-value="rtmpCredentials.streamKey"
            readonly
            variant="outlined"
            density="compact"
            type="password"
            bg-color="rgba(0,0,0,0.3)"
            hide-details
          >
            <template v-slot:append-inner>
              <v-btn icon="mdi-content-copy" size="small" variant="text" color="primary" @click="copyToClipboard(rtmpCredentials.streamKey)"></v-btn>
            </template>
          </v-text-field>
        </v-card-text>
        <v-card-actions class="px-4 pb-4">
          <v-spacer></v-spacer>
          <v-btn color="white" variant="text" @click="showCredentialsDialog = false">Close</v-btn>
          <v-btn color="primary" variant="flat" rounded="pill" class="px-6 font-weight-bold" @click="showCredentialsDialog = false">Done</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-container>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useLiveStore } from '@/stores/useLiveStore'
import { useAuthStore } from '@/store/auth'
import VideoLibraryItem from '@/components/Live/VideoLibraryItem.vue'
import LiveChatPanel from '@/components/Live/LiveChatPanel.vue'

const liveStore = useLiveStore()
const authStore = useAuthStore()

// Webcam state
const webcamActive = ref(false)
const localStream = ref(null)
const cameras = ref([])
const microphones = ref([])
const selectedCamera = ref(null)
const selectedMic = ref(null)

// Broadcast state
const selectedAccount = ref(null)
const streamTitle = ref('')
const streamDescription = ref('')
const shouldLoop = ref(true)
const currentPreview = ref(null)
const previewPlayer = ref(null)

// RTMP credentials (webcam mode)
const showCredentialsDialog = ref(false)
const rtmpCredentials = ref({ serverUrl: '', streamKey: '' })

// Computed
const socialAccounts = computed(() => {
  return authStore.user?.social_accounts?.filter(acc => 
    ['facebook', 'youtube', 'tiktok'].includes(acc.provider)
  ) || []
})

const canGoLive = computed(() => {
  return selectedAccount.value && streamTitle.value.trim() && (liveStore.currentMode === 'webcam' || liveStore.canGoLive)
})

// Methods
const loadDevices = async () => {
  try {
    const devices = await navigator.mediaDevices.enumerateDevices()
    cameras.value = devices.filter(d => d.kind === 'videoinput').map((d, i) => ({
      deviceId: d.deviceId,
      label: d.label || `Camera ${i + 1}`
    }))
    microphones.value = devices.filter(d => d.kind === 'audioinput').map((d, i) => ({
      deviceId: d.deviceId,
      label: d.label || `Microphone ${i + 1}`
    }))

    if (cameras.value.length) selectedCamera.value = cameras.value[0].deviceId
    if (microphones.value.length) selectedMic.value = microphones.value[0].deviceId
  } catch (error) {
    console.error('Error loading devices:', error)
  }
}

const startWebcam = async () => {
  try {
    const constraints = {
      video: { deviceId: selectedCamera.value },
      audio: { deviceId: selectedMic.value }
    }

    localStream.value = await navigator.mediaDevices.getUserMedia(constraints)
    previewPlayer.value.srcObject = localStream.value
    previewPlayer.value.play()
    previewPlayer.value.muted = true
    currentPreview.value = 'webcam'
    webcamActive.value = true
  } catch (error) {
    alert('Could not access camera: ' + error.message)
  }
}

const stopWebcam = () => {
  if (localStream.value) {
    localStream.value.getTracks().forEach(track => track.stop())
    localStream.value = null
  }
  if (previewPlayer.value) {
    previewPlayer.value.srcObject = null
  }
  currentPreview.value = null
  webcamActive.value = false
}

const previewVideo = (video) => {
  previewPlayer.value.srcObject = null
  previewPlayer.value.src = video.url
  currentPreview.value = video.id
  
  // UX: Clicking a video always selects it (adds to playlist)
  // This makes multi-selection easier than hitting the tiny checkbox
  if (!liveStore.selectedVideos.has(video.id)) {
      liveStore.toggleVideoSelection(video.id)
  }
  
  // Ensure we play immediately
  previewPlayer.value.play().catch(e => {})
}

const handleVideoEnded = () => {
    // Logic to play next video in playlist or loop
    const selectedIds = Array.from(liveStore.selectedVideos)
    if (selectedIds.length === 0) return

    const currentIndex = selectedIds.indexOf(currentPreview.value)
    
    // Check if there is a next video
    if (currentIndex < selectedIds.length - 1) {
        const nextId = selectedIds[currentIndex + 1]
        const nextVideo = liveStore.videos.find(v => v.id === nextId)
        if (nextVideo) {
            previewVideo(nextVideo)
        }
    } else if (shouldLoop.value) {
        // Loop back to start
        const firstId = selectedIds[0]
        const firstVideo = liveStore.videos.find(v => v.id === firstId)
        if (firstVideo) {
            previewVideo(firstVideo)
        }
    }
}



// Playlist Navigation
const canPlayNext = computed(() => {
    const selectedIds = Array.from(liveStore.selectedVideos)
    const currentIndex = selectedIds.indexOf(currentPreview.value)
    return currentIndex < selectedIds.length - 1
})

const canPlayPrevious = computed(() => {
    const selectedIds = Array.from(liveStore.selectedVideos)
    const currentIndex = selectedIds.indexOf(currentPreview.value)
    return currentIndex > 0
})

const playlistStatus = computed(() => {
    const selectedIds = Array.from(liveStore.selectedVideos)
    if (selectedIds.length === 0) return ''
    const currentIndex = selectedIds.indexOf(currentPreview.value)
    return `Playing ${currentIndex + 1} of ${selectedIds.length}`
})

const playNext = () => {
    const selectedIds = Array.from(liveStore.selectedVideos)
    const currentIndex = selectedIds.indexOf(currentPreview.value)
    if (currentIndex < selectedIds.length - 1) {
        const nextId = selectedIds[currentIndex + 1]
        const nextVideo = liveStore.videos.find(v => v.id === nextId)
        if (nextVideo) previewVideo(nextVideo)
    }
}

const playPrevious = () => {
    const selectedIds = Array.from(liveStore.selectedVideos)
    const currentIndex = selectedIds.indexOf(currentPreview.value)
    if (currentIndex > 0) {
        const prevId = selectedIds[currentIndex - 1]
        const prevVideo = liveStore.videos.find(v => v.id === prevId)
        if (prevVideo) previewVideo(prevVideo)
    }
}

const removeFromQueue = (videoId) => {
    // If we are removing the currently playing video, stop it
    if (currentPreview.value === videoId) {
        if (previewPlayer.value) {
            previewPlayer.value.pause()
            previewPlayer.value.src = ""
            previewPlayer.value.removeAttribute('src')
        }
        currentPreview.value = null
    }
    
    liveStore.toggleVideoSelection(videoId)
}

const handleGoLive = async () => {
  try {
    if (liveStore.currentMode === 'webcam') {
      const result = await liveStore.createBroadcast(
        selectedAccount.value,
        streamTitle.value,
        streamDescription.value
      )
      rtmpCredentials.value = {
        serverUrl: result.server_url,
        streamKey: result.stream_key
      }
      showCredentialsDialog.value = true
    } else {
      const result = await liveStore.streamPlaylist(
        selectedAccount.value,
        streamTitle.value,
        streamDescription.value,
        shouldLoop.value
      )
      if (result.details.share_url) {
        window.open(result.details.share_url, '_blank')
      }
    }
  } catch (error) {
    alert(error.response?.data?.error || 'Failed to start broadcast')
  }
}

const handleEndStream = async () => {
  if (!confirm('Are you sure you want to end this live stream?')) return

  try {
    await liveStore.endBroadcast()
    streamTitle.value = ''
    streamDescription.value = ''
  } catch (error) {
    alert(error.response?.data?.error || 'Failed to end broadcast')
  }
}

const copyToClipboard = (text) => {
  navigator.clipboard.writeText(text)
  
  // TODO: Show toast notification
}

const getPlatformIcon = (provider) => {
  const icons = {
    youtube: 'mdi-youtube',
    facebook: 'mdi-facebook',
    tiktok: 'mdi-music-note'
  }
  return icons[provider] || 'mdi-share'
}

const getPlatformColor = (provider) => {
  const colors = {
    youtube: 'red',
    facebook: 'blue',
    tiktok: 'pink'
  }
  return colors[provider] || 'grey'
}

// Lifecycle
onMounted(async () => {
  await liveStore.fetchVideos()
  await loadDevices()
})

onBeforeUnmount(() => {
  stopWebcam()
  liveStore.stopChatPolling()
  liveStore.clearSelection()
})

// UX: Auto-load video if selection changes and player is empty
watch(() => liveStore.selectedCount, (newCount) => {
    if (newCount > 0 && !currentPreview.value) {
        const firstId = liveStore.selectedVideos.values().next().value
        const video = liveStore.videos.find(v => v.id === firstId)
        if (video) {
            previewVideo(video)
        }
    }
})
</script>

<style scoped>
.studio-bg {
    background: linear-gradient(135deg, #0f0c29 0%, #302b63 100%);
}

.studio-container {
  height: calc(100vh - 84px); /* Adjusted for typical app bar height */
  max-height: calc(100vh - 84px);
  overflow: hidden;
}

/* Glassmorphism Classes */
.glass-panel {
  background: rgba(255, 255, 255, 0.03);
  backdrop-filter: blur(20px);
  border: 1px solid rgba(255, 255, 255, 0.1);
}

.glass-card {
  background: rgba(255, 255, 255, 0.05);
  backdrop-filter: blur(10px);
}

.border-subtle {
  border-color: rgba(255, 255, 255, 0.08) !important;
}

.bg-black-subtle {
    background: rgba(0,0,0,0.2);
}

.bg-white-subtle {
    background: rgba(255,255,255,0.05);
}

.bg-error-subtle {
    background: rgba(255, 82, 82, 0.1);
    border: 1px solid rgba(255, 82, 82, 0.2);
}

/* Sidebar Styles */
.studio-sidebar {
  width: 300px;
  min-width: 300px;
}

.studio-tab {
  color: rgba(255,255,255,0.5);
  border-radius: 0;
  border-bottom: 2px solid transparent;
  text-transform: uppercase;
  letter-spacing: 1px;
  font-size: 0.75rem;
  font-weight: 700;
  transition: all 0.2s ease;
}

.studio-tab:hover {
    background: rgba(255,255,255,0.03);
    color: white;
}

.studio-tab.active {
    color: rgb(var(--v-theme-primary));
    border-bottom-color: rgb(var(--v-theme-primary));
    background: linear-gradient(180deg, rgba(var(--v-theme-primary), 0.05) 0%, rgba(var(--v-theme-primary), 0) 100%);
}

/* Preview Area */
/* Preview Area */
.preview-container {
 
  width: 100%;
  min-width: 100%;
  flex: 1 0 100%;
  min-height: 20vw;
  aspect-ratio: 16 / 9;
  background: #000;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.preview-video {
  width: 100%;
  height: 100%;
  object-fit: contain;
}

.preview-placeholder {
  position: absolute;
  inset: 0;
}

/* Scrollbar */
.custom-scrollbar {
  scrollbar-width: thin;
  scrollbar-color: rgba(255,255,255,0.1) transparent;
}
.custom-scrollbar::-webkit-scrollbar {
  width: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
  background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background: rgba(255,255,255,0.1);
  border-radius: 3px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
  background: rgba(255,255,255,0.2);
}

.letter-spacing-1 {
    letter-spacing: 1px;
}

.text-tiny {
    font-size: 0.7rem;
}

.hover-underline:hover {
    text-decoration: underline !important;
}

.pulse-border {
    animation: pulse-glow 2s infinite;
}

@keyframes pulse-glow {
    0% { box-shadow: 0 0 0 0 rgba(255,255,255,0.1); }
    70% { box-shadow: 0 0 0 10px rgba(255,255,255,0); }
    100% { box-shadow: 0 0 0 0 rgba(255,255,255,0); }
}
</style>

