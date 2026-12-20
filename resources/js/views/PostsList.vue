<template>
  <v-container fluid class="pa-0 pa-sm-4">
    <!-- Header Card -->
    <v-row>
      <v-col cols="12">
        <v-card class="rounded-xl border-subtle glass-card mb-4" elevation="0">
          <v-card-text class="pa-4">
            <div class="d-flex flex-column flex-md-row align-md-center justify-space-between ga-4">
              <div class="d-flex align-center">
                <h1 class="text-h5 font-weight-black text-white mb-0 mr-3">
                  My Posts
                </h1>
                <v-chip size="small" color="primary" variant="flat" class="font-weight-black">{{ stats.total }}</v-chip>
              </div>
              <div class="d-flex ga-2">
                <v-text-field
                  v-model="search"
                  placeholder="Search..."
                  variant="outlined"
                  density="compact"
                  rounded="pill"
                  prepend-inner-icon="mdi-magnify"
                  single-line
                  hide-details
                  class="glass-input"
                  style="max-width: 200px"
                  @keydown.enter="fetchPosts"
                ></v-text-field>
                <v-btn
                  color="white"
                  variant="outlined"
                  icon="mdi-calendar-month"
                  size="small"
                  class="border-subtle"
                  to="/calendar"
                ></v-btn>
                <v-btn
                  color="primary"
                  icon="mdi-plus"
                  size="small"
                  class="shadow-lg"
                  to="/posts/create"
                ></v-btn>
              </div>
            </div>
            
            <!-- Compact Tabs -->
            <div class="mt-3 overflow-auto hide-scrollbar">
               <v-tabs
                  v-model="statusFilter"
                  bg-color="transparent"
                  color="primary"
                  slider-color="primary"
                  height="32"
                  hide-slider
                  density="compact"
                >
                  <v-tab value="all" class="text-caption font-weight-bold rounded-pill border-subtle mr-2 px-3" variant="outlined">ALL</v-tab>
                  <v-tab value="published" class="text-caption font-weight-bold rounded-pill border-subtle mr-2 px-3" variant="outlined">PUBLISHED</v-tab>
                  <v-tab value="scheduled" class="text-caption font-weight-bold rounded-pill border-subtle mr-2 px-3" variant="outlined">SCHEDULED</v-tab>
                  <v-tab value="failed" class="text-caption font-weight-bold rounded-pill border-subtle mr-2 px-3" variant="outlined">FAILED</v-tab>
                  <v-tab value="processing" class="text-caption font-weight-bold rounded-pill border-subtle mr-2 px-3" variant="outlined">PROCESSING</v-tab>
                </v-tabs>
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Posts List View -->
    <v-row dense>
      <v-col v-if="loading && items.length === 0" cols="12" class="text-center py-12">
        <v-progress-circular indeterminate color="primary" size="48" width="4"></v-progress-circular>
      </v-col>

      <v-col v-else-if="items.length === 0" cols="12" class="text-center py-12">
        <div class="glass-card pa-8 rounded-xl border-subtle d-inline-block">
          <v-icon size="48" color="white opacity-10" class="mb-4">mdi-text-box-multiple-outline</v-icon>
          <div class="text-h6 text-white font-weight-bold mb-1">No Posts</div>
          <p class="text-caption text-white opacity-40 mb-4">Create your first post to get started.</p>
          <v-btn color="primary" size="small" variant="flat" rounded="pill" class="px-6 font-weight-bold" to="/posts/create">
            Create Post
          </v-btn>
        </div>
      </v-col>

      <v-col v-for="post in items" :key="post.id" cols="12">
        <v-card class="rounded-lg border-subtle glass-card post-card d-flex flex-column flex-sm-row overflow-hidden" elevation="0" style="min-height: 140px;">
            <!-- Media Area (Left) -->
            <div class="post-media-area position-relative bg-black-subtle cursor-pointer flex-shrink-0 responsive-media-area" @click="previewPost(post)">
              <template v-if="post.media?.length > 0">
                <v-img
                  :src="getMediaThumb(post.media[0])"
                  cover
                  class="fill-height"
                >
                   <div v-if="post.media.length > 1" class="media-count-badge">
                    +{{ post.media.length - 1 }}
                  </div>
                  <div v-if="post.media[0].type === 'video'" class="video-overlay">
                    <v-icon color="white" size="32">mdi-play-circle</v-icon>
                  </div>
                </v-img>
              </template>
              <div v-else class="d-flex align-center justify-center fill-height bg-white-subtle">
                <v-icon color="white opacity-10" size="40">mdi-image-off-outline</v-icon>
              </div>
              
              <!-- Status Chip (Overlay) -->
               <div class="status-overlay">
                  <v-chip
                    :color="statusColors[post.status]"
                    size="x-small"
                    variant="flat"
                    class="font-weight-black text-uppercase px-2"
                    :class="{ 'pulse-border': post.status === 'processing' }"
                    label
                  >
                    {{ post.status }}
                  </v-chip>
               </div>
            </div>

            <!-- Content Area (Right) -->
            <div class="flex-grow-1 pa-4 d-flex flex-column justify-space-between">
               
               <!-- Top Row: Platforms & Date -->
               <div class="d-flex justify-space-between align-start mb-2">
                 <div class="d-flex ga-2 align-center">
                     <!-- Platform Icons Wrapper -->
                     <div class="d-flex ga-3">
                       <template v-for="accId in post.platform_accounts" :key="accId">
                          <v-tooltip v-if="accounts[accId]" location="top" density="compact" max-width="200">
                            <template v-slot:activator="{ props }">
                               <div class="d-flex align-center ga-1">
                                 <!-- Platform Icon (Clickable if linked) -->
                                 <div class="position-relative cursor-pointer" v-bind="props" @click.stop="openPlatformLink(post, accId)">
                                   <v-avatar 
                                      size="24" 
                                      class="border-subtle bg-surface-variant shadow-sm"
                                      :class="{ 'hover-scale': getPlatformUrl(post, accId) }"
                                   >
                                     <v-icon :color="getProviderColor(accounts[accId].provider)" size="14">{{ getProviderIcon(accounts[accId].provider) }}</v-icon>
                                   </v-avatar>
                                   <!-- Status Dot -->
                                   <div class="status-dot-overlay" :class="getAccountStatusColor(post, accId)"></div>
                                 </div>
                                 
                                 <!-- External Link Icon (Tiny) -->
                                 <v-icon 
                                    v-if="getPlatformUrl(post, accId)"
                                    icon="mdi-open-in-new"
                                    size="12"
                                    color="primary"
                                    class="opacity-60 hover-opacity-100 cursor-pointer"
                                    @click.stop="openPlatformLink(post, accId)"
                                 ></v-icon>

                                 <!-- Retry Icon (Tiny) - Shows if Failed -->
                                 <v-icon 
                                    v-else-if="getAccountError(post, accId)"
                                    icon="mdi-refresh"
                                    size="12"
                                    color="error"
                                    class="opacity-80 hover-opacity-100 cursor-pointer"
                                    @click.stop="retryPost(post, accId)"
                                 ></v-icon>
                               </div>
                            </template>
                            <div class="d-flex flex-column">
                              <span class="text-caption font-weight-bold">{{ accounts[accId].name }}</span>
                              <span v-if="getPlatformUrl(post, accId)" class="text-tiny text-primary font-weight-bold mt-1">Click to view post</span>
                              <span v-if="getAccountError(post, accId)" class="text-tiny text-error mt-1 font-weight-bold">{{ getAccountError(post, accId) }}</span>
                            </div>
                          </v-tooltip>
                       </template>
                     </div>
                 </div>
                 
                 <div class="d-flex align-center text-caption text-white opacity-50 font-weight-medium">
                    <v-icon size="14" class="mr-1">mdi-clock-outline</v-icon>
                    {{ dayjs(post.scheduled_at || post.created_at).format('MMM D, h:mm A') }}
                 </div>
               </div>

               <!-- Middle: Title & Content -->
               <div class="mb-3">
                  <div class="d-flex align-center mb-1">
                      <router-link 
                        :to="{ name: 'edit-post', params: { id: post.id } }"
                        class="text-h6 font-weight-bold text-white text-decoration-none hover-underline text-truncate mr-2"
                        style="max-width: 600px; display: block;"
                      >
                        {{ post.title || 'Untitled Post' }}
                      </router-link>
                  </div>
                  
                  <p class="text-body-2 text-white opacity-60 line-clamp-2">{{ post.content || 'No description provided.' }}</p>
               </div>
               
               <!-- Bottom: Metrics & Actions -->
               <div class="d-flex align-center justify-space-between pt-3 border-t-subtle opacity-80">
                   <!-- Metrics -->
                   <div class="d-flex ga-4">
                      <div class="d-flex align-center">
                        <v-icon size="16" color="white opacity-50" class="mr-2">mdi-eye-outline</v-icon>
                        <span class="text-caption font-weight-bold">{{ formatNumber(getMetric(post, 'views')) }}</span>
                        <span class="text-tiny text-white opacity-40 ml-1">Views</span>
                      </div>
                      <div class="d-flex align-center">
                        <v-icon size="16" color="white opacity-50" class="mr-2">mdi-thumb-up-outline</v-icon>
                        <span class="text-caption font-weight-bold">{{ formatNumber(getMetric(post, 'likes')) }}</span>
                         <span class="text-tiny text-white opacity-40 ml-1">Likes</span>
                      </div>
                   </div>
                   
                   <!-- Actions -->
                   <div class="d-flex ga-2">
                       <v-btn 
                          v-if="post.status === 'failed'"
                          prepend-icon="mdi-refresh"
                          variant="tonal" 
                          size="small" 
                          color="error" 
                          class="font-weight-bold"
                          @click.stop="retryPost(post)"
                        >
                          Retry
                        </v-btn>
                   
                      <v-btn icon="mdi-pencil" variant="text" size="small" color="white" class="opacity-50 hover-opacity-100" :to="{ name: 'edit-post', params: { id: post.id } }">
                         <v-tooltip activator="parent" location="top">Edit Post</v-tooltip>
                      </v-btn>
                      <v-btn icon="mdi-delete" variant="text" size="small" color="error" class="opacity-50 hover-opacity-100" @click="promptDelete(post)">
                         <v-tooltip activator="parent" location="top">Delete</v-tooltip>
                      </v-btn>
                   </div>
               </div>
            </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Pagination -->
    <v-row v-if="meta.last_page > 1" class="mt-8 mb-12">
      <v-col cols="12" class="d-flex justify-center">
        <v-pagination
          v-model="page"
          :length="meta.last_page"
          rounded="pill"
          color="primary"
          active-color="primary"
          density="comfortable"
          @update:model-value="fetchPosts"
        ></v-pagination>
      </v-col>
    </v-row>

    <!-- Delete Confirmation -->
    <v-dialog v-model="deleteDialog" max-width="400">
      <v-card class="rounded-xl border-subtle glass-card pa-4">
        <div class="text-center mb-4 text-h5 font-weight-black text-white">Permanently Delete?</div>
        <div class="text-center text-body-2 text-white opacity-70 mb-8 px-4">
          This post and all its linked publishing logs will be removed. 
          <div class="mt-2 text-error font-weight-bold">Warning: Content cannot be recovered.</div>
        </div>
        <div class="d-flex ga-3 px-4 pb-2">
          <v-btn block variant="tonal" class="rounded-lg" @click="deleteDialog = false">Keep</v-btn>
          <v-btn block color="error" variant="flat" class="rounded-lg font-weight-black shadow-lg" @click="confirmDelete">Delete</v-btn>
        </div>
      </v-card>
    </v-dialog>
  </v-container>
