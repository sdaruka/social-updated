<template>
  <div class="post-form-container">
    <!-- Validation Alerts -->
    <div v-if="validationError" class="alert alert-danger d-flex align-items-center shadow-sm mb-4">
      <i class="bi bi-exclamation-octagon-fill me-3 fs-4"></i>
      <div class="flex-grow-1" style="white-space: pre-line;">{{ validationError }}</div>
      <button type="button" class="btn-close" @click="validationError = null"></button>
    </div>

    <form @submit.prevent="submitForm" novalidate>
      <div class="row g-4">
        <!-- Platform Selection (Left Column) -->
        <div class="col-lg-4">
          <div class="card border-0 shadow-sm">
            <div class="card-body">
              <h5 class="card-title fw-bold mb-3">Accounts</h5>
              <!-- Loading State -->
               <div v-if="isLoadingAccounts" class="text-center py-3">
                  <div class="spinner-border text-primary" role="status"></div>
               </div>
              
              <div v-else class="d-flex flex-column gap-2">
                <div v-for="(group, provider) in groupedAccounts" :key="provider" class="mb-2">
                   <h6 class="text-uppercase text-muted small fw-bold mb-2 ps-1" style="font-size: 0.7rem;">{{ provider }}</h6>
                   <div v-for="account in group" :key="account.id" 
                        class="form-check form-switch d-flex align-items-center justify-content-between p-2 border rounded transition-all"
                        :class="selectedAccounts.includes(String(account.id)) ? 'border-primary bg-white shadow-sm' : 'bg-light opacity-75'">
                      <label class="form-check-label d-flex align-items-center gap-2 cursor-pointer flex-grow-1 mb-0" :for="'platform_' + account.id">
                          <i :class="getProviderIcon(account.provider)" :style="{ color: getProviderColor(account.provider) }"></i>
                          <span class="small fw-bold text-truncate" style="max-width: 120px;">{{ account.name }}</span>
                      </label>
                      <input class="form-check-input" type="checkbox" role="switch" 
                             :id="'platform_' + account.id" 
                             :value="String(account.id)"
                             v-model="selectedAccounts">
                   </div>
                </div>
                <div v-if="Object.keys(groupedAccounts).length === 0" class="text-center text-muted small py-3">
                    No connected accounts found.
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Content Editor (Right Column) -->
        <div class="col-lg-8">
           <div class="card border-0 shadow-sm">
              <div class="card-body">
                  <h5 class="fw-bold mb-3">Content</h5>
                  
                  <!-- Tabs -->
                  <ul class="nav nav-pills mb-3 p-1 bg-light rounded-pill d-inline-flex border-0 overflow-auto" style="width: auto; max-width: 100%;">
                      <li class="nav-item">
                        <button type="button" class="nav-link small fw-bold px-3 py-1.5 rounded-pill transition-all" 
                                :class="activeTab === 'general' ? 'bg-white shadow-sm text-primary' : 'text-muted'"
                                @click="activeTab = 'general'">
                            <i class="bi bi-card-text me-1"></i> General
                        </button>
                      </li>
                      <li v-for="provider in activeProviders" :key="provider" class="nav-item">
                          <button type="button" class="nav-link small fw-bold text-capitalize px-3 py-1.5 rounded-pill transition-all" 
                                  :class="activeTab === provider ? 'bg-white shadow-sm text-primary' : 'text-muted'"
                                  @click="activeTab = provider"
                                  :title="provider">
                              <i :class="getProviderIcon(provider)"></i>
                          </button>
                      </li>
                  </ul>

                  <div class="tab-content">
                      <!-- General Tab -->
                      <div v-show="activeTab === 'general'">
                          <div class="mb-3">
                              <label class="form-label small fw-bold mb-1">Post Title</label>
                              <div class="input-group">
                                <input type="text" class="form-control form-control-sm" v-model="general.title" placeholder="Enter post title...">
                                <button class="btn btn-outline-secondary btn-sm" type="button" @click="openAiModal('title')">
                                  <i class="bi bi-magic"></i> AI
                                </button>
                              </div>
                          </div>
                          <div class="mb-3">
                              <label class="form-label small fw-bold mb-1">Content</label>
                              <div class="position-relative">
                                <textarea class="form-control form-control-sm" v-model="general.content" rows="4" placeholder="Main post content..."></textarea>
                                <button class="btn btn-link btn-sm position-absolute bottom-0 end-0 text-decoration-none" type="button" @click="openAiModal('content')" style="z-index: 5;">
                                  <i class="bi bi-magic"></i> AI Write
                                </button>
                              </div>
                          </div>
                          <div class="mb-3">
                              <label class="form-label small fw-bold mb-1">Hashtags</label>
                              <div class="input-group">
                                <input type="text" class="form-control form-control-sm" v-model="general.hashtags" placeholder="#social #marketing">
                                <button class="btn btn-outline-secondary btn-sm" type="button" @click="openAiModal('hashtags')">
                                    <i class="bi bi-hash"></i> AI Tags
                                </button>
                              </div>
                          </div>
                      </div>

                      <!-- Platform Specific Tabs -->
                      <div v-for="provider in activeProviders" :key="provider" v-show="activeTab === provider">
                          <div class="d-flex align-items-center mb-3 bg-primary bg-opacity-10 text-primary rounded px-3 py-2 small fw-semibold">
                              <i class="bi bi-pencil-square me-2"></i>
                              <span>Customizing for <span class="text-capitalize">{{ provider }}</span></span>
                          </div>

                          <!-- YouTube Layout -->
                          <div v-if="provider === 'youtube'" class="row g-3">
                              <div class="col-md-8">
                                  <div class="mb-3">
                                      <label class="form-label small fw-bold mb-1">Video Title <span class="text-danger">*</span></label>
                                      <input type="text" class="form-control form-control-sm" v-model="versions.youtube.title" :placeholder="general.title || 'Enter video title...'">
                                  </div>
                                  <div class="mb-3">
                                      <label class="form-label small fw-bold mb-1">Description</label>
                                      <textarea class="form-control form-control-sm" v-model="versions.youtube.description" rows="5" :placeholder="general.content || 'Video description...'"></textarea>
                                  </div>
                              </div>
                              <div class="col-md-4">
                                  <div class="p-3 bg-light rounded border border-dashed h-100">
                                      <label class="form-label small fw-bold d-block mb-2">Visibility</label>
                                      <select class="form-select form-select-sm" v-model="versions.youtube.visibility">
                                          <option value="public">Public</option>
                                          <option value="unlisted">Unlisted</option>
                                          <option value="private">Private</option>
                                      </select>
                                  </div>
                              </div>
                          </div>

                          <!-- TikTok Layout -->
                          <div v-else-if="provider === 'tiktok'">
                               <div class="mb-3">
                                  <label class="form-label small fw-bold mb-1">Caption</label>
                                  <textarea class="form-control form-control-sm" v-model="versions.tiktok.content" rows="4" :placeholder="general.content || 'TikTok caption...'"></textarea>
                               </div>
                               <!-- Compliance Checks -->
                               <div class="bg-light rounded p-3 mb-3">
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" id="tiktokConsent" v-model="tiktokConsent">
                                        <label class="form-check-label small" for="tiktokConsent">
                                            I confirm this content complies with <a href="#" target="_blank">TikTok Community Guidelines</a>.
                                        </label>
                                    </div>
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold small mb-1">Privacy</label>
                                            <select class="form-select form-select-sm" v-model="versions.tiktok.privacy_level">
                                                <option :value="null" disabled>Select Privacy...</option>
                                                <option v-for="opt in tiktokPrivacyOptions" :key="opt.value" :value="opt.value" :disabled="opt.disabled">
                                                    {{ opt.label }}
                                                </option>
                                            </select>
                                        </div>
                                         <div class="col-md-6">
                                              <label class="form-label fw-bold small mb-1">Interactions</label>
                                              <div class="d-flex flex-wrap gap-2">
                                                  <div class="form-check small">
                                                      <input class="form-check-input" type="checkbox" v-model="versions.tiktok.disable_comment">
                                                      <label class="form-check-label">No Comments</label>
                                                  </div>
                                                  <div class="form-check small">
                                                      <input class="form-check-input" type="checkbox" v-model="versions.tiktok.disable_duet">
                                                      <label class="form-check-label">No Duet</label>
                                                  </div>
                                                  <div class="form-check small">
                                                      <input class="form-check-input" type="checkbox" v-model="versions.tiktok.disable_stitch">
                                                      <label class="form-check-label">No Stitch</label>
                                                  </div>
                                              </div>
                                         </div>
                                    </div>
                               </div>
                          </div>

                          <!-- Generic Layout -->
                          <div v-else>
                              <div class="mb-3">
                                  <label class="form-label small fw-bold mb-1">Custom Caption</label>
                                  <textarea class="form-control form-control-sm" v-model="getProviderVersion(provider).content" rows="5" :placeholder="general.content || 'Custom caption...'"></textarea>
                              </div>
                          </div>
                      </div>
                  </div>

                  <hr class="my-3 opacity-25">

                  <!-- Media Section -->
                  <div class="mb-3">
                      <div class="d-flex justify-content-between align-items-center mb-2">
                          <label class="form-label small fw-bold mb-0">Attached Media</label>
                          <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1" @click="openMediaPicker('main')">
                              <i class="bi bi-plus-lg me-1"></i> Add Media
                          </button>
                      </div>
                      <div class="row g-2">
                          <div v-for="media in selectedMedia" :key="media.id" class="col-3 col-md-2 position-relative">
                              <div class="ratio ratio-1x1 border rounded overflow-hidden shadow-sm bg-light">
                                  <div v-if="media.type === 'video'" class="w-100 h-100 bg-dark d-flex align-items-center justify-content-center">
                                      <i class="bi bi-film text-white fs-5"></i>
                                      <img v-if="media.thumbnail_url" :src="media.thumbnail_url" class="position-absolute top-0 start-0 w-100 h-100 object-fit-cover opacity-50">
                                  </div>
                                  <img v-else :src="media.url" class="w-100 h-100 object-fit-cover">
                              </div>
                              <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 p-0 rounded-circle d-flex align-items-center justify-content-center shadow-sm" style="width: 18px; height: 18px;" @click="removeMedia(media.id)">
                                  <span style="font-size: 12px; line-height: 1;">&times;</span>
                              </button>
                          </div>
                          <div v-if="selectedMedia.length === 0" class="col-12 text-center text-muted small py-3 bg-light rounded border border-dashed">
                              No media attached.
                          </div>
                      </div>
                  </div>

                  <!-- Footer Actions -->
                   <div class="d-flex flex-column flex-md-row gap-3 justify-content-between align-items-center mt-3 pt-3 border-top">
                        <div class="d-flex align-items-center gap-3 w-100 w-md-auto">
                           <div class="d-flex align-items-center gap-2">
                              <label class="small fw-bold text-muted mb-0">Schedule:</label>
                              <input type="datetime-local" class="form-control form-control-sm py-1" v-model="scheduledAt" :disabled="postImmediately" style="width: 180px;">
                           </div>
                           <div class="form-check d-flex align-items-center gap-2 pt-1">
                              <input class="form-check-input mt-0" type="checkbox" id="postNow" v-model="postImmediately">
                              <label class="form-check-label small fw-bold text-muted cursor-pointer" for="postNow">Publish Now</label>
                           </div>
                        </div>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 py-2 fw-bold shadow-sm" :disabled="isSubmitting || isPublishDisabled">
                             <span v-if="isSubmitting" class="spinner-border spinner-border-sm me-1"></span>
                             {{ submitButtonText }}
                        </button>
                   </div>
              </div>
           </div>
        </div>
      </div>
    </form>
    
    <!-- Modals -->
    <MediaPicker 
        :is-open="showMediaPicker" 
        :selected-ids="selectedMedia.map(m => m.id)"
        @close="showMediaPicker = false"
        @select="handleMediaSelect"
    />
    
    <AiAssistantModal
        :is-open="showAiModal"
        :mode="aiMode"
        :context="aiContext"
        @close="showAiModal = false"
        @select="handleAiSelect"
    />
  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import axios from 'axios';
