<template>
  <div v-if="isOpen" class="modal-backdrop show"></div>
  <div class="modal fade" :class="{ 'show d-block': isOpen }" tabindex="-1" role="dialog" @click.self="close">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content border-0 shadow-lg rounded-4">
        <div class="modal-header border-0">
          <h5 class="modal-title fw-bold">Select Media</h5>
          <div class="ms-auto d-flex gap-2">
             <button type="button" class="btn btn-sm btn-primary rounded-pill" @click="triggerFileInput">
                <span v-if="uploading" class="spinner-border spinner-border-sm text-white me-1"></span>
                <i v-else class="bi bi-cloud-upload me-1"></i> 
                {{ uploading ? 'Uploading...' : 'Upload New' }}
            </button>
            <input type="file" ref="fileInput" class="d-none" multiple @change="handleUpload">
            <button type="button" class="btn-close" @click="close"></button>
          </div>
        </div>
        <div class="modal-body p-3">
          <div class="row g-2">
             <!-- Loader -->
             <div v-if="loading" class="col-12 text-center py-5">
                <div class="spinner-border text-primary"></div>
             </div>

             <!-- Media Items -->
             <div v-for="media in mediaItems" :key="media.id" class="col-4 col-md-3">
                <div class="ratio ratio-1x1 rounded border overflow-hidden cursor-pointer position-relative group" 
                     @click="selectMedia(media)">
                    <!-- Video Type -->
                    <div v-if="media.type === 'video'" class="w-100 h-100 bg-dark d-flex align-items-center justify-content-center">
                        <i class="bi bi-film text-white fs-4"></i>
                        <img v-if="media.thumbnail_url" :src="media.thumbnail_url" class="position-absolute top-0 start-0 w-100 h-100 object-fit-cover opacity-50">
                        <span class="position-absolute top-0 end-0 m-1 badge bg-black bg-opacity-75" style="font-size: 10px;">VIDEO</span>
                        <span v-if="media.duration" class="position-absolute bottom-0 end-0 m-1 badge bg-black bg-opacity-75" style="font-size: 10px;">{{ formatDuration(media.duration) }}</span>
                    </div>
                    <!-- Image Type -->
                    <div v-else class="w-100 h-100 position-relative">
                        <img :src="media.url" class="w-100 h-100 object-fit-cover">
                        <span class="position-absolute top-0 end-0 m-1 badge bg-black bg-opacity-75" style="font-size: 10px;">PHOTO</span>
                    </div>
                    
                    <!-- Selection Indicator (Optional) -->
                    <div v-if="isSelected(media)" class="position-absolute top-0 start-0 w-100 h-100 bg-primary bg-opacity-25 d-flex align-items-center justify-content-center border border-primary border-3">
                        <i class="bi bi-check-circle-fill text-primary fs-3 bg-white rounded-circle"></i>
                    </div>
                </div>
             </div>

             <!-- Empty State -->
             <div v-if="!loading && mediaItems.length === 0" class="col-12 text-center py-5 text-muted">
                <i class="bi bi-image fs-1 d-block mb-3 opacity-25"></i>
                <p>No media found. Upload your first file to get started.</p>
             </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, watch, onMounted } from 'vue';
import axios from 'axios';

const props = defineProps({
  isOpen: Boolean,
  selectedIds: {
      type: Array,
      default: () => []
  }
});

const emit = defineEmits(['close', 'select']);

const mediaItems = ref([]);
const loading = ref(false);
const uploading = ref(false);
const fileInput = ref(null);

// Fetch Media
const loadMedia = async () => {
  loading.value = true;
  try {
    const res = await axios.get('/api/v1/media?json=true');
    mediaItems.value = res.data.data || res.data; 
  } catch (e) {
    console.error('Failed to load media', e);
  } finally {
    loading.value = false;
  }
};

// Handle File Upload
const triggerFileInput = () => fileInput.value.click();

const handleUpload = async (event) => {
    const files = event.target.files;
    if (!files.length) return;

    uploading.value = true;
    const formData = new FormData();
    Array.from(files).forEach(file => {
        formData.append('files[]', file);
    });

    try {
        const res = await axios.post('/api/v1/media', formData, {
            headers: { 'Content-Type': 'multipart/form-data' }
        });
        
        // Add new items to top
        const newItems = Array.isArray(res.data) ? res.data : [res.data];
        // Ensure standard structure if API returns varied response
        // Assuming API returns standard Media Resource
        mediaItems.value = [...newItems, ...mediaItems.value];
    } catch (e) {
        console.error('Upload failed', e);
        alert('Upload failed: ' + (e.response?.data?.message || e.message));
    } finally {
        uploading.value = false;
        event.target.value = '';
    }
};

const selectMedia = (media) => {
    emit('select', media);
};

const formatDuration = (seconds) => {
    if (!seconds) return '';
    const m = Math.floor(seconds / 60);
    const s = Math.floor(seconds % 60);
    return `${m}:${s.toString().padStart(2, '0')}`;
};

const isSelected = (media) => props.selectedIds.includes(media.id);

const close = () => emit('close');

// Watch for opening to reload
watch(() => props.isOpen, (val) => {
    if (val) loadMedia();
});

</script>

<style scoped>
.modal-backdrop { opacity: 0.5; background-color: #000; }
.cursor-pointer { cursor: pointer; }
.object-fit-cover { object-fit: cover; }
</style>
