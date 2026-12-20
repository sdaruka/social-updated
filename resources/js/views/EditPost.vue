<template>
  <v-container fluid class="pa-0">
    <v-row v-if="loading" class="fill-height align-center justify-center py-12">
      <v-progress-circular indeterminate color="primary" size="64"></v-progress-circular>
    </v-row>
    <v-row v-else>
      <v-col cols="12" lg="8">
        <!-- Main Post Form -->
        <v-card class="rounded-xl pa-6 mb-6" elevation="0" border="white opacity-10">
          <div class="d-flex align-center justify-space-between mb-6">
            <h1 class="text-h4 font-weight-black text-white">Edit Post</h1>
            <div class="d-flex gap-2">
              <v-btn
                variant="outlined"
                color="white opacity-20"
                rounded="pill"
                class="text-white"
                prepend-icon="mdi-arrow-left"
                to="/posts"
              >
                Back
              </v-btn>
              <v-btn
                color="primary"
                rounded="pill"
                class="px-6 font-weight-bold"
                :loading="submitting"
                :disabled="!isValid"
                @click="submitPost"
              >
                Update Post
              </v-btn>
            </div>
          </div>

          <v-tabs v-model="activeTab" color="primary" class="mb-6">
            <v-tab value="general" prepend-icon="mdi-pencil-outline">General</v-tab>
            <v-tab v-for="p in activeProviders" :key="p" :value="p" class="text-capitalize">
              <v-icon start size="20" :color="providerColors[p]">{{ providerIcons[p] }}</v-icon>
              {{ p }}
            </v-tab>
          </v-tabs>

          <v-window v-model="activeTab">
            <!-- General Tab -->
            <v-window-item value="general">
              <v-textarea
                v-model="form.content"
                label="What's on your mind?"
                variant="outlined"
                rows="5"
                color="primary"
                class="mb-4"
                placeholder="Write your post content here..."
                hide-details
              ></v-textarea>
              
              <v-text-field
                v-model="form.hashtags"
                label="Hashtags"
                variant="outlined"
                color="primary"
                placeholder="#marketing #socialmedia"
                prepend-inner-icon="mdi-pound"
                class="mt-4"
              ></v-text-field>

              <!-- Media Selection -->
              <div class="mt-6">
                <div class="d-flex align-center justify-space-between mb-3">
                  <span class="text-subtitle-2 font-weight-bold text-white opacity-60">Media Assets</span>
                  <v-btn
                    variant="tonal"
                    color="primary"
                    size="small"
                    rounded="pill"
                    prepend-icon="mdi-plus"
                    @click="mediaDialog = true"
                  >
                    Add Media
                  </v-btn>
                </div>

                <v-row dense>
                  <v-col v-for="media in selectedMedia" :key="media.id" cols="4" sm="3" md="2">
                    <v-card class="rounded-lg overflow-hidden position-relative group-hover" border="white opacity-10">
                      <v-img :src="media.type === 'video' ? (media.thumbnail_url || '/images/video-placeholder.jpg') : media.url" aspect-ratio="1" cover></v-img>
                      <div class="position-absolute top-0 right-0 ma-1">
                        <v-btn icon="mdi-close" size="x-small" color="black opacity-60" class="backdrop-blur" @click="removeMedia(media.id)"></v-btn>
                      </div>
                    </v-card>
                  </v-col>
                </v-row>
              </div>

              <!-- Scheduling -->
              <div class="mt-8 pt-6 border-top border-white opacity-10">
                <div class="d-flex align-center justify-space-between mb-4">
                  <div class="d-flex align-center gap-2">
                    <v-icon color="primary">mdi-calendar-clock</v-icon>
                    <span class="text-subtitle-1 font-weight-bold text-white">Scheduling</span>
                  </div>
                  <v-chip v-if="postStatus === 'published'" color="success" size="small" variant="flat">Published</v-chip>
                  <v-switch v-else v-model="isScheduled" color="primary" hide-details inset density="compact"></v-switch>
                </div>

                <v-expand-transition>
                  <div v-if="isScheduled && postStatus !== 'published'">
                    <v-row>
                      <v-col cols="12" md="7">
                        <v-text-field
                          v-model="scheduledAt"
                          type="datetime-local"
                          label="Publish Date & Time"
                          variant="outlined"
                          color="primary"
                        ></v-text-field>
                      </v-col>
                    </v-row>
                  </div>
                </v-expand-transition>
              </div>
            </v-window-item>

            <!-- YouTube Tab -->
            <v-window-item value="youtube">
              <v-text-field
                v-model="versions.youtube.title"
                label="Video Title"
                variant="outlined"
                color="primary"
                class="mb-4"
              ></v-text-field>
              <v-textarea
                v-model="versions.youtube.description"
                label="Video Description"
                variant="outlined"
                rows="4"
                color="primary"
              ></v-textarea>
            </v-window-item>

            <!-- TikTok Tab -->
            <v-window-item value="tiktok">
              <v-textarea
                v-model="versions.tiktok.content"
                label="TikTok Caption"
                variant="outlined"
                rows="4"
                color="primary"
                counter="2200"
              ></v-textarea>
            </v-window-item>
          </v-window>
        </v-card>
      </v-col>

      <!-- Preview & Account Selection Column -->
      <v-col cols="12" lg="4">
        <v-card class="rounded-xl pa-6 mb-6" elevation="0" border="white opacity-10">
          <span class="text-subtitle-2 font-weight-bold text-white opacity-40 text-uppercase letter-spacing-1 mb-4 d-block">
            Publish To
          </span>
          <v-list class="bg-transparent pa-0">
            <v-list-item
              v-for="account in accounts"
              :key="account.id"
              class="rounded-xl mb-2 hover-card"
              :active="selectedAccounts.includes(account.id)"
              @click="toggleAccount(account.id)"
            >
              <template v-slot:prepend>
                <v-avatar size="32" class="mr-3">
                  <v-img v-if="account.avatar" :src="'/proxy/attachment?url=' + encodeURIComponent(account.avatar)"></v-img>
                  <v-icon v-else color="white opacity-20">mdi-account</v-icon>
                </v-avatar>
              </template>
              <v-list-item-title class="text-subtitle-2 font-weight-bold text-white">{{ account.name }}</v-list-item-title>
              <v-list-item-subtitle class="text-caption text-white opacity-40">{{ account.provider }}</v-list-item-subtitle>
              <template v-slot:append>
                <v-icon :color="selectedAccounts.includes(account.id) ? 'primary' : 'white opacity-10'">
                  {{ selectedAccounts.includes(account.id) ? 'mdi-check-circle' : 'mdi-circle-outline' }}
                </v-icon>
              </template>
            </v-list-item>
          </v-list>
        </v-card>
      </v-col>
    </v-row>

    <!-- Media Picker Dialog -->
    <v-dialog v-model="mediaDialog" width="1000" scrollable>
      <v-card class="rounded-xl" border="white opacity-10">
        <v-card-title class="pa-6 border-bottom border-white opacity-10 d-flex justify-space-between align-center">
          <span class="text-h6 font-weight-bold text-white">Select Media</span>
          <v-btn icon="mdi-close" variant="text" @click="mediaDialog = false"></v-btn>
        </v-card-title>
        <v-card-text class="pa-6" style="height: 600px">
          <v-row v-if="mediaLoading" class="fill-height align-center justify-center">
            <v-progress-circular indeterminate color="primary"></v-progress-circular>
          </v-row>
          <v-row v-else>
            <v-col v-for="item in mediaItems" :key="item.id" cols="4" sm="3" md="2">
              <v-card
                class="rounded-lg overflow-hidden cursor-pointer h-100"
                :class="{ 'media-selected': selectedMedia.some(m => m.id === item.id) }"
                @click="toggleMediaSelection(item)"
              >
                <v-img :src="item.type === 'video' ? (item.thumbnail_url || '/images/video-placeholder.jpg') : item.url" aspect-ratio="1" cover></v-img>
                <div v-if="selectedMedia.some(m => m.id === item.id)" class="selection-overlay">
                  <v-icon color="white">mdi-check-circle</v-icon>
                </div>
              </v-card>
            </v-col>
          </v-row>
        </v-card-text>
        <v-card-actions class="pa-6 border-top border-white opacity-10">
            <v-spacer></v-spacer>
            <v-btn color="primary" variant="flat" rounded="pill" class="px-6 font-weight-bold" @click="mediaDialog = false">Done</v-btn>
        </v-card-actions>
      </card>
    </v-dialog>
  </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import axios from 'axios'
