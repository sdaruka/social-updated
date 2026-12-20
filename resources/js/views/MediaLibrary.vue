<template>
  <v-container fluid class="pa-0">
    <v-row>
      <v-col cols="12">
        <v-card class="rounded-xl pa-6 mb-6" elevation="0" border="white opacity-10">
          <div class="d-flex align-center justify-space-between">
            <div>
              <h1 class="text-h4 font-weight-black text-white mb-1">Media Library</h1>
              <p class="text-subtitle-2 text-white opacity-40">Manage your assets and import media from social platforms.</p>
            </div>
            <div class="d-flex gap-2">
              <v-btn
                variant="outlined"
                color="white opacity-20"
                class="rounded-pill text-white font-weight-bold"
                prepend-icon="mdi-cloud-download-outline"
                @click="importDialog = true"
              >
                Internal Import
              </v-btn>
              <v-btn
                color="primary"
                rounded="pill"
                class="px-6 font-weight-bold"
                prepend-icon="mdi-upload"
                @click="$refs.fileInput.click()"
              >
                Upload New
              </v-btn>
              <input
                type="file"
                ref="fileInput"
                class="d-none"
                multiple
                accept="image/*,video/*"
                @change="handleFileUpload"
              />
            </div>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Upload Progress -->
    <v-expand-transition>
      <v-card v-if="uploadingFiles.length > 0" class="rounded-xl pa-4 mb-6" border="primary opacity-20">
        <div class="text-subtitle-2 font-weight-bold text-white mb-3">Uploading Assets...</div>
        <v-row dense>
          <v-col v-for="file in uploadingFiles" :key="file.name" cols="12" sm="6">
            <div class="d-flex align-center gap-3">
              <v-icon size="20" color="primary">mdi-file-upload-outline</v-icon>
              <div class="flex-grow-1">
                <div class="d-flex justify-space-between text-caption text-white mb-1">
                  <span class="text-truncate" style="max-width: 200px">{{ file.name }}</span>
                  <span>{{ file.progress }}%</span>
                </div>
                <v-progress-linear :model-value="file.progress" color="primary" rounded height="4"></v-progress-linear>
              </div>
            </div>
          </v-col>
        </v-row>
      </v-card>
    </v-expand-transition>

    <!-- Filters & Search -->
    <v-row class="mb-6">
      <v-col cols="12" md="4">
        <v-text-field
          v-model="search"
          placeholder="Search media..."
          variant="outlined"
          density="comfortable"
          rounded="pill"
          prepend-inner-icon="mdi-magnify"
          color="primary"
          hide-details
        ></v-text-field>
      </v-col>
      <v-col cols="12" md="8" class="d-flex justify-md-end gap-2">
        <v-btn-toggle
          v-model="filterType"
          mandatory
          rounded="pill"
          color="primary"
          variant="outlined"
          class="bg-white-subtle"
        >
          <v-btn value="all" class="px-6">All</v-btn>
          <v-btn value="image" class="px-6">Images</v-btn>
          <v-btn value="video" class="px-6">Videos</v-btn>
        </v-btn-toggle>
      </v-col>
    </v-row>

    <!-- Media Grid -->
    <v-row>
      <v-col v-if="loading && items.length === 0" cols="12" class="text-center py-12">
        <v-progress-circular indeterminate color="primary" size="64"></v-progress-circular>
      </v-col>

      <v-col v-else-if="items.length === 0" cols="12" class="text-center py-12">
        <v-icon size="80" color="white opacity-10" class="mb-4">mdi-image-multiple-outline</v-icon>
        <div class="text-h6 text-white opacity-40">Your library is empty.</div>
        <v-btn color="primary" variant="text" class="mt-2 font-weight-bold" @click="$refs.fileInput.click()">
          Upload your first asset
        </v-btn>
      </v-col>

      <v-col
        v-for="item in items"
        :key="item.id"
        cols="12"
        sm="6"
        md="4"
        lg="3"
        xl="2"
      >
        <v-card class="rounded-xl overflow-hidden hover-card h-100" border="white opacity-10">
          <v-img
            :src="item.type === 'video' ? (item.thumbnail_url || '/images/video-placeholder.jpg') : item.url"
            height="180"
            cover
            class="bg-white-subtle cursor-pointer"
            @click="openPreview(item)"
          >
            <template v-slot:placeholder>
              <div class="d-flex align-center justify-center fill-height">
                <v-progress-circular indeterminate color="white opacity-10"></v-progress-circular>
              </div>
            </template>
            <div class="card-overlay pa-2 d-flex flex-column justify-space-between h-100">
              <div class="d-flex justify-end" @click.stop>
                <v-menu offset-y>
                  <template v-slot:activator="{ props }">
                    <v-btn
                      icon="mdi-dots-vertical"
                      variant="flat"
                      color="black opacity-50"
                      size="x-small"
                      v-bind="props"
                      class="backdrop-blur"
                    ></v-btn>
                  </template>
                  <v-list density="comfortable" width="160">
                    <v-list-item title="Preview" prepend-icon="mdi-eye-outline" @click="openPreview(item)"></v-list-item>
                    <v-list-item title="Rename" prepend-icon="mdi-pencil-outline" @click="openRename(item)"></v-list-item>
                    <v-divider class="my-1"></v-divider>
                    <v-list-item title="Delete" prepend-icon="mdi-trash-can-outline" color="error" @click="deleteMedia(item)"></v-list-item>
                  </v-list>
                </v-menu>
              </div>
              <div class="d-flex align-center gap-2">
                <v-chip
                  size="x-small"
                  :color="item.type === 'video' ? 'primary' : 'success'"
                  variant="flat"
                  class="font-weight-bold px-2"
                >
                  {{ item.type?.toUpperCase() || 'IMAGE' }}
                </v-chip>
                <v-chip v-if="!item.is_processed" size="x-small" color="warning" variant="flat" class="font-weight-bold">
                  PROCESSING
                </v-chip>
              </div>
            </div>
          </v-img>
          <v-card-text class="pa-3">
            <div class="text-caption font-weight-bold text-white text-truncate mb-1">{{ item.filename }}</div>
            <div class="d-flex justify-space-between text-caption text-white opacity-40">
              <span>{{ formatSize(item.size) }}</span>
              <span>{{ formatDate(item.created_at) }}</span>
            </div>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Rename Dialog -->
    <v-dialog v-model="renameDialog.show" max-width="400">
      <v-card class="rounded-xl glass-card border-subtle">
        <v-card-title class="pa-4 text-h6 font-weight-bold text-white">
          Rename Asset
        </v-card-title>
        <v-card-text class="pa-4 pt-0">
          <v-text-field
            v-model="renameDialog.filename"
            label="Filename"
            variant="outlined"
            hide-details
            autofocus
          ></v-text-field>
        </v-card-text>
        <v-card-actions class="pa-4">
           <v-spacer></v-spacer>
           <v-btn variant="text" color="white" @click="renameDialog.show = false">Cancel</v-btn>
           <v-btn color="primary" variant="flat" rounded="pill" class="px-6" :loading="renameDialog.loading" @click="confirmRename">Save</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <MediaPreviewModal 
      v-model="previewDialog.show" 
      :media="previewDialog.item" 
    />

    <SocialMediaImportModal
      v-model="importDialog"
      @imported="handleImported"
    />

  </v-container>
