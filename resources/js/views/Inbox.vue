<template>
  <v-container fluid class="pa-6 h-100">
    <div class="d-flex flex-column h-100 gap-4">
      
      <!-- Top Bar: Header & Platform Filters -->
      <div class="d-flex justify-space-between align-center">
        <div>
           <h1 class="text-h4 font-weight-bold mb-1">Inbox</h1>
           <div class="text-subtitle-1 text-grey">Manage comments and interactions</div>
        </div>

        <!-- Platform Filters (Centered/Right) -->
        <v-card class="glass-card px-2 py-1 d-flex align-center gap-2" variant="outlined" rounded="pill">
            <v-tooltip location="bottom" text="All Platforms">
                <template v-slot:activator="{ props }">
                    <v-btn 
                        icon 
                        variant="text" 
                        :color="filters.platform === 'all' ? 'primary' : 'grey'"
                        @click="filters.platform = 'all'"
                        v-bind="props"
                    >
                        <v-icon>mdi-apps</v-icon>
                    </v-btn>
                </template>
            </v-tooltip>

            <v-divider vertical class="my-2"></v-divider>

            <v-tooltip location="bottom" text="YouTube">
                <template v-slot:activator="{ props }">
                    <v-btn icon variant="text" :color="filters.platform === 'youtube' ? 'red' : 'grey'" @click="filters.platform = 'youtube'" v-bind="props">
                        <v-icon>mdi-youtube</v-icon>
                    </v-btn>
                </template>
            </v-tooltip>

            <v-tooltip location="bottom" text="Facebook">
                <template v-slot:activator="{ props }">
                    <v-btn icon variant="text" :color="filters.platform === 'facebook' ? 'blue' : 'grey'" @click="filters.platform = 'facebook'" v-bind="props">
                        <v-icon>mdi-facebook</v-icon>
                    </v-btn>
                </template>
            </v-tooltip>

            <v-tooltip location="bottom" text="Instagram">
                <template v-slot:activator="{ props }">
                    <v-btn icon variant="text" :color="filters.platform === 'instagram' ? 'purple' : 'grey'" @click="filters.platform = 'instagram'" v-bind="props">
                        <v-icon>mdi-instagram</v-icon>
                    </v-btn>
                </template>
            </v-tooltip>

            <v-tooltip location="bottom" text="TikTok">
                <template v-slot:activator="{ props }">
                    <v-btn icon variant="text" :color="filters.platform === 'tiktok' ? 'black' : 'grey'" @click="filters.platform = 'tiktok'" v-bind="props">
                         <!-- Custom SVG for TikTok if MDI missing/issue -->
                         <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor">
                             <path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.65-1.58-1.02v10.95c0 4.61-3.77 8.32-8.29 8.31-4.08-.01-7.36-3.29-7.35-7.38.01-4.15 3.44-7.53 7.66-7.38v4.03h-.03c-1.44-.05-2.73.57-3.5 1.7-.8 1.13-.88 2.65-.22 3.84.73 1.34 2.27 2.06 3.75 1.76 1.3-.23 2.38-1.17 2.75-2.44.06-.22.09-.45.09-1.01V.02Z"/>
                         </svg>
                    </v-btn>
                </template>
            </v-tooltip>
        </v-card>

        <div class="d-flex gap-2">
            <v-btn 
                prepend-icon="mdi-refresh" 
                variant="outlined" 
                :loading="syncing" 
                @click="syncComments"
            >
                Sync
            </v-btn>
        </div>
      </div>

      <div class="d-flex flex-grow-1 gap-4 overflow-hidden">
        <!-- Accounts Sidebar (Restored) -->
        <v-card width="280" class="glass-card d-none d-md-flex flex-column py-4 flex-shrink-0" variant="outlined">
            <v-card-title class="text-subtitle-1 font-weight-bold px-4 pb-2">Accounts</v-card-title>
            <v-divider class="mb-2"></v-divider>
            
            <div class="overflow-y-auto flex-grow-1 px-2">
                <v-list density="compact" nav class="bg-transparent">
                    <v-list-item
                        prepend-icon="mdi-account-group"
                        title="All Accounts"
                        :active="!filters.account_id"
                        @click="filters.account_id = null"
                        color="primary"
                        rounded="lg"
                        class="mb-1"
                    ></v-list-item>
                    
                    <v-list-item
                        v-for="acc in accounts"
                        :key="acc.id"
                        :title="acc.name"
                        :prepend-avatar="acc.avatar"
                        :active="filters.account_id === acc.id"
                        @click="filters.account_id = acc.id"
                        color="primary"
                        rounded="lg"
                        class="mb-1 account-item"
                    >
                        <template v-slot:append>
                             <div class="d-flex align-center gap-2">
                                 <v-icon size="16" :color="getPlatformColor(acc.provider)">mdi-{{ acc.provider }}</v-icon>
                                 <v-badge v-if="acc.unread_count > 0" color="error" :content="acc.unread_count" inline></v-badge>
                             </div>
                        </template>
                    </v-list-item>
                </v-list>
            </div>
        </v-card>

        <!-- Main Feed -->
        <v-card class="glass-card flex-grow-1 d-flex flex-column overflow-hidden" :loading="loading" variant="outlined">
            <v-toolbar color="transparent" density="compact" class="px-2">
                <v-btn icon="mdi-menu" variant="text" class="d-md-none mr-2" @click="drawer = !drawer"></v-btn>
                <div class="text-subtitle-2 font-weight-bold ml-2">Comments</div>
                
                <v-spacer></v-spacer>

                <v-checkbox 
                    v-model="filters.unread_only" 
                    label="Unread only" 
                    hide-details 
                    density="compact"
                    class="mr-2"
                ></v-checkbox>
            </v-toolbar>
            
            <v-divider></v-divider>

            <div v-if="comments.length === 0 && !loading" class="d-flex flex-column align-center justify-center h-100 text-grey">
                <v-icon size="64" icon="mdi-inbox-outline" class="mb-4"></v-icon>
                <div class="text-h6">All caught up!</div>
                <div>No comments found.</div>
            </div>

            <v-list v-else lines="three" class="pa-4 bg-transparent overflow-y-auto flex-grow-1">
                <template v-for="(comment, index) in comments" :key="comment.id">
                        <comment-item 
                        :comment="comment" 
                        @reply="handleReplySuccess"
                        @delete="handleDelete"
                        ></comment-item>
                        <v-divider v-if="index < comments.length - 1" class="my-4"></v-divider>
                </template>
                
                 <!-- Pagination -->
                <div class="d-flex justify-center pa-4" v-if="meta.last_page > 1">
                    <v-pagination
                        v-model="page"
                        :length="meta.last_page"
                        @update:model-value="fetchComments"
                        density="comfortable"
                    ></v-pagination>
                </div>
            </v-list>
        </v-card>
      </div>
    </div>
  </v-container>