</template>

<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import apiClient from '@/api'
import dayjs from 'dayjs'
import relativeTime from 'dayjs/plugin/relativeTime'

dayjs.extend(relativeTime)

const route = useRoute()

const items = ref([])
const accounts = ref({})
const stats = ref({ total: 0 })
const loading = ref(true)
const page = ref(1)
const meta = ref({ last_page: 1 })
const statusFilter = ref('all')
const search = ref('')

const deleteDialog = ref(false)
const postToDelete = ref(null)

const statusColors = {
  published: 'success',
  scheduled: 'primary',
  failed: 'error',
  processing: 'warning',
}

onMounted(() => {
  if (route.query.status) {
    statusFilter.value = route.query.status
  }
  fetchPosts()
})

watch(statusFilter, () => {
  page.value = 1
  fetchPosts()
})

const fetchPosts = async () => {
  loading.value = true
  try {
    const response = await apiClient.get('/posts', {
      params: {
        page: page.value,
        status: statusFilter.value === 'all' ? null : statusFilter.value,
        search: search.value || null,
        limit: 12
      }
    })
    items.value = response.data.data
    accounts.value = response.data.accounts
    meta.value = response.data.meta
    stats.value.total = response.data.meta.total
  } catch (err) {
    console.error('Fetch posts failed', err)
  } finally {
    loading.value = false
  }
}