</template>

<script setup>
import { ref, watch, onMounted } from 'vue'
import apiClient from '@/api'
import dayjs from 'dayjs'
import MediaPreviewModal from '@/components/MediaPreviewModal.vue'
import SocialMediaImportModal from '@/components/SocialMediaImportModal.vue'

const items = ref([])
const loading = ref(true)
const page = ref(1)
const totalPages = ref(1)
const filterType = ref('all')
const search = ref('')
const uploadingFiles = ref([])

const previewDialog = ref({ show: false, item: null })
const importDialog = ref(false)
const renameDialog = ref({ show: false, item: null, filename: '', loading: false })

const fetchMedia = async () => {
  loading.value = true
  try {
    const response = await apiClient.get('/media', {
      params: {
        page: page.value,
        type: filterType.value === 'all' ? null : filterType.value,
        limit: 18,
        search: search.value
      }
    })
    items.value = response.data.data
    totalPages.value = response.data.meta.last_page
    
    pollStatusIfNeeded()
  } catch (err) {
    console.error('Failed to fetch media', err)
  } finally {
    loading.value = false
  }
}

const pollStatusIfNeeded = () => {
  const unprocessedIds = items.value.filter(i => !i.is_processed).map(i => i.id)
  if (unprocessedIds.length > 0) {
    setTimeout(async () => {
      try {
        const response = await apiClient.post('/media/status', { ids: unprocessedIds })
        Object.keys(response.data).forEach(id => {
          const item = items.value.find(i => i.id == id)
          if (item) {
            Object.assign(item, response.data[id])
          }
        })
        pollStatusIfNeeded() 
      } catch (err) {
        console.error('Status poll failed', err)
      }
    }, 5000)
  }
}

