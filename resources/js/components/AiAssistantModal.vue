<template>
  <div v-if="isOpen" class="modal-backdrop show"></div>
  <div class="modal fade" :class="{ 'show d-block': isOpen }" tabindex="-1" role="dialog" @click.self="close">
    <div class="modal-dialog modal-dialog-centered">
       <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-stars text-warning me-2"></i> AI Suggestions
                </h5>
                <button type="button" class="btn-close" @click="close"></button>
            </div>
            <div class="modal-body p-0">
                 <!-- Loader -->
                 <div v-if="loading" class="text-center p-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="small text-muted mt-2">Generating suggestions...</p>
                 </div>

                 <!-- Suggestions List -->
                 <div v-else-if="suggestions.length > 0" class="list-group list-group-flush">
                    <div v-for="(suggestion, index) in suggestions" :key="index" class="list-group-item p-3 border-bottom">
                         <!-- Object Type (Bundle) -->
                         <div v-if="typeof suggestion === 'object'" class="suggestion-bundle">
                             <div  v-if="suggestion.title" class="mb-2">
                                <label class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.65rem;">Title</label>
                                <div class="p-2 bg-light rounded small fw-bold">{{ suggestion.title }}</div>
                             </div>
                             <div  v-if="suggestion.content" class="mb-2">
                                <label class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.65rem;">Content</label>
                                <div class="p-2 bg-light rounded small" style="white-space: pre-line;">{{ suggestion.content }}</div>
                             </div>
                             <div v-if="suggestion.hashtags" class="mb-3">
                                <label class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.65rem;">Hashtags</label>
                                <div class="p-2 bg-light rounded small text-primary">{{ suggestion.hashtags }}</div>
                             </div>
                            <button type="button" class="btn btn-primary btn-sm rounded-pill px-4 w-100 fw-bold" 
                                    @click="select(suggestion)">
                                <i class="bi bi-check2-circle me-1"></i> Apply This Set
                            </button>
                         </div>
                         <!-- String Type -->
                         <button v-else type="button" class="btn btn-link text-decoration-none p-0 text-start text-dark w-100" 
                                @click="select(suggestion)">
                             <div class="d-flex align-items-center">
                                <i class="bi bi-magic text-primary me-3 flex-shrink-0"></i> 
                                <span>{{ suggestion }}</span>
                             </div>
                         </button>
                    </div>
                     <div class="p-3 bg-light text-center">
                        <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-4" @click="fetchSuggestions">
                            <i class="bi bi-arrow-clockwise me-1"></i> Suggest More
                        </button>
                    </div>
                 </div>

                 <!-- Empty/Initial State -->
                 <div v-else class="text-center p-4 text-muted">
                    <p>No suggestions yet.</p>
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
  context: {
      type: Object,
      default: () => ({})
  },
  mode: {
      type: String, // 'title', 'content', 'hashtags', 'all'
      default: 'all'
  }
});

const emit = defineEmits(['close', 'select']);

const loading = ref(false);
const suggestions = ref([]);

const fetchSuggestions = async () => {
    loading.value = true;
    try {
        const payload = {
            target: props.mode,
            context: props.context
        };
        const res = await axios.post('/api/v1/ai/suggest', payload);
        suggestions.value = res.data.suggestions || res.data; // Adjust based on API
    } catch (e) {
        console.error("AI Error", e);
        // Error handling?
    } finally {
        loading.value = false;
    }
};

const select = (suggestion) => {
    emit('select', suggestion);
    emit('close');
};

const close = () => emit('close');

watch(() => props.isOpen, (val) => {
    if (val) {
        suggestions.value = []; // Reset on open
        fetchSuggestions();
    }
});

</script>

<style scoped>
.modal-backdrop { opacity: 0.5; background-color: #000; }
</style>