import MediaPicker from './MediaPicker.vue';
import AiAssistantModal from './AiAssistantModal.vue';

const router = useRouter();
const route = useRoute();

// Modals State
const showMediaPicker = ref(false);
const showAiModal = ref(false);
const aiContext = ref({});
const aiMode = ref('all');

// State
const selectedAccounts = ref([]);
const accounts = ref([]);
// ... (rest of state)

// Methods
// ... (existing methods)

const openMediaPicker = () => {
    showMediaPicker.value = true;
};

const handleMediaSelect = (media) => {
    // Prevent duplicates
    if (!selectedMedia.value.find(m => m.id === media.id)) {
        selectedMedia.value.push(media);
    }
};

const openAiModal = (target) => {
    aiMode.value = target || 'all';
    // Build context
    aiContext.value = {
        title: general.title,
        content: general.content,
        hashtags: general.hashtags,
        accounts: activeProviders.value
    };
    showAiModal.value = true;
};

const handleAiSelect = (suggestion) => {
    if (typeof suggestion === 'object') {
        // Bundle
        if (suggestion.title && !general.title) general.title = suggestion.title;
        if (suggestion.content) general.content = suggestion.content;
        if (suggestion.hashtags) general.hashtags = suggestion.hashtags;
    } else {
        // Single String - decide where to put it based on mode
        if (aiMode.value === 'title') general.title = suggestion;
        else if (aiMode.value === 'hashtags') general.hashtags = suggestion;
        else general.content = general.content ? general.content + '\n' + suggestion : suggestion;
    }
    showAiModal.value = false;
};

