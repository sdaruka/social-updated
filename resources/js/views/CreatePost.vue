<template>
  <v-container fluid class="pa-0 fill-height align-start">
    <v-row class="fill-height">
      <!-- Left Column: Editor -->
      <v-col cols="12" lg="7" xl="8" class="pa-3 pa-md-4">

        <div>
          <h1 class="text-h4 font-weight-black text-white mb-1 gradient-text">Create Post</h1>
        </div>

        <!-- Channel Selector (Moved to Top) -->
        <v-autocomplete v-model="selectedAccounts" :items="accounts" item-title="name" item-value="id"
          label="Select Channels" multiple chips closable-chips variant="outlined" density="comfortable"
          class="mb-4 premium-input" bg-color="rgba(30, 30, 30, 0.6)" hide-details
          placeholder="Choose where to post...">
          <template v-slot:chip="{ props, item }">
            <v-chip v-bind="props" :prepend-icon="providerIcons[item.raw.provider]"
              :color="providerColors[item.raw.provider] === '#000000' ? 'white' : providerColors[item.raw.provider]"
              variant="flat" class="font-weight-bold" size="small">
              {{ item.raw.name }}
            </v-chip>
          </template>
          <template v-slot:item="{ props, item }">
            <v-list-item v-bind="props" :prepend-icon="providerIcons[item.raw.provider]" :title="item.raw.name"
              density="compact">
              <template v-slot:prepend>
                <v-icon
                  :color="providerColors[item.raw.provider] === '#000000' ? 'white' : providerColors[item.raw.provider]">{{
                    providerIcons[item.raw.provider] }}</v-icon>
              </template>
            </v-list-item>
          </template>
        </v-autocomplete>

        <v-card class="glass-card rounded-xl overflow-hidden" elevation="0">

          <!-- Tabs (Icons Only) -->
          <div class="px-4 pt-4 border-bottom border-opacity-5">
            <v-tabs v-model="activeTab" bg-color="transparent" color="primary" class="custom-tabs" density="compact">
              <v-tab value="general" class="rounded-t-lg" style="min-width: 60px;">
                <v-icon size="20">mdi-pencil-outline</v-icon>
                <v-tooltip activator="parent" location="top">General Content</v-tooltip>
              </v-tab>
              <v-tab v-for="p in activeProviders" :key="p" :value="p" class="rounded-t-lg" style="min-width: 60px;">
                <v-icon size="20" :color="providerColors[p] === '#000000' ? 'white' : providerColors[p]">{{
                  providerIcons[p]
                  }}</v-icon>
                <v-tooltip activator="parent" location="top" class="text-capitalize">{{ p }}</v-tooltip>
              </v-tab>
            </v-tabs>
          </div>

          <v-window v-model="activeTab" class="pa-4">
            <!-- General Tab -->
            <v-window-item value="general">

              <!-- Content Area -->
              <div class="position-relative mb-4">
                <v-textarea v-model="form.content" label="What's on your mind?" variant="outlined" rows="4" auto-grow
                  density="comfortable" color="primary" theme="dark" class="premium-input"
                  placeholder="Write your masterpiece..." hide-details bg-color="rgba(0,0,0,0.2)"></v-textarea>

                <!-- AI Button Floating inside -->
                <div class="position-absolute bottom-0 right-0 ma-2">
                  <v-btn size="x-small" rounded="pill" variant="flat"
                    class="ai-gradient-btn text-white font-weight-bold" prepend-icon="mdi-auto-fix"
                    @click="openAiDialog">
                    AI Enhance
                  </v-btn>
                </div>
              </div>

              <!-- Hashtags -->
              <v-text-field v-model="form.hashtags" label="Hashtags" variant="outlined" color="primary"
                density="compact" placeholder="#marketing #viral" prepend-inner-icon="mdi-pound"
                bg-color="rgba(0,0,0,0.2)" class="premium-input mb-4" hide-details></v-text-field>

              <!-- Media Selection -->
              <div class="mb-4">
                <div class="d-flex align-center justify-space-between mb-2">
                  <div class="d-flex align-center gap-2">
                    <v-icon color="primary" size="18">mdi-image-multiple-outline</v-icon>
                    <span class="text-caption font-weight-bold text-white text-uppercase">Media Assets</span>
                  </div>
                  <v-btn variant="text" color="primary" size="x-small" class="font-weight-bold" prepend-icon="mdi-plus"
                    @click="mediaDialog = true">
                    Manage
                  </v-btn>
                </div>

                <v-slide-group show-arrows>
                  <v-slide-group-item v-for="media in selectedMedia" :key="media.id">
                    <div class="position-relative ma-1 group-hover">
                      <v-card class="rounded-lg overflow-hidden border-opacity-10" width="80" height="80" border>
                        <v-img
                          :src="media.type === 'video' ? (media.thumbnail_url || '/images/video-placeholder.jpg') : media.url"
                          aspect-ratio="1" cover></v-img>
                      </v-card>
                      <div class="position-absolute top-0 right-0 ma-0 d-flex flex-column gap-1" style="z-index: 2;">
                        <v-btn icon="mdi-close" size="x-small" color="red" class="delete-btn" elevation="2"
                          style="transform: scale(0.7);" @click="removeMedia(media.id)"></v-btn>

                        <v-menu v-if="media.type === 'video'" transition="scale-transition">
                          <template v-slot:activator="{ props }">
                            <v-btn v-bind="props" icon="mdi-cog" size="x-small" color="primary"
                              class="edit-btn shadow-glow" elevation="2" style="transform: scale(0.7);"></v-btn>
                          </template>
                          <v-list density="compact" class="glass-card border-white border-opacity-10">
                            <v-list-subheader class="text-uppercase font-weight-bold text-caption">Video
                              Tools</v-list-subheader>
                            <v-list-item prepend-icon="mdi-crop" title="Reformat Ratio"
                              @click="openReformatDialog(media)">
                            </v-list-item>
                            <v-list-item prepend-icon="mdi-image-edit" title="Thumbnail Studio"
                              @click="openThumbnailStudio(media)">
                            </v-list-item>
                            <v-list-item prepend-icon="mdi-watermark" title="Add Watermark"
                              @click="applyWatermark(media)">
                            </v-list-item>
                          </v-list>
                        </v-menu>
                      </div>
                    </div>
                  </v-slide-group-item>
                  <v-slide-group-item v-if="selectedMedia.length === 0">
                    <div
                      class="rounded-lg border-dashed d-flex align-center justify-center ma-1 cursor-pointer hover-glow"
                      style="width: 80px; height: 80px; border-color: rgba(255,255,255,0.2)"
                      @click="mediaDialog = true">
                      <v-icon color="white" class="opacity-30" size="20">mdi-plus</v-icon>
                    </div>
                  </v-slide-group-item>
                </v-slide-group>
              </div>

              <!-- Scheduling -->
              <v-sheet class="rounded-lg pa-3 bg-transparent border-opacity-10" border>
                <div class="d-flex align-center justify-space-between">
                  <div class="d-flex align-center gap-3">
                    <v-avatar color="primary" variant="tonal" rounded size="32">
                      <v-icon size="16">mdi-calendar-clock</v-icon>
                    </v-avatar>
                    <div>
                      <div class="text-caption font-weight-bold text-white">Schedule Post</div>
                    </div>
                  </div>
                  <v-switch v-model="isScheduled" color="primary" hide-details inset density="compact"></v-switch>
                </div>

                <v-expand-transition>
                  <div v-if="isScheduled" class="mt-2 pt-2 border-top border-opacity-5">
                    <v-row dense align="center">
                      <v-col cols="12">
                        <input type="datetime-local" v-model="scheduledAt"
                          class="custom-date-input w-100 text-white text-caption mb-2" style="padding: 4px;" />
                      </v-col>
                    </v-row>

                    <!-- Recommended Times -->
                    <div class="mt-2">
                      <div class="text-caption font-weight-bold text-white opacity-40 mb-2">Recommended Times</div>
                      <div class="d-flex flex-wrap gap-2">
                        <v-chip v-for="t in recommendedTimes" :key="t.label" size="x-small" variant="tonal"
                          color="primary" @click="setRecommendedTime(t)" class="cursor-pointer">
                          {{ t.label }}
                        </v-chip>
                        <v-btn v-if="recommendedTimes.length === 0" variant="text" size="x-small" color="primary"
                          prepend-icon="mdi-refresh" @click="fetchRecommendedTimes" :loading="loadingTimes">
                          Get Suggestions
                        </v-btn>
                      </div>
                    </div>
                  </div>
                </v-expand-transition>
              </v-sheet>
            </v-window-item>

            <!-- YouTube Tab -->
            <v-window-item value="youtube">
              <YouTubeSettings v-model="versions.youtube" />
            </v-window-item>

            <!-- TikTok Tab -->
            <v-window-item value="tiktok">
              <TikTokSettings v-model="versions.tiktok" v-model:consent="tiktokConsent"
                :privacy-options="tiktokPrivacyOptions" />
            </v-window-item>

            <!-- Facebook Tab -->
            <v-window-item value="facebook">
              <FacebookSettings v-model="versions.facebook" />
            </v-window-item>

            <!-- Instagram Tab -->
            <v-window-item value="instagram">
              <InstagramSettings v-model="versions.instagram" />
            </v-window-item>

            <!-- LinkedIn Tab -->
            <v-window-item value="linkedin">
              <LinkedInSettings v-model="versions.linkedin" />
            </v-window-item>

            <!-- Twitter Tab -->
            <v-window-item value="twitter">
              <TwitterSettings v-model="versions.twitter" />
            </v-window-item>

            <!-- Google Tab -->
            <v-window-item value="google">
              <GoogleSettings v-model="versions.google" />
            </v-window-item>
          </v-window>

          <!-- Footer Actions -->
          <div class="pa-4 border-top border-opacity-5 d-flex justify-end gap-3 bg-surface-darken-1">
            <v-btn variant="text" color="grey-lighten-1" rounded="xl" size="small"
              class="text-capitalize letter-spacing-0" prepend-icon="mdi-history" :loading="isDrafting"
              @click="saveDraft">
              Draft
            </v-btn>
            <v-btn color="primary" rounded="xl"
              class="px-6 font-weight-bold text-capitalize letter-spacing-0 shadow-glow" :loading="submitting"
              :disabled="!isValid" @click="submitPost" elevation="2" size="default" prepend-icon="mdi-rocket-launch">
              {{ scheduledAt ? 'Schedule' : 'Publish' }}
            </v-btn>
          </div>
        </v-card>
      </v-col>

      <!-- Right Column: Preview only (since accounts moved) -->
      <v-col cols="12" lg="5" xl="4"
        class="pa-4 pa-md-6 bg-surface-darken-1 h-100 border-start border-white border-opacity-5">

        <!-- Info / Tip -->
        <div class="mb-8">
          <h2 class="text-h6 font-weight-bold text-white mb-2 pl-2 border-start-primary">Live Preview</h2>
          <div class="text-caption text-grey pl-2">See how your post will look on mobile devices</div>
        </div>

        <!-- Phone Preview -->
        <PostPreview :layout-mode="previewLayoutMode" :account-name="previewAccountName" :media="selectedMedia"
          :content="previewContent" :title="previewTitle" :tiktok-settings="versions.tiktok"
          :hashtags="form.hashtags" />

      </v-col>
    </v-row>

    <!-- AI Dialog -->
    <v-dialog v-model="aiDialog" max-width="500">
      <v-card class="glass-card rounded-xl pa-4 border-primary-glow">
        <v-card-title class="text-h6 font-weight-bold gradient-text">
          <v-icon color="primary" class="mr-2">mdi-auto-fix</v-icon>
          AI Assistant
        </v-card-title>
        <v-card-text>
          <div class="text-body-2 text-grey-lighten-1 mb-4">Let our AI craft the perfect caption for you.</div>
          <v-textarea v-model="aiTopic" label="What is this post about?"
            placeholder="e.g., Launching our new summer collection... sale starts tomorrow..." variant="outlined"
            rows="3" auto-grow class="premium-input" bg-color="rgba(0,0,0,0.3)"></v-textarea>

          <v-select v-model="aiTone" :items="aiTones" label="Tone of Voice" variant="outlined" density="compact"
            class="premium-input mt-4" bg-color="rgba(0,0,0,0.3)" hide-details></v-select>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn variant="text" @click="aiDialog = false" class="text-capitalize">Cancel</v-btn>
          <v-btn variant="tonal" rounded="pill" class="mr-2 px-6 text-white font-weight-bold text-capitalize"
            :loading="aiLoading" @click="generateViralAIContent" :disabled="!aiTopic">
            🔥 Viral Mode
          </v-btn>
          <v-btn rounded="pill" class="ai-gradient-btn px-6 text-white font-weight-bold text-capitalize"
            :loading="aiLoading" @click="generateAIContent" :disabled="!aiTopic">
            Standard
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Thumbnail Studio Dialog -->
    <v-dialog v-model="thumbnailDialog" max-width="800">
      <v-card class="glass-card rounded-xl pa-4 border-primary-glow overflow-hidden">
        <v-card-title class="text-h6 font-weight-bold gradient-text d-flex align-center">
          <v-icon color="primary" class="mr-2">mdi-image-multiple</v-icon>
          Thumbnail Studio
          <v-spacer></v-spacer>
          <v-btn icon="mdi-close" variant="text" size="small" @click="thumbnailDialog = false"></v-btn>
        </v-card-title>

        <v-card-text class="pa-0">
          <div v-if="framesLoading" class="d-flex flex-column align-center justify-center py-12">
            <v-progress-circular indeterminate color="primary" size="64" class="mb-4"></v-progress-circular>
            <div class="text-body-1 font-weight-bold text-white">Extracting Frames...</div>
            <div class="text-caption text-grey">Analyzing your video for high-engagement moments</div>
          </div>

          <v-row v-else class="ma-0 pa-4">
            <v-col v-for="(frame, index) in extractedFrames" :key="index" cols="6" sm="4" md="2.4">
              <v-hover v-slot="{ isHovering, props }">
                <v-card v-bind="props" class="rounded-lg overflow-hidden position-relative cursor-pointer"
                  :class="{ 'border-primary border-opacity-100 border-2': selectedFrameIndex === index }"
                  @click="selectedFrameIndex = index" elevation="4">
                  <v-img :src="frame.url" aspect-ratio="16/9" cover></v-img>
                  <div
                    class="position-absolute bottom-0 right-0 bg-black-opacity-50 px-1 rounded-tl-lg text-caption text-white">
                    {{ frame.timestamp }}s
                  </div>
                  <v-overlay :model-value="isHovering || selectedFrameIndex === index" contained
                    class="align-center justify-center" :scrim="selectedFrameIndex === index ? 'primary' : 'black'">
                    <v-icon size="32" color="white">{{ selectedFrameIndex === index ? 'mdi-check-circle' :
                      'mdi-plus-circle'
                      }}</v-icon>
                  </v-overlay>
                </v-card>
              </v-hover>
            </v-col>
          </v-row>
        </v-card-text>

        <v-divider class="border-opacity-10"></v-divider>

        <v-card-actions class="pa-4">
          <v-btn prepend-icon="mdi-upload" variant="outlined" rounded="pill" size="small" class="text-capitalize"
            @click="$refs.customThumbInput.click()">
            Upload Custom
          </v-btn>
          <input type="file" ref="customThumbInput" hidden accept="image/*" @change="onCustomThumbnailUpload">
          <v-spacer></v-spacer>
          <v-btn color="primary" rounded="xl" @click="saveSelectedThumbnail"
            :disabled="selectedFrameIndex === null && !customThumbnail" class="px-6 shadow-glow">
            Set as Thumbnail
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Reformat Dialog -->
    <v-dialog v-model="reformatDialog" max-width="450">
      <v-card class="glass-card rounded-xl pa-4 border-primary-glow">
        <v-card-title class="text-h6 font-weight-bold gradient-text">
          <v-icon color="primary" class="mr-2">mdi-crop-rotate</v-icon>
          Reformat Video
        </v-card-title>
        <v-card-text>
          <div class="text-body-2 text-grey-lighten-1 mb-6">Choose an aspect ratio for your target platform.</div>

          <v-btn-toggle v-model="targetRatio" mandatory color="primary" variant="outlined"
            class="d-flex gap-2 w-100 mb-6">
            <v-btn value="9:16" class="flex-grow-1 border-opacity-20 d-flex flex-column py-2" style="height: auto;">
              <v-icon>mdi-cellphone</v-icon> <span class="text-caption mt-1">9:16</span>
              <v-tooltip activator="parent">TikTok/Reels</v-tooltip>
            </v-btn>
            <v-btn value="16:9" class="flex-grow-1 border-opacity-20 d-flex flex-column py-2" style="height: auto;">
              <v-icon>mdi-television</v-icon> <span class="text-caption mt-1">16:9</span>
              <v-tooltip activator="parent">YouTube</v-tooltip>
            </v-btn>
            <v-btn value="1:1" class="flex-grow-1 border-opacity-20 d-flex flex-column py-2" style="height: auto;">
              <v-icon>mdi-square</v-icon> <span class="text-caption mt-1">1:1</span>
              <v-tooltip activator="parent">Instagram</v-tooltip>
            </v-btn>
          </v-btn-toggle>

          <v-select v-model="reformatMethod" :items="['pad', 'crop']" label="Resizing Method" variant="outlined"
            density="compact" bg-color="rgba(0,0,0,0.2)"></v-select>
        </v-card-text>
        <v-card-actions>
          <v-spacer></v-spacer>
          <v-btn variant="text" @click="reformatDialog = false" class="text-capitalize">Cancel</v-btn>
          <v-btn color="primary" rounded="xl" :loading="reformatting" @click="applyReformat" class="px-6">
            Apply Changes
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Media Picker Dialog -->
    <v-dialog v-model="mediaDialog" width="1000" scrollable>
      <v-card class="glass-card rounded-xl border-white border-opacity-10">
        <v-card-title
          class="pa-6 border-bottom border-white border-opacity-5 d-flex justify-space-between align-center">
          <span class="text-h6 font-weight-bold text-white">Media Library</span>
          <v-btn icon="mdi-close" variant="text" @click="mediaDialog = false"></v-btn>
        </v-card-title>
        <v-card-text class="pa-6" style="height: 600px">
          <div class="d-flex align-center gap-2 mb-6">
            <v-text-field v-model="mediaSearch" placeholder="Search assets..." density="compact" variant="outlined"
              hide-details prepend-inner-icon="mdi-magnify" class="premium-input" style="max-width: 300px"
              bg-color="rgba(0,0,0,0.2)"></v-text-field>
          </div>

          <v-row v-if="mediaLoading" class="fill-height align-center justify-center">
            <v-progress-circular indeterminate color="primary"></v-progress-circular>
          </v-row>
          <v-row v-else>
            <v-col v-for="item in mediaItems" :key="item.id" cols="4" sm="3" md="2">
              <v-card class="rounded-lg overflow-hidden cursor-pointer h-100 transition-fast card-hover-scale"
                :class="{ 'media-selected': selectedMedia.some(m => m.id === item.id) }"
                @click="toggleMediaSelection(item)" elevation="4">
                <v-img :src="item.type === 'video' ? (item.thumbnail_url || '/images/video-placeholder.jpg') : item.url"
                  aspect-ratio="1" cover></v-img>
                <div v-if="selectedMedia.some(m => m.id === item.id)" class="selection-overlay">
                  <v-icon color="white" size="32">mdi-check-circle</v-icon>
                </div>
                <span v-if="item.type === 'video' && item.duration"
                  class="position-absolute bottom-0 end-0 text-white text-caption px-1 bg-black bg-opacity-75 font-weight-bold"
                  style="font-size: 10px; border-top-left-radius: 4px;">
                  {{ formatDuration(item.duration) }}
                </span>
              </v-card>
            </v-col>
          </v-row>
        </v-card-text>
        <v-card-actions class="pa-6 border-top border-white border-opacity-5 bg-surface-darken-1">
          <span class="text-caption text-white opacity-60 ml-2">{{ selectedMedia.length }} assets selected</span>
          <v-spacer></v-spacer>
          <v-btn color="primary" variant="flat" rounded="pill" class="px-8 font-weight-bold box-shadow-glow"
            @click="mediaDialog = false">Insert Media</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Snackbar -->
    <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000" location="bottom right" variant="tonal"
      class="mb-4 mr-4">
      <div class="d-flex align-center">
        <v-icon :icon="snackbar.color === 'success' ? 'mdi-check-circle' : 'mdi-alert-circle'" class="mr-2"></v-icon>
        <span class="font-weight-medium">{{ snackbar.text }}</span>
      </div>
    </v-snackbar>

  </v-container>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import apiClient from '../api'