const getMediaThumb = (m) => {
  if (!m) return ''
  if (m.type === 'video') return m.thumbnail_url || '/images/video-placeholder.jpg'
  return m.url
}

const getStatusTime = (post) => {
  if (post.status === 'scheduled') return 'Due ' + dayjs(post.scheduled_at).fromNow()
  return 'Created ' + dayjs(post.created_at).fromNow()
}

const getAccountStatusColor = (post, accId) => {
  if (!post.results) return 'white opacity-20'
  
  // Flatten results to check for this account
  let found = false
  
  Object.keys(post.results).forEach(provider => {
    if (provider === 'errors') return
    const accResults = post.results[provider]
    if (accResults && accResults[accId]) {
      found = true
    }
  })

  if (found) return 'success'
  
  // Check for specific errors for this account
  if (post.results.errors) {
     const accName = accounts.value[accId]?.name
     if (accName && post.results.errors.some(e => e.includes(`(${accName})`))) return 'error'
  }

  return 'white opacity-20'
}

const getAccountError = (post, accId) => {
   if (!post.results || !post.results.errors) return null
   const accName = accounts.value[accId]?.name
   if (!accName) return null
   
   const error = post.results.errors.find(e => e.includes(`(${accName})`))
   return error ? error : null
}

const getPlatformUrl = (post, accId) => {
   if (!post.results) return null
   
   // Check across all providers for this account ID
   for (const provider of Object.keys(post.results)) {
      if (provider === 'errors') continue
      const accResults = post.results[provider]
      if (accResults && accResults[accId]) {
         const res = accResults[accId]
         // Check common URL fields
         if (res.share_url) return res.share_url // TikTok/YouTube
         if (res.url) return res.url
         if (res.post_url) return res.post_url
         if (res.permalink) return res.permalink
         if (res.link) return res.link
         
         if (res.id) {
            // Fallback: Construct URL if we only have ID (for known providers)
            if (provider === 'facebook') return `https://facebook.com/${res.id}`
            if (provider === 'instagram') return `https://instagram.com/p/${res.id}`
            if (provider === 'twitter') return `https://twitter.com/user/status/${res.id}`
            if (provider === 'youtube') return `https://youtube.com/watch?v=${res.id}`
            if (provider === 'tiktok') return `https://www.tiktok.com/@user/video/${res.id}`
         }
      }
   }
   return null
}

