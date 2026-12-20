<template>
    <div>
        <v-card class="mb-4" elevation="0" rounded="lg">
            <v-card-title class="d-flex align-center py-3 px-4">
                <v-icon color="primary" class="mr-3">mdi-post</v-icon>
                <span class="text-h5 font-weight-bold">Manage Posts</span>
                <v-spacer></v-spacer>
            </v-card-title>
        </v-card>

        <v-card elevation="0" border rounded="lg">
             <v-data-table-server
                v-model:items-per-page="itemsPerPage"
                :headers="headers"
                :items="posts"
                :items-length="totalPosts"
                :loading="loading"
                :search="search"
                :items-per-page-options="[10, 20, 50, 100]"
                @update:options="loadItems"
                hover
                item-value="id"
            >
                <template v-slot:top>
                    <v-toolbar flat density="compact" color="transparent" class="px-2">
                         <v-text-field
                            v-model="search"
                            prepend-inner-icon="mdi-magnify"
                            label="Search Content or User"
                            single-line
                            hide-details
                            variant="outlined"
                            density="compact"
                            style="max-width: 300px;"
                            @update:model-value="loadItems({ page: 1, itemsPerPage, sortBy: [] })" 
                        ></v-text-field>

                         <v-spacer></v-spacer>
                         
                         <v-chip-group v-model="statusFilter" selected-class="text-primary" mandatory>
                            <v-chip filter value="" variant="outlined">All</v-chip>
                            <v-chip filter value="published" variant="outlined" color="success">Published</v-chip>
                            <v-chip filter value="scheduled" variant="outlined" color="info">Scheduled</v-chip>
                            <v-chip filter value="failed" variant="outlined" color="error">Failed</v-chip>
                        </v-chip-group>
                    </v-toolbar>
                </template>

                 <template v-slot:item.media="{ item }">
                    <div v-if="item.media && item.media.length" class="py-2">
                        <v-avatar size="48" rounded="lg">
                            <v-img :src="item.media[0].url" cover></v-img>
                        </v-avatar>
                         <span v-if="item.media.length > 1" class="text-caption ml-1 font-weight-bold">+{{ item.media.length - 1 }}</span>
                    </div>
                    <div v-else class="py-2 text-center">
                         <v-icon color="grey-lighten-1">mdi-note-text-outline</v-icon>
                    </div>
                </template>

                <template v-slot:item.content="{ item }">
                    <div class="text-body-2 text-truncate" style="max-width: 250px;">
                        {{ item.content ? item.content : '(No content)' }}
                    </div>
                </template>

                <template v-slot:item.user="{ item }">
                    <div v-if="item.user" class="d-flex align-center py-2">
                        <v-avatar color="secondary" size="32" class="mr-2">
                            <span class="text-white font-weight-bold text-caption">{{ (item.user.name || 'U').charAt(0).toUpperCase() }}</span>
                        </v-avatar>
                        <div>
                            <div class="font-weight-bold text-caption">{{ item.user.name }}</div>
                            <div class="text-caption text-grey" style="font-size: 0.7rem;">{{ item.user.email }}</div>
                        </div>
                    </div>
                </template>

                <template v-slot:item.platforms="{ item }">
                    <div class="d-flex flex-wrap gap-1">
                        <v-icon
                            v-for="platform in item.platforms"
                            :key="platform"
                            :color="getPlatformColor(platform)"
                            size="small"
                            class="mr-1"
                            :icon="getPlatformIcon(platform)"
                            :title="platform"
                        ></v-icon>
                    </div>
                </template>

                <template v-slot:item.stats="{ item }">
                   <!-- Placeholder for aggregated stats if available in future -->
                   <div class="d-flex align-center text-caption text-grey">
                       <span class="mr-2"><v-icon size="x-small" class="mr-1">mdi-heart</v-icon> -</span>
                       <span class="mr-2"><v-icon size="x-small" class="mr-1">mdi-comment</v-icon> -</span>
                       <span><v-icon size="x-small" class="mr-1">mdi-share</v-icon> -</span>
                   </div>
                </template>

                <template v-slot:item.status="{ item }">
                    <v-chip
                        :color="getStatusColor(item.status)"
                        size="small"
                        variant="tonal"
                        class="font-weight-bold text-uppercase"
                    >
                        {{ item.status }}
                    </v-chip>
                    <div v-if="item.status === 'scheduled'" class="text-caption text-grey mt-1">
                        {{ new Date(item.scheduled_at).toLocaleString() }}
                    </div>
                </template>

                <template v-slot:item.created_at="{ item }">
                    <span class="text-caption">{{ new Date(item.created_at).toLocaleDateString() }}</span>
                </template>

                <template v-slot:item.actions="{ item }">
                    <div class="d-flex justify-end">
                         <v-btn icon="mdi-eye" size="small" variant="text" color="info" @click="viewPost(item)"></v-btn>
                    </div>
                </template>
            </v-data-table-server>
        </v-card>

        <!-- View Post Dialog -->
        <v-dialog v-model="showDialog" max-width="600px">
            <v-card v-if="selectedPost" rounded="lg">
                <v-card-title class="d-flex justify-space-between align-center pa-4 bg-surface-light">
                    <span>Post Details</span>
                    <v-chip :color="getStatusColor(selectedPost.status)" size="small" variant="elevated">
                        {{ selectedPost.status.toUpperCase() }}
                    </v-chip>
                </v-card-title>
                
                <v-card-text class="pa-4">
                    <div class="d-flex mb-4">
                         <v-avatar color="secondary" size="40" class="mr-3">
                            <span class="text-white font-weight-bold">{{ (selectedPost.user?.name || 'U').charAt(0).toUpperCase() }}</span>
                        </v-avatar>
                        <div>
                             <div class="font-weight-bold">{{ selectedPost.user?.name }}</div>
                             <div class="text-caption text-grey">{{ new Date(selectedPost.created_at).toLocaleString() }}</div>
                        </div>
                    </div>

                    <div class="text-body-1 mb-4" style="white-space: pre-wrap;">{{ selectedPost.content }}</div>

                    <v-row v-if="selectedPost.media && selectedPost.media.length" dense class="mb-4">
                         <v-col v-for="(media, i) in selectedPost.media" :key="i" cols="12" sm="6">
                             <v-img :src="media.url" cover aspect-ratio="1.5" class="rounded-lg border"></v-img>
                         </v-col>
                    </v-row>
                    
                    <v-divider class="mb-3"></v-divider>
                    
                    <div class="text-subtitle-2 font-weight-bold mb-2">Target Platforms</div>
                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <v-chip v-for="p in selectedPost.platforms" :key="p" size="small" :prepend-icon="getPlatformIcon(p)" :color="getPlatformColor(p)" variant="outlined">
                            {{ p.toUpperCase() }}
                        </v-chip>
                    </div>

                    <div v-if="selectedPost.status === 'failed'" class="bg-red-lighten-5 pa-3 rounded text-error text-caption">
                        <strong>Error:</strong> {{ selectedPost.error_message || 'Unknown failure' }}
                    </div>

                </v-card-text>
                <v-card-actions class="pa-4">
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showDialog = false">Close</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
        
        <v-snackbar v-model="toast.show" :color="toast.color" :timeout="3000">
            {{ toast.message }}
        </v-snackbar>
    </div>