import MediaPicker from '../components/MediaPicker.vue';
import PostPreview from '../components/PostPreview.vue';
import YouTubeSettings from '../components/platform-settings/YouTubeSettings.vue';
import TikTokSettings from '../components/platform-settings/TikTokSettings.vue';
import FacebookSettings from '../components/platform-settings/FacebookSettings.vue';
import InstagramSettings from '../components/platform-settings/InstagramSettings.vue';
import LinkedInSettings from '../components/platform-settings/LinkedInSettings.vue';
import TwitterSettings from '../components/platform-settings/TwitterSettings.vue';
import GoogleSettings from '../components/platform-settings/GoogleSettings.vue';

const router = useRouter()
const route = useRoute()
const activeTab = ref('general')
const accounts = ref([])
const selectedAccounts = ref([])
const selectedMedia = ref([])
const isScheduled = ref(false)
const scheduledAt = ref('')
const recommendedTimes = ref([])
const loadingTimes = ref(false)
const submitting = ref(false)

const form = ref({
  content: '',
  hashtags: '',
  title: ''
})

const previewContent = computed(() => {
  const tab = activeTab.value
  if (tab === 'tiktok') return versions.value.tiktok.content || form.value.content || 'Start writing to see your preview...'
  if (tab === 'youtube') return versions.value.youtube.description || form.value.content || 'Start writing to see your preview...'
  if (['facebook', 'instagram', 'linkedin', 'twitter', 'google'].includes(tab)) {
    return versions.value[tab].content || form.value.content || 'Start writing to see your preview...'
  }
  return form.value.content || 'Start writing to see your preview...'
})