const isLoadingAccounts = ref(false);
const activeTab = ref('general');
const validationError = ref(null);
const isSubmitting = ref(false);

const general = reactive({
    title: '',
    content: '',
    hashtags: '',
    tone: 'professional'
});

const versions = reactive({
    youtube: { title: '', description: '', visibility: 'public' },
    tiktok: { content: '', privacy_level: null, disable_comment: false, disable_duet: false, disable_stitch: false },
    facebook: { content: '', is_reel: false },
    instagram: { content: '' },
    twitter: { content: '' },
    linkedin: { content: '' }
});

const selectedMedia = ref([]);
const postImmediately = ref(false);
const scheduledAt = ref('');

// TikTok Specifics
const tiktokConsent = ref(false);
const tiktokPrivacyOptions = ref([
    { value: 'PUBLIC_TO_EVERYONE', label: 'Everyone' },
    { value: 'MUTUAL_FOLLOW_FRIENDS', label: 'Friends' },
    { value: 'SELF_ONLY', label: 'Only You' }
]);

// Computed
const groupedAccounts = computed(() => {
    const groups = {};
    accounts.value.forEach(acc => {
        if (!groups[acc.provider]) groups[acc.provider] = [];
        groups[acc.provider].push(acc);
    });
    return groups;
});

const activeProviders = computed(() => {
    const providers = new Set();
    selectedAccounts.value.forEach(id => {
        const acc = accounts.value.find(a => String(a.id) === String(id));
        if (acc) providers.add(acc.provider);
    });
    return Array.from(providers);
});