import dayjs from 'dayjs'

const router = useRouter()
const route = useRoute()
const postId = route.params.id

const loading = ref(true)
const activeTab = ref('general')
const accounts = ref([])
const selectedAccounts = ref([])
const selectedMedia = ref([])
const isScheduled = ref(false)
const scheduledAt = ref('')
const postStatus = ref('')
const submitting = ref(false)

const form = ref({
  content: '',
  hashtags: '',
  title: ''
})

const versions = ref({
  youtube: { title: '', description: '', visibility: 'public' },
  tiktok: { content: '', privacy_level: null },
  facebook: { content: '' },
  instagram: { content: '' },
  linkedin: { content: '' },
})

const providerIcons = {
  facebook: 'mdi-facebook', instagram: 'mdi-instagram', google: 'mdi-google',
  youtube: 'mdi-youtube', linkedin: 'mdi-linkedin', twitter: 'mdi-twitter',
  tiktok: 'mdi-music-note',
}

const providerColors = {
  facebook: '#1877F2', instagram: '#E4405F', google: '#DB4437',
  youtube: '#FF0000', linkedin: '#0A66C2', twitter: '#000000',
  tiktok: '#000000',
}

const activeProviders = computed(() => {
  const providers = new Set()
  selectedAccounts.value.forEach(id => {
    const acc = accounts.value.find(a => a.id === id)
    if (acc) providers.add(acc.provider)
  })
  return Array.from(providers)
})