const previewAccountName = computed(() => {
  if (activeTab.value && activeTab.value !== 'general') {
    const platformAcc = accounts.value.find(a =>
      selectedAccounts.value.includes(a.id) && a.provider === activeTab.value
    )
    if (platformAcc) return `@${platformAcc.name || platformAcc.username || 'username'}`
  }

  if (selectedAccounts.value.length > 0) {
    const acc = accounts.value.find(a => a.id === selectedAccounts.value[0])
    if (acc) return `@${acc.name || acc.username || 'username'}`
  }
  return '@username'
})

const versions = ref({
  youtube: { title: '', description: '', visibility: 'public' },
  tiktok: {
    content: '',
    privacy_level: 'PUBLIC_TO_EVERYONE',
    disable_comment: false,
    disable_duet: false,
    disable_stitch: false,
    disclose_video_content: false,
    brand_organic_toggle: false,
    branded_content_toggle: false,
    ai_generated_content: false
  },
  facebook: { content: '' },
  instagram: { content: '' },
  linkedin: { content: '' },
  twitter: { content: '' },
  google: { content: '' },
})

const tiktokPrivacyOptions = [
  { value: 'PUBLIC_TO_EVERYONE', label: 'Everyone' },
  { value: 'MUTUAL_FOLLOW_FRIENDS', label: 'Friends' },
  { value: 'SELF_ONLY', label: 'Only You' }
]