</template>

<script setup>
import { ref, reactive, onMounted, watch } from 'vue';
import apiClient from '@/api';
import CommentItem from '@/components/CommentItem.vue';

const loading = ref(false);
const syncing = ref(false);
const comments = ref([]);
const accounts = ref([]);
const page = ref(1);
const meta = ref({});

const filters = reactive({
    platform: 'all',
    account_id: null,
    unread_only: false
});

const getPlatformColor = (platform) => {
    switch(platform) {
        case 'youtube': return 'red';
        case 'facebook': return 'blue';
        case 'instagram': return 'purple';
        case 'tiktok': return 'black';
        default: return 'grey';
    }
};

const fetchComments = async () => {
    loading.value = true;
    try {
        const params = {
            page: page.value,
            platform: filters.platform !== 'all' ? filters.platform : null,
            account_id: filters.account_id,
            unread_only: filters.unread_only ? 1 : 0
        };
        
        const response = await apiClient.get('/inbox', { params });
        comments.value = response.data.data;
        accounts.value = response.data.accounts; 
        meta.value = response.data.meta;
    } catch (error) {
        console.error('Failed to load inbox:', error);
    } finally {
        loading.value = false;
    }
};

const syncComments = async () => {
    syncing.value = true;
    try {
        await apiClient.post('/inbox/sync');
        window.dispatchEvent(new CustomEvent('snackbar-success', { detail: 'Sync started! Refresh in a moment.' }));
        setTimeout(fetchComments, 2000);
    } catch (error) {
        window.dispatchEvent(new CustomEvent('snackbar-error', { detail: 'Sync failed.' }));
    } finally {
        syncing.value = false;
    }
};

const handleReplySuccess = () => {
    fetchComments();
};

const handleDelete = async (comment) => {
    if (!confirm('Are you sure you want to delete this comment?')) return;
    try {
        await apiClient.delete(`/inbox/${comment.id}`);
        comments.value = comments.value.filter(c => c.id !== comment.id);
        window.dispatchEvent(new CustomEvent('snackbar-success', { detail: 'Comment deleted.' }));
    } catch (error) {
        window.dispatchEvent(new CustomEvent('snackbar-error', { detail: 'Delete failed.' }));
    }
};

watch(filters, () => {
    page.value = 1;
    fetchComments();
});

onMounted(() => {
    fetchComments();
});
</script>

<style scoped>
.glass-card {
  background: rgba(var(--v-theme-surface), 0.7) !important;
  backdrop-filter: blur(10px);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
  border-radius: 12px;
}

.gap-2 { gap: 8px; }
.gap-4 { gap: 16px; }

.hover-scale {
    transition: transform 0.2s;
}
.hover-scale:hover {
    transform: scale(1.1);
}

.ring-active {
    border: 2px solid rgb(var(--v-theme-primary));
}

/* Custom scrollbar for sidebar */
.overflow-y-auto::-webkit-scrollbar {
  width: 4px;
}
.overflow-y-auto::-webkit-scrollbar-thumb {
  background: rgba(0,0,0,0.2);
  border-radius: 2px;
}
</style>
