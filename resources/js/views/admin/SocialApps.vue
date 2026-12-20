<template>
    <div>
        <v-card class="mb-4" elevation="0" rounded="lg">
            <v-card-title class="d-flex align-center py-3 px-4">
                <v-icon color="primary" class="mr-3">mdi-connection</v-icon>
                <span class="text-h5 font-weight-bold">Social Apps Configuration</span>
                <v-spacer></v-spacer>
                <v-btn variant="tonal" color="info" class="mr-2" prepend-icon="mdi-school" @click="showGuide = true">
                    Setup Guide
                </v-btn>
                <v-btn color="primary" prepend-icon="mdi-plus" elevation="1" @click="openModal()">
                    Connect App
                </v-btn>
            </v-card-title>
        </v-card>

        <!-- Guide Modal -->
        <v-dialog v-model="showGuide" max-width="900px" scrollable>
            <v-card rounded="lg" height="700" class="d-flex flex-column">
                <v-card-title class="d-flex align-center pa-4 border-b bg-surface">
                    <div>
                        <span class="text-h6 font-weight-bold">Platform Configuration Guide</span>
                        <div class="text-caption text-medium-emphasis">Step-by-step instructions to obtain API keys</div>
                    </div>
                    <v-spacer></v-spacer>
                    <v-btn icon="mdi-close" variant="text" @click="showGuide = false"></v-btn>
                </v-card-title>
                
                <v-card-text class="pa-0 flex-grow-1" style="height: 100%; overflow: hidden;">
                    <v-row class="ma-0 h-100" no-gutters>
                        <!-- Sidebar -->
                        <v-col cols="3" class="border-e h-100 overflow-y-auto bg-background">
                            <v-list density="compact" nav bg-color="transparent" color="primary" class="pa-2">
                                 <v-list-item value="facebook" @click="guideTab = 'facebook'" :active="guideTab === 'facebook'" rounded="lg" class="mb-1" prepend-icon="mdi-facebook">Facebook / IG</v-list-item>
                                 <v-list-item value="google" @click="guideTab = 'google'" :active="guideTab === 'google'" rounded="lg" class="mb-1" prepend-icon="mdi-google">Google / YouTube</v-list-item>
                            </v-list>
                        </v-col>

                        <!-- Content -->
                        <v-col cols="9" class="h-100 overflow-y-auto bg-surface">
                            <v-window v-model="guideTab" class="h-100">
                                <!-- Facebook -->
                                <v-window-item value="facebook" class="pa-6">
                                <div class="d-flex align-center mb-6">
                                    <v-icon color="#1877F2" size="x-large" class="mr-3">mdi-facebook</v-icon>
                                    <div>
                                        <h2 class="text-h6 font-weight-bold">Meta (Facebook & Instagram)</h2>
                                        <div class="text-tiny text-medium-emphasis">For publishing to Pages and Instagram Business Accounts</div>
                                    </div>
                                </div>

                                <v-timeline density="compact" align="start" truncate-line="start">
                                    <v-timeline-item dot-color="#1877F2" size="x-small">
                                        <div class="mb-1 font-weight-bold text-caption">Create App</div>
                                        <div class="text-tiny text-medium-emphasis mb-2">
                                            Go to <a href="https://developers.facebook.com/" target="_blank" class="text-decoration-none font-weight-bold text-primary">Meta for Developers</a> and click "My Apps" > "Create App".
                                        </div>
                                        <v-alert density="compact" variant="tonal" color="info" border="start" class="mb-2 text-tiny py-1">
                                            Select <strong>"Business"</strong> as the app type to access Page APIs.
                                        </v-alert>
                                    </v-timeline-item>

                                    <v-timeline-item dot-color="#1877F2" size="x-small">
                                        <div class="mb-1 font-weight-bold text-caption">Add Products</div>
                                        <div class="text-tiny text-medium-emphasis">
                                            Locate <strong>Facebook Login for Business</strong> and click "Set Up".
                                        </div>
                                    </v-timeline-item>

                                    <v-timeline-item dot-color="#1877F2" size="x-small">
                                        <div class="mb-1 font-weight-bold text-caption">Configure OAuth</div>
                                        <div class="text-tiny text-medium-emphasis mb-2">
                                            In the sidebar, go to <strong>Facebook Login > Settings</strong>. Add this Valid OAuth Redirect URI:
                                        </div>
                                        <v-text-field 
                                            :model-value="`${baseUrl}/auth/social/facebook/callback`" 
                                            readonly 
                                            variant="outlined" 
                                            density="compact" 
                                            hide-details
                                            class="text-tiny"
                                            append-inner-icon="mdi-content-copy"
                                            @click:append-inner="copyToClipboard(`${baseUrl}/auth/social/facebook/callback`)"
                                        ></v-text-field>
                                        <div class="text-tiny text-medium-emphasis mt-2">
                                            For Login, ensure this is also added if separate in your provider settings (usually shared).
                                        </div>
                                    </v-timeline-item>

                                    <v-timeline-item dot-color="#1877F2" size="x-small">
                                        <div class="mb-1 font-weight-bold text-caption">Get Credentials</div>
                                        <div class="text-tiny text-medium-emphasis mb-2">
                                            Go to <strong>Settings > Basic</strong> to copy your App ID and App Secret.
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <v-chip size="x-small" variant="tonal" color="grey">email</v-chip>
                                            <v-chip size="x-small" variant="tonal" color="grey">public_profile</v-chip>
                                            <v-chip size="x-small" variant="tonal" color="grey">pages_manage_posts</v-chip>
                                            <v-chip size="x-small" variant="tonal" color="grey">instagram_basic</v-chip>
                                        </div>
                                    </v-timeline-item>
                                </v-timeline>
                            </v-window-item>

                            <v-window-item value="google" class="pa-6">
                                <div class="d-flex align-center mb-6">
                                    <v-icon color="#DB4437" size="x-large" class="mr-3">mdi-google</v-icon>
                                    <div>
                                        <h2 class="text-h6 font-weight-bold">Google / YouTube</h2>
                                        <div class="text-tiny text-medium-emphasis">For YouTube uploads & analytics</div>
                                    </div>
                                </div>
                                <v-timeline density="compact" align="start">
                                    <v-timeline-item dot-color="#DB4437" size="x-small">
                                        <div class="mb-1 font-weight-bold text-caption">Cloud Console</div>
                                        <div class="text-tiny text-medium-emphasis">
                                            Create a project in <a href="https://console.cloud.google.com/" target="_blank" class="text-decoration-none font-weight-bold text-primary">Google Cloud Console</a>.
                                        </div>
                                    </v-timeline-item>
                                    <v-timeline-item dot-color="#DB4437" size="x-small">
                                        <div class="mb-1 font-weight-bold text-caption">Enable APIs</div>
                                        <div class="text-tiny text-medium-emphasis">
                                            Go to <strong>APIs & Services > Library</strong> and enable "YouTube Data API v3".
                                        </div>
                                    </v-timeline-item>
                                    <v-timeline-item dot-color="#DB4437" size="x-small">
                                        <div class="mb-1 font-weight-bold text-caption">Create Credentials</div>
                                        <div class="text-tiny text-medium-emphasis mb-2">
                                            Go to <strong>Credentials > Create Credentials > OAuth Client ID</strong>. Select "Web application".
                                        </div>
                                        <div class="text-tiny font-weight-bold mb-1">Authorized Redirect URI</div>
                                        <v-text-field 
                                            :model-value="`${baseUrl}/auth/social/google/callback`"
                                            readonly variant="outlined" density="compact" hide-details
                                            class="text-tiny"
                                            append-inner-icon="mdi-content-copy"
                                            @click:append-inner="copyToClipboard(`${baseUrl}/auth/social/google/callback`)"
                                        ></v-text-field>
                                    </v-timeline-item>
                                </v-timeline>
                            </v-window-item>
                        </v-window>
                    </v-col>
                </v-row>
            </v-card-text>
        </v-card>
    </v-dialog>

        <v-card elevation="0" border rounded="lg">
             <v-data-table
                :headers="headers"
                :items="apps"
                :loading="loading"
                :search="search"
                hover
                item-value="id"
            >
                <template v-slot:top>
                    <v-toolbar flat density="compact" color="transparent" class="px-2">
                         <v-text-field
                            v-model="search"
                            prepend-inner-icon="mdi-magnify"
                            label="Search Apps"
                            single-line
                            hide-details
                            variant="outlined"
                            density="compact"
                            style="max-width: 300px;"
                        ></v-text-field>
                    </v-toolbar>
                </template>

                <template v-slot:item.provider="{ item }">
                    <div class="d-flex align-center">
                        <v-icon :color="getProviderColor(item.provider)" class="mr-2">{{ getProviderIcon(item.provider) }}</v-icon>
                        <span class="text-capitalize">{{ item.provider }}</span>
                    </div>
                </template>

                <template v-slot:item.client_id="{ item }">
                    <span class="text-caption text-grey">{{ item.client_id }}</span>
                </template>

                 <template v-slot:item.is_active="{ item }">
                    <v-chip
                        :color="item.is_active ? 'success' : 'grey'"
                        size="small"
                        variant="tonal"
                        class="font-weight-bold"
                    >
                        {{ item.is_active ? 'Active' : 'Inactive' }}
                    </v-chip>
                </template>

                <template v-slot:item.actions="{ item }">
                    <div class="d-flex justify-end">
                         <v-btn icon="mdi-pencil" size="small" variant="text" color="primary" @click="openModal(item)" class="mr-1"></v-btn>
                         <v-btn icon="mdi-delete" size="small" variant="text" color="error" @click="confirmDelete(item)"></v-btn>
                    </div>
                </template>
            </v-data-table>
        </v-card>

        <!-- Create/Edit Dialog -->
        <v-dialog v-model="showModal" max-width="600px">
            <v-card rounded="lg">
                <v-card-title class="text-h6 pa-4 bg-grey-lighten-4">
                    {{ isEditing ? 'Edit App Config' : 'Connect New App' }}
                </v-card-title>
                
                <v-card-text class="pt-4">
                    <v-form ref="formRef" @submit.prevent="saveApp">
                        
                        <v-text-field
                            v-model="form.name"
                            label="App Name (Internal)"
                            variant="outlined"
                            density="comfortable"
                            :rules="[v => !!v || 'Name is required']"
                        ></v-text-field>

                        <v-select
                            v-model="form.provider"
                            :items="providers"
                            label="Provider"
                            item-title="name"
                            item-value="id"
                            variant="outlined"
                            density="comfortable"
                            :rules="[v => !!v || 'Provider is required']"
                            :prepend-inner-icon="form.provider ? getProviderIcon(form.provider) : undefined"
                        ></v-select>

                        <v-text-field
                            v-model="form.client_id"
                            label="Client / App ID"
                            variant="outlined"
                            density="comfortable"
                            :rules="[v => !!v || 'Client ID is required']"
                        ></v-text-field>

                        <v-text-field
                            v-model="form.client_secret"
                            label="Client Secret"
                            type="password"
                            variant="outlined"
                            density="comfortable"
                            :rules="[v => !!v || 'Client Secret is required']"
                            hint="Secret is hidden for security"
                            persistent-hint
                        ></v-text-field>

                        <v-switch
                            v-model="form.is_active"
                            color="success"
                            label="Active Status"
                            hide-details
                            class="mt-2"
                        ></v-switch>

                    </v-form>
                </v-card-text>

                <v-divider></v-divider>

                <v-card-actions class="pa-4">
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showModal = false">Cancel</v-btn>
                    <v-btn color="primary" variant="elevated" @click="saveApp" :loading="saving">
                        {{ isEditing ? 'Update App' : 'Connect App' }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Delete Confirmation -->
        <v-dialog v-model="showDeleteModal" max-width="400px">
             <v-card rounded="lg">
                <v-card-title class="text-h6 text-error">Delete App?</v-card-title>
                <v-card-text>
                    Are you sure you want to delete <strong>{{ appToDelete?.name }}</strong>? This will break any existing connections using this app.
                </v-card-text>
                <v-card-actions class="justify-end pa-4">
                    <v-btn variant="text" @click="showDeleteModal = false">Cancel</v-btn>
                    <v-btn color="error" variant="elevated" @click="deleteApp" :loading="deleting">Delete</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
        
        <v-snackbar v-model="toast.show" :color="toast.color" :timeout="3000">
            {{ toast.message }}
        </v-snackbar>
    </div>
</template>

<script setup>
import { ref, onMounted, reactive } from 'vue';
import apiClient from '@/api';

const apps = ref([]);
const loading = ref(true);
const search = ref('');
const showModal = ref(false);
const showGuide = ref(false);
const guideTab = ref('facebook');
const drawer = ref(true);
const showDeleteModal = ref(false);
const isEditing = ref(false);
const saving = ref(false);
const deleting = ref(false);
const appToDelete = ref(null);
const baseUrl = window.location.origin;

const copyToClipboard = (text) => {
    navigator.clipboard.writeText(text).then(() => {
        showToast('Copied to clipboard', 'success');
    }).catch(() => {
        showToast('Failed to copy', 'error');
    });
};

const form = ref({ 
    id: null, 
    name: '', 
    provider: null,
    client_id: '',
    client_secret: '',
    is_active: true
});
const formRef = ref(null);

const toast = reactive({ show: false, message: '', color: 'success' });

const providers = [
    { id: 'facebook', name: 'Facebook' },
    { id: 'instagram', name: 'Instagram' },
    { id: 'google', name: 'Google / YouTube' },
    { id: 'twitter', name: 'X (Twitter)' },
    { id: 'linkedin', name: 'LinkedIn' },
    { id: 'tiktok', name: 'TikTok' },
];

const headers = [
    { title: 'Name', align: 'start', key: 'name' },
    { title: 'Provider', align: 'start', key: 'provider' },
    { title: 'Client ID', align: 'start', key: 'client_id' },
    { title: 'Status', align: 'start', key: 'is_active' },
    { title: 'Actions', align: 'end', key: 'actions', sortable: false },
];

const showToast = (message, color = 'success') => {
    toast.message = message;
    toast.color = color;
    toast.show = true;
};

const getProviderIcon = (provider) => {
    switch (provider) {
        case 'facebook': return 'mdi-facebook';
        case 'instagram': return 'mdi-instagram';
        case 'google': return 'mdi-google';
        case 'youtube': return 'mdi-youtube';
        case 'twitter': return 'mdi-twitter';
        case 'linkedin': return 'mdi-linkedin';
        case 'tiktok': return 'mdi-music-note'; // Or specific icon if available
        default: return 'mdi-application';
    }
};

const getProviderColor = (provider) => {
     switch (provider) {
        case 'facebook': return '#1877F2';
        case 'instagram': return '#E4405F';
        case 'google': return '#DB4437';
        case 'youtube': return '#FF0000';
        case 'twitter': return '#FFFFFF';
        case 'linkedin': return '#0A66C2';
        case 'tiktok': return '#FFFFFF'; 
        default: return 'grey';
    }
};

const fetchApps = async () => {
    loading.value = true;
    try {
        const res = await apiClient.get('/admin/social-apps');
        const data = res.data.data ? res.data.data : res.data;
        apps.value = Array.isArray(data) ? data : [];
    } catch (e) {
        showToast('Failed to fetch social apps', 'error');
        apps.value = [];
    } finally {
        loading.value = false;
    }
};

const openModal = (app = null) => {
    if (app) {
        isEditing.value = true;
        form.value = { ...app };
    } else {
        isEditing.value = false;
        form.value = { 
            id: null, 
            name: '', 
            provider: null,
            client_id: '',
            client_secret: '',
            is_active: true
        };
    }
    showModal.value = true;
};

const saveApp = async () => {
    const { valid } = await formRef.value.validate();
    if (!valid) return;

    saving.value = true;
    try {
        if (isEditing.value) {
            await apiClient.put(`/admin/social-apps/${form.value.id}`, form.value);
            showToast('App updated successfully');
        } else {
            await apiClient.post('/admin/social-apps', form.value);
            showToast('App connected successfully');
        }
        await fetchApps();
        showModal.value = false;
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to save app', 'error');
    } finally {
        saving.value = false;
    }
};

const confirmDelete = (app) => {
    appToDelete.value = app;
    showDeleteModal.value = true;
};

const deleteApp = async () => {
    deleting.value = true;
    try {
        await apiClient.delete(`/admin/social-apps/${appToDelete.value.id}`);
        showToast('App deleted successfully');
        await fetchApps();
        showDeleteModal.value = false;
    } catch (e) {
        showToast('Failed to delete app', 'error');
    } finally {
        deleting.value = false;
    }
};

onMounted(() => {
    fetchApps();
});
</script>

<style scoped>
.text-tiny {
    font-size: 11px !important;
    line-height: 1.4 !important;
}
:deep(.v-timeline-item__body) {
    padding-bottom: 8px !important;
}
</style>