const tiktokConsent = ref(true) // Default to checked

// AI Assistant
const aiDialog = ref(false)
const aiTopic = ref('')
const aiTone = ref('professional')
const aiLoading = ref(false)

const aiTones = [
  { title: '💼 Professional', value: 'professional' },
  { title: '😊 Friendly', value: 'friendly' },
  { title: '🔥 Excited', value: 'excited' },
  { title: '😂 Funny', value: 'funny' },
  { title: '📝 Concise', value: 'concise' },
  { title: '💡 Inspirational', value: 'inspirational' }
]

// Snackbar
const snackbar = ref({
  show: false,
  text: '',
  color: 'success'
})

// Thumbnail Studio State
const thumbnailDialog = ref(false)
const framesLoading = ref(false)
const extractedFrames = ref([])
const selectedFrameIndex = ref(null)
const customThumbnail = ref(null)
const currentEditingMedia = ref(null)

// Reformat State
const reformatDialog = ref(false)
const reformatting = ref(false)
const targetRatio = ref('9:16')
const reformatMethod = ref('pad')

const showMessage = (text, color = 'success') => {
  snackbar.value = { show: true, text, color }
}

const providerIcons = {
  facebook: 'mdi-facebook',
  instagram: 'mdi-instagram',
  google: 'mdi-google',
  youtube: 'mdi-youtube',
  linkedin: 'mdi-linkedin',
  twitter: 'mdi-twitter',
  tiktok: 'mdi-music-note',
}