</template>

<script setup>
import { ref, reactive, watch } from 'vue';
import apiClient from '@/api';

const posts = ref([]);
const totalPosts = ref(0);
const loading = ref(true);
const itemsPerPage = ref(10);
const search = ref('');
const statusFilter = ref('');
const showDialog = ref(false);
const selectedPost = ref(null);

const toast = reactive({ show: false, message: '', color: 'success' });
const showToast = (message, color = 'success') => {
    toast.message = message;
    toast.color = color;
    toast.show = true;
};

const headers = [
    { title: 'Media', key: 'media', align: 'start', sortable: false, width: '80px' },
    { title: 'User', key: 'user', align: 'start', sortable: false },
    { title: 'Content', key: 'content', align: 'start', sortable: false },
    { title: 'Platforms', key: 'platforms', align: 'start', sortable: false },
    { title: 'Stats', key: 'stats', align: 'start', sortable: false },
    { title: 'Status', key: 'status', align: 'start', sortable: false },
    { title: 'Date', key: 'created_at', align: 'end', sortable: true },
    { title: 'Actions', key: 'actions', align: 'end', sortable: false },
];

const loadItems = async ({ page, itemsPerPage, sortBy }) => {
    loading.value = true;
    try {
        const params = {
            page,
            itemsPerPage,
            search: search.value,
        };
        if (statusFilter.value) {
            params.status = statusFilter.value;
        }

        const res = await apiClient.get('/admin/posts', { params });
         if (res.data.success) {
            posts.value = res.data.data.data;
            totalPosts.value = res.data.data.total;
        }
    } catch (e) {
        showToast('Failed to load posts', 'error');
    } finally {
        loading.value = false;
    }
};

watch(statusFilter, () => {
    loadItems({ page: 1, itemsPerPage: itemsPerPage.value, sortBy: [] });
});

const getStatusColor = (status) => {
    switch(status) {
        case 'published': return 'success';
        case 'scheduled': return 'info';
        case 'failed': return 'error';
        default: return 'grey';
    }
};

const getPlatformIcon = (platform) => {
    switch(platform) {
        case 'facebook': return 'mdi-facebook';
        case 'instagram': return 'mdi-instagram';
        case 'twitter': return 'mdi-twitter';
        case 'linkedin': return 'mdi-linkedin';
        case 'youtube': return 'mdi-youtube';
        case 'tiktok': return 'mdi-music-note'; // Approximate for TikTok
        default: return 'mdi-share-variant';
    }
};

const getPlatformColor = (platform) => {
    switch(platform) {
        case 'facebook': return '#1877F2';
        case 'instagram': return '#E4405F';
        case 'twitter': return '#1DA1F2';
        case 'linkedin': return '#0A66C2';
        case 'youtube': return '#FF0000';
        case 'tiktok': return '#000000';
        default: return 'grey';
    }
};

const viewPost = (item) => {
    selectedPost.value = item;
    showDialog.value = true;
};
</script>