const isValid = computed(() => {
  if (selectedAccounts.value.length === 0) return false
  if (!form.value.content && selectedMedia.value.length === 0) return false
  return true
})

// Media Dialog Logic
const mediaDialog = ref(false)
const mediaItems = ref([])
const mediaLoading = ref(false)

const fetchData = async () => {
    loading.value = true
    try {
        const [accRes, postRes, mediaRes] = await Promise.all([
            axios.get('/api/v1/social-accounts'),
            axios.get(`/api/v1/posts/${postId}`),
            axios.get('/api/v1/media', { params: { limit: 50 } })
        ])

        accounts.value = accRes.data.accounts
        mediaItems.value = mediaRes.data.data

        const post = postRes.data.post
        form.value.content = post.content
        form.value.title = post.title
        form.value.hashtags = post.hashtags
        selectedAccounts.value = post.platform_accounts || []
        selectedMedia.value = post.media || []
        postStatus.value = post.status
        
        if (post.scheduled_at) {
            isScheduled.value = true
            scheduledAt.value = dayjs(post.scheduled_at).format('YYYY-MM-DDTHH:mm')
        }

        if (post.versions) {
            versions.value = { ...versions.value, ...post.versions }
        }

    } catch (err) {
        console.error('Fetch edit data failed', err)
        alert('Failed to load post data')
        router.push('/posts')
    } finally {
        loading.value = false
    }
}

onMounted(fetchData)

const toggleAccount = (id) => {
  const index = selectedAccounts.value.indexOf(id)
  if (index === -1) selectedAccounts.value.push(id)
  else selectedAccounts.value.splice(index, 1)
}

const toggleMediaSelection = (item) => {
  const index = selectedMedia.value.findIndex(m => m.id === item.id)
  if (index === -1) selectedMedia.value.push(item)
  else selectedMedia.value.splice(index, 1)
}

const removeMedia = (id) => {
  selectedMedia.value = selectedMedia.value.filter(m => m.id !== id)
}

const submitPost = async () => {
  submitting.value = true
  try {
    const payload = {
      platform_accounts: selectedAccounts.value,
      title: form.value.title,
      content: form.value.content,
      hashtags: form.value.hashtags,
      scheduled_at: isScheduled.value ? scheduledAt.value : null,
      media: selectedMedia.value.map(m => m.id),
      versions: versions.value
    }

    await axios.put(`/api/v1/posts/${postId}`, payload)
    router.push('/posts')
  } catch (err) {
    alert(err.response?.data?.message || 'Update failed')
  } finally {
    submitting.value = false
  }
}
</script>

<style scoped>
.hover-card { transition: all 0.2s ease; }
.hover-card:hover { background: rgba(255, 255, 255, 0.05) !important; }
.v-list-item--active {
  background: rgba(var(--v-theme-primary), 0.1) !important;
  border: 1px solid rgba(var(--v-theme-primary), 0.2) !important;
}
.selection-overlay {
  position: absolute; top: 0; left: 0; right: 0; bottom: 0;
  background: rgba(var(--v-theme-primary), 0.4);
  display: flex; align-items: center; justify-content: center;
}
.media-selected { border: 2px solid rgb(var(--v-theme-primary)) !important; }
.backdrop-blur { backdrop-filter: blur(8px); opacity: 0.8; }
</style>