const submitButtonText = computed(() => {
    if (isSubmitting.value) return 'Processing...';
    if (scheduledAt.value && !postImmediately.value) return 'Schedule Post';
    return 'Publish Now';
});

const isPublishDisabled = computed(() => {
    if (isSubmitting.value) return true;
    if (activeProviders.value.includes('tiktok')) {
        if (!tiktokConsent.value) return true;
        if (!versions.tiktok.privacy_level) return true;
    }
    return false;
});

// Methods
const getProviderIcon = (provider) => {
    const map = {
        facebook: 'bi-facebook',
        twitter: 'bi-twitter-x',
        linkedin: 'bi-linkedin',
        instagram: 'bi-instagram',
        youtube: 'bi-youtube',
        tiktok: 'bi-tiktok'
    };
    return 'bi ' + (map[provider] || 'bi-share');
};

const getProviderColor = (provider) => {
     const map = {
        facebook: '#1877F2',
        twitter: '#000000',
        linkedin: '#0A66C2',
        instagram: '#E4405F',
        youtube: '#FF0000',
        tiktok: '#000000'
    };
    return map[provider] || '#6c757d';
};

const getProviderVersion = (provider) => {
    if (!versions[provider]) {
        versions[provider] = { content: '' };
    }
    return versions[provider];
};