const providerColors = {
  facebook: '#1877F2',
  instagram: '#E4405F',
  google: '#DB4437',
  youtube: '#FF0000',
  linkedin: '#0A66C2',
  twitter: '#000000',
  tiktok: '#000000', // Will be handled in template to show white
}

const activeProviders = computed(() => {
  const providers = new Set()
  selectedAccounts.value.forEach(id => {
    const acc = accounts.value.find(a => a.id === id)
    if (acc) providers.add(acc.provider)
  })
  return Array.from(providers)
})

const previewLayoutMode = computed(() => {
  if (activeTab.value === 'tiktok') return 'tiktok'
  if (activeTab.value === 'youtube') return 'youtube'
  if (['facebook', 'instagram', 'linkedin', 'twitter', 'google'].includes(activeTab.value)) return 'standard'

  // General tab fallback - prioritize tiktok if selected
  if (activeProviders.value.includes('tiktok')) return 'tiktok'
  return 'standard'
})

const previewTitle = computed(() => {
  if (activeTab.value === 'youtube') return versions.value.youtube.title || form.value.title || 'Video Title'
  return form.value.title || ''
})

const isValid = computed(() => {
  if (selectedAccounts.value.length === 0) return false

  // General Check: Must have content OR media
  if (!form.value.content && selectedMedia.value.length === 0) return false

  // PLATFORM SPECIFIC RULES
  const providers = activeProviders.value;

  // Instagram: MUST have media
  if (providers.includes('instagram')) {
    if (selectedMedia.value.length === 0) return false
  }

  // TikTok: MUST have media (Video)
  // Logic simplified: just check media presence for now, backend checks type
  if (providers.includes('tiktok')) {
    if (selectedMedia.value.length === 0) return false
    if (!tiktokConsent.value) return false
    // If disclosed, must select at least one type
    if (versions.value.tiktok.disclose_video_content) {
      if (!versions.value.tiktok.brand_organic_toggle && !versions.value.tiktok.branded_content_toggle) return false
    }
  }

  // YouTube: MUST have media (Video) & Title
  if (providers.includes('youtube')) {
    if (selectedMedia.value.length === 0) return false
    if (!versions.value.youtube.title && !form.value.title) return false
  }

  return true
})

// Sync General Content to Platform Versions
watch(() => form.value.content, (newContent) => {
  // Sync to all simple content fields
  ['facebook', 'instagram', 'linkedin', 'twitter', 'google'].forEach(p => {
    versions.value[p].content = newContent;
  });

  // Sync to specific fields
  versions.value.youtube.description = newContent;
  versions.value.tiktok.content = newContent;
});

// Sync General Title to Platform Versions
watch(() => form.value.title, (newTitle) => {
  versions.value.youtube.title = newTitle;
});

// Media Dialog Logic
const mediaDialog = ref(false)
const mediaItems = ref([])
const mediaLoading = ref(false)
const mediaSearch = ref('')

const fetchAccounts = async () => {
  try {
    const response = await apiClient.get('/social-accounts')
    accounts.value = response.data.accounts || response.data.data
    // Auto-select first if available and none selected
    if (accounts.value.length > 0 && selectedAccounts.value.length === 0 && !route.params.id) {
      // selectedAccounts.value = [accounts.value[0].id]
    }

    // Check for AI draft (only if not editing)
    const draft = sessionStorage.getItem('ai_draft')
    if (draft && !route.params.id) {
      const { type, data } = JSON.parse(draft)
      if (type === 'full_post') {
        form.value.title = data.title
        form.value.content = data.content
        form.value.hashtags = data.hashtags

        // Handle Media
        if (data.media && Array.isArray(data.media)) {
          selectedMedia.value = data.media.map((m, index) => {
            const url = typeof m === 'string' ? m : (m.src || m.url);
            return {
              id: m.id || `temp_${Date.now()}_${index}`, // Temp ID if missing
              url: url,
              type: 'image', // Assume image for now
              thumbnail_url: url
            };
          });
        }
      } else if (type === 'hashtags') {
        form.value.hashtags = data
      } else {
        form.value.content = data
      }
      sessionStorage.removeItem('ai_draft')
    }
  } catch (err) {
    console.error('Fetch accounts failed', err)
    showMessage('Failed to load accounts', 'error')
  }
}

const loadPost = async (id) => {
  try {
    const res = await apiClient.get(`/posts/${id}`)
    const post = res.data.post || res.data.data

    // Populate Form
    form.value.title = post.title || ''
    form.value.content = typeof post.content === 'object' ? (post.content.content || '') : post.content
    form.value.hashtags = post.hashtags || ''

    // Populate Versions
    if (post.versions) {
      // Merge deeper to avoid overwriting defaults if keys missing
      Object.keys(versions.value).forEach(key => {
        if (post.versions[key]) {
          Object.assign(versions.value[key], post.versions[key])
        }
      })
    }

    // Media
    if (post.media) {
      selectedMedia.value = post.media
    }

    // Accounts
    if (post.platform_accounts) {
      selectedAccounts.value = post.platform_accounts.map(String).map(id => parseInt(id)) // Ensure integers if needed
    }

    // Schedule
    if (post.scheduled_at) {
      scheduledAt.value = post.scheduled_at.substring(0, 16)
      isScheduled.value = true
    }
  } catch (err) {
    console.error('Failed to load post', err)
    showMessage('Failed to load post data', 'error')
  }
}