onMounted(fetchMedia)

watch([filterType, search], () => {
  page.value = 1
  fetchMedia()
})

const handleFileUpload = async (event) => {
  const files = Array.from(event.target.files)
  if (files.length === 0) return

  // Create upload items with unique IDs
  const newUploads = files.map(file => ({
    id: Date.now() + Math.random(),
    name: file.name,
    progress: 0,
    file: file
  }))

  uploadingFiles.value.push(...newUploads)

  // Process all uploads in parallel
  await Promise.all(newUploads.map(async (uploadItem) => {
    const formData = new FormData()
    formData.append('file', uploadItem.file)

    try {
      const response = await apiClient.post('/media/upload', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
        onUploadProgress: (progressEvent) => {
          if (progressEvent.total) {
             uploadItem.progress = Math.round((progressEvent.loaded * 100) / progressEvent.total)
          }
        }
      })
      items.value.unshift(response.data.data)
      pollStatusIfNeeded()
    } catch (err) {
      console.error('Upload failed for ' + uploadItem.name, err)
    } finally {
      // Remove by ID to avoid reference issues
      uploadingFiles.value = uploadingFiles.value.filter(f => f.id !== uploadItem.id)
    }
  }))
  
  // Reset input
  event.target.value = ''
}

const openPreview = (item) => {
    previewDialog.value = { show: true, item: item }
}

const openRename = (item) => {
    renameDialog.value = { 
        show: true, 
        item: item, 
        filename: item.filename,
        loading: false 
    }
}

const confirmRename = async () => {
    if (!renameDialog.value.filename.trim()) return
    
    renameDialog.value.loading = true
    try {
        const response = await apiClient.put(`/media/${renameDialog.value.item.id}`, {
            filename: renameDialog.value.filename
        })
        
        // Update local item
        const index = items.value.findIndex(i => i.id === renameDialog.value.item.id)
        if (index !== -1) {
            items.value[index].filename = response.data.media.filename
        }
        renameDialog.value.show = false
    } catch (err) {
        console.error('Rename failed', err)
        alert('Rename failed')
    } finally {
        renameDialog.value.loading = false
    }
}

const deleteMedia = async (item) => {
  if (!confirm('Are you sure you want to delete this asset?')) return
  try {
    await apiClient.delete(`/media/${item.id}`)
    items.value = items.value.filter(i => i.id !== item.id)
  } catch (err) {
    alert(err.response?.data?.message || 'Delete failed')
  }
}

const handleImported = (media) => {
    items.value.unshift(media)
    pollStatusIfNeeded()
}

const formatSize = (bytes) => {
  if (bytes === 0) return '0 B'
  const k = 1024
  const sizes = ['B', 'KB', 'MB', 'GB']
  const i = Math.floor(Math.log(bytes) / Math.log(k))
  return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i]
}

const formatDate = (date) => dayjs(date).format('MMM D, YYYY')

</script>

<style scoped>
.hover-card {
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  background: rgba(255, 255, 255, 0.02);
}
.hover-card:hover {
  transform: translateY(-4px);
  background: rgba(255, 255, 255, 0.05);
  border-color: rgba(255, 255, 255, 0.2) !important;
}
.card-overlay {
  background: linear-gradient(to bottom, rgba(0,0,0,0.3) 0%, transparent 40%, rgba(0,0,0,0.6) 100%);
  opacity: 0;
  transition: opacity 0.2s ease;
}
.hover-card:hover .card-overlay {
  opacity: 1;
}
.backdrop-blur {
  backdrop-filter: blur(8px);
}
.bg-white-subtle {
  background: rgba(255, 255, 255, 0.03) !important;
}
</style>