const removeMedia = (id) => {
    selectedMedia.value = selectedMedia.value.filter(m => m.id !== id);
};

// Lifecycle
onMounted(async () => {
    await fetchAccounts();
    
    // Check for "Edit Mode" via route params
    if (route.params.id) {
        await loadPost(route.params.id);
    }
});

const fetchAccounts = async () => {
    isLoadingAccounts.value = true;
    try {
        const res = await axios.get('/api/v1/social-accounts');
        accounts.value = res.data.data || res.data; // Adjust based on API structure
    } catch (e) {
        console.error('Failed to load accounts', e);
    } finally {
        isLoadingAccounts.value = false;
    }
};

const loadPost = async (id) => {
    try {
        const res = await axios.get(`/api/v1/posts/${id}`);
        const post = res.data.post || res.data.data; // Adjust based on API
        
        // Populate Form
        general.title = post.title;
        general.content = typeof post.content === 'string' ? post.content : post.content?.content || '';
        general.hashtags = post.hashtags;
        
        // Populate Versions
        if (post.versions) {
            Object.assign(versions, post.versions);
        }
        
        // Media
        selectedMedia.value = post.media;
        
        // Accounts
        if (post.platform_accounts) {
            selectedAccounts.value = post.platform_accounts.map(String);
        }
        
        // Schedule
        if (post.scheduled_at) {
             // Basic ISO to datetime-local conversion
             scheduledAt.value = post.scheduled_at.substring(0, 16);
        }
    } catch (e) {
        console.error('Failed to load post', e);
        validationError.value = "Failed to load post data.";
    }
};

const submitForm = async () => {
    validationError.value = null;
    isSubmitting.value = true;
    
    try {
        // Construct Payload
        const payload = {
            platform_accounts: selectedAccounts.value,
            title: general.title,
            content: general.content,
            hashtags: general.hashtags,
            media: selectedMedia.value.map(m => m.id),
            scheduled_at: postImmediately.value ? null : scheduledAt.value,
            versions: versions
        };

        let res;
        if (route.params.id) {
            res = await axios.put(`/api/v1/posts/${route.params.id}`, payload);
        } else {
             res = await axios.post('/api/v1/posts', payload);
        }

        if (res.data.success) {
            // Success
            router.push({ name: 'posts' }); // Assume route name
        }
    } catch (e) {
        console.error(e);
        if (e.response && e.response.data && e.response.data.message) {
            validationError.value = e.response.data.message;
        } else {
            validationError.value = "An unknown error occurred.";
        }
    } finally {
        isSubmitting.value = false;
    }
};

// Methods integrated above

</script>

<style scoped>
.transition-all { transition: all 0.2s ease-in-out; }
.cursor-pointer { cursor: pointer; }
.object-fit-cover { object-fit: cover; }
</style>