const fetchMedia = async () => {
  mediaLoading.value = true
  try {
    const response = await apiClient.get('/media', { params: { limit: 50 } })
    mediaItems.value = response.data.data
  } catch (err) {
    console.error('Fetch media failed', err)
    showMessage('Failed to load media', 'error')
  } finally {
    mediaLoading.value = false
  }
}

onMounted(async () => {
  await fetchAccounts()
  await fetchMedia()

  // Restore accounts from localStorage if not editing
  if (!route.params.id) {
    const savedAccounts = localStorage.getItem('create_post_selected_accounts')
    if (savedAccounts) {
      try {
        const parsed = JSON.parse(savedAccounts)
        // Filter to ensure they still exist in fetched accounts
        const validIds = parsed.filter(id => accounts.value.some(a => a.id === id))
        if (validIds.length > 0) {
          selectedAccounts.value = validIds
        }
      } catch (e) {
        console.error('Failed to parse saved accounts', e)
      }
    }
  }

  if (route.params.id) {
    await loadPost(route.params.id)
  }
})

const toggleAccount = (id) => {
  const index = selectedAccounts.value.indexOf(id)
  if (index === -1) selectedAccounts.value.push(id)
  else selectedAccounts.value.splice(index, 1)
}

// Persist selected accounts
watch(selectedAccounts, (newVal) => {
  localStorage.setItem('create_post_selected_accounts', JSON.stringify(newVal))
}, { deep: true })

const toggleMediaSelection = (item) => {
  const index = selectedMedia.value.findIndex(m => m.id === item.id)
  if (index === -1) selectedMedia.value.push(item)
  else selectedMedia.value.splice(index, 1)
}

const formatDuration = (seconds) => {
  if (!seconds) return '';
  const m = Math.floor(seconds / 60);
  const s = Math.floor(seconds % 60);
  return `${m}:${s.toString().padStart(2, '0')}`;
};

const removeMedia = (id) => {
  selectedMedia.value = selectedMedia.value.filter(m => m.id !== id)
}

const getSmartSchedule = async () => {
  if (selectedAccounts.value.length === 0) {
    showMessage('Please select at least one account first.', 'warning')
    return
  }
  try {
    const response = await apiClient.post('/scheduling/smart-schedule', {
      accounts: selectedAccounts.value
    })
    if (response.data.time) {
      const date = new Date(response.data.time)
      const yr = date.getFullYear()
      const mo = String(date.getMonth() + 1).padStart(2, '0')
      const dy = String(date.getDate()).padStart(2, '0')
      const hr = String(date.getHours()).padStart(2, '0')
      const mn = String(date.getMinutes()).padStart(2, '0')
      scheduledAt.value = `${yr}-${mo}-${dy}T${hr}:${mn}`
      isScheduled.value = true
      showMessage('Optimized time set!')
    }
  } catch (err) {
    console.error('Smart schedule failed', err)
    showMessage('Failed to optimize schedule', 'error')
  }
}

const fetchRecommendedTimes = async () => {
  loadingTimes.value = true
  try {
    const response = await apiClient.get('/analytics/recommended-best-times', {
      params: { platform: activeProviders.value[0] || null }
    })
    recommendedTimes.value = response.data.suggestions || []
  } catch (err) {
    console.error('Failed to fetch recommended times', err)
  } finally {
    loadingTimes.value = false
  }
}

const setRecommendedTime = (t) => {
  // Determine next occurrence of this day and hour
  const now = new Date()
  let target = new Date()

  // Set to target hour/minute
  target.setHours(t.hour, 0, 0, 0)

  // Adjust day
  let currentDay = now.getDay()
  let daysDiff = (t.day - currentDay + 7) % 7

  // If it's today but the hour has passed, move to next week
  if (daysDiff === 0 && now.getHours() >= t.hour) {
    daysDiff = 7
  }

  target.setDate(now.getDate() + daysDiff)

  const yr = target.getFullYear()
  const mo = String(target.getMonth() + 1).padStart(2, '0')
  const dy = String(target.getDate()).padStart(2, '0')
  const hr = String(target.getHours()).padStart(2, '0')
  const mn = String(target.getMinutes()).padStart(2, '0')
  scheduledAt.value = `${yr}-${mo}-${dy}T${hr}:${mn}`
  showMessage(`Scheduled for ${t.label}`)
}

const openAiDialog = () => {
  if (form.value.content && form.value.content.trim().length > 0) {
    aiTopic.value = form.value.content
  } else {
    aiTopic.value = ''
  }
  aiDialog.value = true
}

const generateAIContent = async () => {
  if (!aiTopic.value) return
  aiLoading.value = true
  try {
    const response = await apiClient.post('/ai/suggest', {
      type: 'full_post',
      context: aiTopic.value,
      platform: 'general',
      tone: aiTone.value
    })

    if (response.data.job_id) {
      await pollForContent(response.data.job_id)
    } else {
      showMessage('Unexpected response from AI service.', 'error')
      aiLoading.value = false
    }
  } catch (err) {
    console.error('AI Generation Failed', err)
    if (err.response?.status === 402) {
      showMessage(err.response.data.message || 'Plan limit reached. Upgrade to continue.', 'warning')
    } else {
      showMessage(err.response?.data?.message || 'AI generation failed', 'error')
    }
    aiLoading.value = false
  }
}

const generateViralAIContent = async () => {
  if (!aiTopic.value) return
  aiLoading.value = true
  try {
    const response = await apiClient.post('/ai/generate-viral', {
      context: aiTopic.value,
      platform: activeProviders.value[0] || 'general',
      tone: aiTone.value
    })

    if (response.data.job_id) {
      await pollForContent(response.data.job_id)
    } else {
      showMessage('Unexpected response from AI service.', 'error')
      aiLoading.value = false
    }
  } catch (err) {
    console.error('Viral AI Generation Failed', err)
    showMessage(err.response?.data?.message || 'Viral AI generation failed', 'error')
    aiLoading.value = false
  }
}