const openPlatformLink = (post, accId) => {
   const url = getPlatformUrl(post, accId)
   if (url) {
      window.open(url, '_blank')
   }
}

const getAccountStatusIcon = (post, accId) => {
  const color = getAccountStatusColor(post, accId)
  if (color === 'success') return 'mdi-check'
  if (color === 'error') return 'mdi-close'
  return 'mdi-clock-outline'
}

const getProviderIcon = (provider) => {
  switch(provider) {
    case 'facebook': return 'mdi-facebook'
    case 'instagram': return 'mdi-instagram'
    case 'twitter': return 'mdi-twitter'
    case 'linkedin': return 'mdi-linkedin'
    case 'youtube': return 'mdi-youtube'
    case 'tiktok': return 'mdi-music-note'
    default: return 'mdi-share-variant'
  }
}

const getProviderColor = (provider) => {
  switch(provider) {
    case 'facebook': return '#1877F2'
    case 'instagram': return '#E4405F'
    case 'twitter': return '#ffffff'
    case 'youtube': return '#FF0000'
    case 'linkedin': return '#0A66C2'
    case 'tiktok': return '#ffffff'
    default: return 'primary'
  }
}

const getMetric = (post, type) => {
  if (!post.results) return 0
  let total = 0
  Object.values(post.results).forEach(v => {
    if (typeof v !== 'object' || v === null) return
    Object.values(v).forEach(acc => {
      if (acc && acc.stats) total += (acc.stats[type] || 0)
    })
  })
  return total
}