const pollForContent = async (jobId) => {
  const poll = setInterval(async () => {
    try {
      const res = await apiClient.get(`/ai/status/${jobId}`)

      if (res.data.status === 'completed') {
        clearInterval(poll)

        // Parse Content
        const content = res.data.content
        // Simple parsing for now, assuming the job formats it roughly correct
        // We'll take the first valid looking block or the whole text
        const blocks = content.split('|||')
        const suggestionText = blocks[0] || content

        // Extract parts if formatted
        let title = null
        let body = suggestionText
        let hashtags = null

        const titleMatch = suggestionText.match(/\[TITLE\](.*?)\[\/TITLE\]/si)
        if (titleMatch) title = titleMatch[1].trim()

        const contentMatch = suggestionText.match(/\[CONTENT\](.*?)\[\/CONTENT\]/si)
        if (contentMatch) body = contentMatch[1].trim()

        const hashMatch = suggestionText.match(/\[HASHTAGS\](.*?)\[\/HASHTAGS\]/si)
        if (hashMatch) hashtags = hashMatch[1].trim()

        // Apply
        form.value.content = body.replace(/\[.*?\]/g, '').trim() // Cleanup tags if regex failed to capture cleanly
        if (hashtags) form.value.hashtags = hashtags
        if (title) {
          form.value.title = title
          if (activeProviders.value.includes('youtube')) {
            versions.value.youtube.title = title
          }
        }

        aiDialog.value = false
        aiLoading.value = false
        showMessage('Content generated by AI!')
      } else if (res.data.status === 'failed') {
        clearInterval(poll)
        aiLoading.value = false
        showMessage(res.data.error || 'AI generation failed.', 'error')
      }
    } catch (e) {
      // Keep polling on persistent network error? Maybe count retries.
      // For now, if 404/500, we might want to stop or retry.
      // We'll let it retry a few times intrinsically by not clearing interval, 
      // but for safety let's stop on severe errors.
      if (e.response && e.response.status >= 400 && e.response.status !== 404) {
        clearInterval(poll)
        aiLoading.value = false
        showMessage('Lost connection to AI service.', 'error')
      }
    }
  }, 2000)
}

const isDrafting = ref(false)

const saveDraft = async () => {
  // Draft only requires EITHER content OR media OR title to be considered "something" to save
  if (!form.value.content && selectedMedia.value.length === 0 && !form.value.title) {
    showMessage('Nothing to save as draft.', 'warning')
    return
  }

  isDrafting.value = true
  try {
    const payload = {
      platform_accounts: selectedAccounts.value,
      title: form.value.title,
      content: form.value.content,
      hashtags: form.value.hashtags,
      scheduled_at: isScheduled.value ? scheduledAt.value : null,
      media: selectedMedia.value.map(m => m.id),
      versions: versions.value,
      status: 'draft'
    }

    if (route.params.id) {
      await apiClient.put(`/posts/${route.params.id}`, payload)
    } else {
      await apiClient.post('/posts', payload)
    }

    showMessage('Draft saved!', 'success')
    setTimeout(() => {
      router.push('/posts')
    }, 1000)
  } catch (err) {
    console.error('Draft save failed', err)
    showMessage(err.response?.data?.message || 'Failed to save draft', 'error')
  } finally {
    isDrafting.value = false
  }
}

const submitPost = async () => {
  if (!isValid.value) {
    if (selectedAccounts.value.length === 0) {
      showMessage('Please select at least one account to publish to.', 'warning')
    } else if (!form.value.content && selectedMedia.value.length === 0) {
      showMessage('Please add some content or media to your post.', 'warning')
    } else if (activeProviders.value.includes('instagram') && selectedMedia.value.length === 0) {
      showMessage('Instagram posts require at least one image or video.', 'warning')
    } else if (activeProviders.value.includes('tiktok') && selectedMedia.value.length === 0) {
      showMessage('TikTok posts require a video.', 'warning')
    } else if (activeProviders.value.includes('youtube') && selectedMedia.value.length === 0) {
      showMessage('YouTube requires a video.', 'warning')
    } else if (activeProviders.value.includes('tiktok')) {
      if (!tiktokConsent.value) {
        showMessage('Please confirm compliance with TikTok guidelines.', 'warning')
      } else if (versions.value.tiktok.disclose_video_content && !versions.value.tiktok.brand_organic_toggle && !versions.value.tiktok.branded_content_toggle) {
        showMessage('Please select "Your brand" or "Branded content" for disclosure.', 'warning')
      }
    } else if (activeProviders.value.includes('youtube') && !versions.value.youtube.title && !form.value.title) {
      showMessage('YouTube requires a video title.', 'warning')
    }
    return
  }

  submitting.value = true
  try {
    const payload = {
      platform_accounts: selectedAccounts.value,
      title: form.value.title || form.value.content.substring(0, 50),
      content: form.value.content,
      hashtags: form.value.hashtags,
      scheduled_at: isScheduled.value ? scheduledAt.value : null,
      media: selectedMedia.value.map(m => m.id),
      versions: versions.value
    }

    let response;
    if (route.params.id) {
      response = await apiClient.put(`/posts/${route.params.id}`, payload)
      showMessage('Post Updated!', 'success')
    } else {
      response = await apiClient.post('/posts', payload)
      showMessage(scheduledAt.value ? 'Post Scheduled!' : 'Post Published!', 'success')
    }

    setTimeout(() => {
      router.push('/posts')
    }, 1000)

  } catch (err) {
    const msg = err.response?.data?.message || 'Publishing failed'
    if (err.response?.status === 422) {
      console.error('Validation errors:', err.response.data.errors)
      showMessage('Please check your input: ' + msg, 'error')
    } else {
      showMessage(msg, 'error')
    }
  } finally {
    submitting.value = false
  }
}

// Media Customization Methods
const openThumbnailStudio = async (media) => {
  currentEditingMedia.value = media
  thumbnailDialog.value = true
  framesLoading.value = true
  extractedFrames.value = []
  selectedFrameIndex.value = null
  customThumbnail.value = null

  try {
    const res = await apiClient.get(`/media/${media.id}/frames?count=5`)
    if (res.data.success) {
      extractedFrames.value = res.data.frames
    }
  } catch (err) {
    console.error('Failed to extract frames', err)
    showMessage('Failed to extract video frames', 'error')
  } finally {
    framesLoading.value = false
  }
}

const onCustomThumbnailUpload = (e) => {
  const file = e.target.files[0]
  if (!file) return
  customThumbnail.value = file
}

const saveSelectedThumbnail = async () => {
  if (selectedFrameIndex.value === null && !customThumbnail.value) return

  const selectedFrame = extractedFrames.value[selectedFrameIndex.value]

  const mediaIndex = selectedMedia.value.findIndex(m => m.id === currentEditingMedia.value.id)
  if (mediaIndex !== -1) {
    selectedMedia.value[mediaIndex].thumbnail_url = selectedFrame.url
    try {
      await apiClient.put(`/media/${currentEditingMedia.value.id}`, {
        thumbnail_url: selectedFrame.url
      })
      showMessage('Thumbnail updated successfully')
    } catch (err) {
      console.error('Failed to update thumbnail on server', err)
    }
  }

  thumbnailDialog.value = false
}

const openReformatDialog = (media) => {
  currentEditingMedia.value = media
  reformatDialog.value = true
}

const applyReformat = async () => {
  reformatting.value = true
  try {
    const res = await apiClient.post(`/media/${currentEditingMedia.value.id}/reformat`, {
      target_ratio: targetRatio.value,
      method: reformatMethod.value
    })

    if (res.data.success) {
      const index = selectedMedia.value.findIndex(m => m.id === currentEditingMedia.value.id)
      if (index !== -1) {
        selectedMedia.value[index].url = res.data.url
        selectedMedia.value[index].path = res.data.path
        showMessage('Video reformatted successfully')
      }
    }
  } catch (err) {
    console.error('Reformat failed', err)
    showMessage('Video reformatting failed', 'error')
  } finally {
    reformatting.value = false
    reformatDialog.value = false
  }
}

const applyWatermark = async (media) => {
  showMessage('Applying watermark...', 'info')
  try {
    const res = await apiClient.post(`/media/${media.id}/watermark`)
    if (res.data.success) {
      const index = selectedMedia.value.findIndex(m => m.id === media.id)
      if (index !== -1) {
        selectedMedia.value[index].url = res.data.url
        selectedMedia.value[index].path = res.data.path
        showMessage('Watermark applied successfully')
      }
    }
  } catch (err) {
    console.error('Watermark failed', err)
    showMessage('Failed to apply watermark', 'error')
  }
}

watch(() => form.value.content, (val) => {
  // Sync to all simple content fields
  ['facebook', 'instagram', 'linkedin', 'twitter', 'google'].forEach(p => {
    versions.value[p].content = val;
  });
  if (!versions.value.youtube.description) versions.value.youtube.description = val
  if (!versions.value.tiktok.content) versions.value.tiktok.content = val
})

// Reset disclosure options when main toggle is disabled
watch(() => versions.value.tiktok.disclose_video_content, (val) => {
  if (!val) {
    versions.value.tiktok.brand_organic_toggle = false;
    versions.value.tiktok.branded_content_toggle = false;
  }
})
</script>

<style scoped>
/* Glassmorphism & Gradient Effects */
.glass-card {
  background: rgba(30, 30, 30, 0.6) !important;
  backdrop-filter: blur(20px);
  -webkit-backdrop-filter: blur(20px);
  border: 1px solid rgba(255, 255, 255, 0.08);
}

.gradient-text {
  background: linear-gradient(135deg, #ffffff 0%, #a5b4fc 100%);
  -webkit-background-clip: text;
  background-clip: text;
  -webkit-text-fill-color: transparent;
}

.shadow-text {
  text-shadow: 0 1px 3px rgba(0, 0, 0, 0.8);
}

.gradient-overlay-bottom {
  background: linear-gradient(to top, rgba(0, 0, 0, 0.8) 0%, rgba(0, 0, 0, 0.4) 50%, transparent 100%);
}

.ai-gradient-btn {
  background: linear-gradient(135deg, #6366f1 0%, #ec4899 100%);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.ai-gradient-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 15px rgba(236, 72, 153, 0.4);
}

.box-shadow-glow {
  box-shadow: 0 0 15px rgba(var(--v-theme-primary), 0.3);
}

/* Custom Scrollbar */
.custom-scrollbar::-webkit-scrollbar {
  width: 6px;
}

.custom-scrollbar::-webkit-scrollbar-track {
  background: transparent;
}

.custom-scrollbar::-webkit-scrollbar-thumb {
  background: rgba(255, 255, 255, 0.1);
  border-radius: 3px;
}

.custom-scrollbar::-webkit-scrollbar-thumb:hover {
  background: rgba(255, 255, 255, 0.2);
}

/* Account Selection */
.account-item {
  background: rgba(255, 255, 255, 0.03);
  border: 1px solid rgba(255, 255, 255, 0.05);
}

.active-account {
  background: rgba(var(--v-theme-primary), 0.15) !important;
  border-color: rgba(var(--v-theme-primary), 0.5) !important;
}

.active-account .selection-indicator {
  opacity: 1;
  transform: scale(1);
}

.selection-indicator {
  opacity: 0;
  transform: scale(0.5);
  background: rgb(var(--v-theme-primary));
  border-radius: 50%;
  width: 24px;
  height: 24px;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: all 0.2s ease;
}

/* Phone Preview Mockup */
.phone-mockup {
  width: 300px;
  height: 600px;
  background: #fff;
  border-radius: 36px;
  border: 8px solid #121212;
  position: relative;
  overflow: hidden;
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
}

.phone-notch {
  position: absolute;
  top: 0;
  left: 50%;
  transform: translateX(-50%);
  width: 120px;
  height: 24px;
  background: #121212;
  border-bottom-left-radius: 12px;
  border-bottom-right-radius: 12px;
  z-index: 10;
}

.phone-screen {
  width: 100%;
  height: 100%;
  background: #fff;
  overflow-y: auto;
  padding-top: 24px;
  /* Space for notch */
}

/* Utilities */
.transition-fast {
  transition: all 0.2s ease;
}

.card-hover-scale:hover {
  transform: scale(1.02);
}

.border-dashed {
  border-style: dashed !important;
}

.selection-overlay {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: rgba(0, 0, 0, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
}

.delete-btn {
  opacity: 0;
  transition: opacity 0.2s;
}

.group-hover:hover .delete-btn {
  opacity: 1;
}

.custom-date-input {
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 8px;
  padding: 8px;
  color: white;
  font-family: inherit;
}

.custom-date-input::-webkit-calendar-picker-indicator {
  filter: invert(1);
  cursor: pointer;
}
</style>