const formatNumber = (num) => {
  if (num >= 1000000) return (num / 1000000).toFixed(1) + 'M'
  if (num >= 1000) return (num / 1000).toFixed(1) + 'K'
  return num
}

const promptDelete = (post) => {
  postToDelete.value = post
  deleteDialog.value = true
}

const confirmDelete = async () => {
  if (!postToDelete.value) return
  try {
    await apiClient.delete(`/posts/${postToDelete.value.id}`)
    items.value = items.value.filter(p => p.id !== postToDelete.value.id)
    deleteDialog.value = false
    postToDelete.value = null
    stats.value.total--
  } catch (err) {
    console.error('Delete failed', err)
  }
}

const retryPost = async (post, accId = null) => {
  try {
    const payload = accId ? { account_id: accId } : {}
    await apiClient.post(`/posts/${post.id}/retry`, payload)
    
    // Optimistic UI Update
    if (!accId) {
       post.status = 'processing'
    } else {
       // Using the filtered behavior from the backend, we can assume the specific error will be cleared
       // We might want to trigger a refresh or show a toast
    }
  } catch (err) {
    console.error('Retry failed', err)
  }
}

const previewPost = (post) => {
  // Logic to open a more detailed preview modal
}
</script>

<style scoped>
.responsive-media-area {
  width: 100%;
  min-height: 160px;
}

@media (min-width: 600px) {
  .responsive-media-area {
    max-width: 240px;
    min-height: 100%;
  }
}

.hover-scale {
  transition: transform 0.2s;
}
.hover-scale:hover {
  transform: scale(1.1);
}

.glass-card {
  background: rgba(255, 255, 255, 0.03) !important;
  backdrop-filter: blur(10px);
}
.glass-input :deep(.v-field__outline) {
  --v-field-border-opacity: 0.1;
}

.post-card {
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  overflow: hidden;
}

.post-card:hover {
  transform: translateY(-2px);
  background: rgba(255, 255, 255, 0.06) !important;
}

.post-media-area {
  overflow: hidden;
  position: relative;
}

.video-overlay {
  position: absolute;
  top: 0; left: 0; right: 0; bottom: 0;
  background: rgba(0,0,0,0.3);
  display: flex;
  align-items: center; justify-content: center;
}

.media-count-badge {
  position: absolute;
  top: 8px; right: 8px;
  background: rgba(0,0,0,0.6);
  color: white;
  padding: 2px 6px;
  border-radius: 8px;
  font-size: 10px;
  font-weight: 900;
  backdrop-filter: blur(4px);
  border: 1px solid rgba(255,255,255,0.1);
}

.status-overlay {
  position: absolute;
  top: 8px; left: 8px;
  z-index: 5;
}

.platforms-overlay {
  position: absolute;
  bottom: 0;
  left: 0;
  width: 100%;
  background: linear-gradient(to top, rgba(0,0,0,0.8), transparent);
  z-index: 5;
}

.status-dot-overlay {
  width: 6px; height: 6px;
  border-radius: 50%;
  background-color: rgba(255,255,255,0.2);
  position: absolute;
  bottom: 0; right: 0;
  border: 1px solid black;
  z-index: 6;
}

.status-dot-overlay.success { background-color: #4CAF50; }
.status-dot-overlay.error { background-color: #FF5252; }

.hover-opacity-100:hover { opacity: 1 !important; }

.line-clamp-1 {
  display: -webkit-box;
  -webkit-line-clamp: 1;
  -webkit-box-orient: vertical;
  line-clamp: 1;
  overflow: hidden;
}
.line-clamp-2 {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  line-clamp: 2;
  overflow: hidden;
}

.text-tiny {
  font-size: 0.65rem;
}

.pulse-border {
  animation: pulse-border 2s infinite;
}

@keyframes pulse-border {
  0% { box-shadow: 0 0 0 0px rgba(217, 70, 239, 0.4); }
  70% { box-shadow: 0 0 0 4px rgba(217, 70, 239, 0); }
  100% { box-shadow: 0 0 0 0px rgba(217, 70, 239, 0); }
}

.hide-scrollbar::-webkit-scrollbar { display: none; }
.hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
</style>
