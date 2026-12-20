<template>
    <div>
        <v-card class="mb-4" elevation="0" rounded="lg">
            <v-card-title class="d-flex align-center py-3 px-4">
                <v-icon color="primary" class="mr-3">mdi-robot</v-icon>
                <div>
                    <span class="text-h5 font-weight-bold">AI Service Configuration</span>
                    <div class="text-subtitle-2 text-grey">Manage providers and API keys</div>
                </div>
                <v-spacer></v-spacer>
                <v-btn color="primary" prepend-icon="mdi-plus" @click="openAddModal">
                    Add Provider
                </v-btn>
            </v-card-title>
        </v-card>

        <!-- Add Provider Modal -->
        <v-dialog v-model="showAddModal" max-width="500">
            <v-card rounded="lg">
                <v-card-title>Add Custom Provider</v-card-title>
                <v-card-text>
                    <p class="text-caption text-grey mb-4">
                        Add any OpenAI-compatible AI provider (e.g., DeepSeek, Perplexity, or LocalHost).
                    </p>
                    <v-text-field
                        v-model="newProvider.name"
                        label="Provider Name (e.g. DeepSeek)"
                        variant="outlined"
                        density="compact"
                    ></v-text-field>
                    <v-text-field
                        v-model="newProvider.base_url"
                        label="Base URL (e.g. https://api.deepseek.com/v1)"
                        placeholder="https://api.openai.com/v1"
                        variant="outlined"
                        density="compact"
                        hint="Must be OpenAI-compatible"
                    ></v-text-field>
                    <v-text-field
                        v-model="newProvider.api_key"
                        label="API Key"
                        variant="outlined"
                        density="compact"
                    ></v-text-field>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showAddModal = false">Cancel</v-btn>
                    <v-btn color="primary" :loading="creating" @click="createCustomProvider">Add Provider</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <div v-if="loading" class="d-flex justify-center py-12">
            <v-progress-circular indeterminate color="primary" size="64"></v-progress-circular>
        </div>

        <v-row v-else>
            <v-col v-for="provider in providers" :key="provider.key" cols="12" md="4">
                <v-card 
                    :elevation="isActive(provider.key) ? 4 : 1"
                    :border="isActive(provider.key)" 
                    :color="isActive(provider.key) ? 'undefined' : 'grey-lighten-5'"
                    class="h-100 transition-swing"
                    :class="{ 'border-primary': isActive(provider.key) }"
                >
                    <div class="d-flex flex-column h-100 p-4">
                        <!-- Header -->
                        <div class="d-flex align-center mb-4 px-4 pt-4">
                            <v-avatar :color="isActive(provider.key) ? 'primary' : 'grey-lighten-2'" size="48" class="mr-3">
                                <v-icon color="white">{{ provider.icon }}</v-icon>
                            </v-avatar>
                            <div>
                                <div class="text-h6 font-weight-bold">{{ provider.name }}</div>
                                <div v-if="isActive(provider.key)" class="text-caption text-primary font-weight-bold">ACTIVE</div>
                            </div>
                        </div>

                        <v-card-text class="flex-grow-1">
                            <div class="d-flex justify-space-between align-start mb-4">
                                <p class="text-body-2 text-grey-darken-1">{{ provider.description }}</p>
                                <v-btn 
                                    v-if="provider.is_custom" 
                                    icon="mdi-delete" 
                                    size="small" 
                                    variant="text" 
                                    color="error" 
                                    @click="deleteProvider(provider.key)"
                                ></v-btn>
                            </div>

                            <v-text-field
                                v-if="provider.is_custom"
                                v-model="forms[provider.key].base_url"
                                label="Base URL"
                                variant="outlined"
                                density="compact"
                                class="mb-2"
                                persistent-placeholder
                                :placeholder="configurations[provider.key]?.base_url"
                                hide-details="auto"
                            ></v-text-field>

                            <!-- API Key Input -->
                            <v-text-field
                                v-model="forms[provider.key].api_key"
                                :label="hasKey(provider.key) ? 'API Key (Hidden)' : 'Enter API Key'"
                                :type="showKey[provider.key] ? 'text' : 'password'"
                                variant="outlined"
                                density="compact"
                                prepend-inner-icon="mdi-key"
                                :append-inner-icon="showKey[provider.key] ? 'mdi-eye-off' : 'mdi-eye'"
                                @click:append-inner="toggleKeyVisibility(provider.key)"
                                hide-details="auto"
                                class="mb-4"
                            ></v-text-field>

                            <!-- Model Selection -->
                            <div class="d-flex align-center mb-1">
                                <span class="text-caption font-weight-bold text-uppercase text-grey">Selected Model</span>
                                <v-spacer></v-spacer>
                                <v-btn 
                                    variant="text" 
                                    size="x-small" 
                                    color="primary" 
                                    prepend-icon="mdi-refresh"
                                    :loading="modelsLoading[provider.key]"
                                    :disabled="!forms[provider.key].api_key && !hasKey(provider.key)"
                                    @click="refreshModels(provider.key)"
                                >
                                    Refresh
                                </v-btn>
                            </div>
                            <v-select
                                v-model="forms[provider.key].selected_model"
                                :items="getModels(provider.key)"
                                label="Select Model"
                                variant="outlined"
                                density="compact"
                                prepend-inner-icon="mdi-cube-outline"
                                hide-details
                            ></v-select>
                        </v-card-text>

                        <v-divider></v-divider>

                        <v-card-actions class="d-flex align-center px-4 py-3">
                            <v-switch
                                :model-value="isActive(provider.key)"
                                @update:model-value="val => toggleProvider(provider.key, val)"
                                color="primary"
                                label="Enabled"
                                hide-details
                                inset
                                density="compact"
                                :loading="toggling === provider.key"
                                :disabled="!!toggling"
                            ></v-switch>
                            
                            <v-spacer></v-spacer>
                            
                            <v-btn
                                color="success"
                                variant="text"
                                :loading="testing[provider.key]"
                                @click="testConnection(provider.key)"
                                class="mr-2"
                                :disabled="!forms[provider.key].api_key && !hasKey(provider.key)"
                            >
                                Test
                            </v-btn>
                            <v-btn
                                color="primary"
                                variant="flat"
                                :loading="saving[provider.key]"
                                @click="saveconfig(provider.key)"
                            >
                                Save
                            </v-btn>
                        </v-card-actions>
                    </div>
                </v-card>
            </v-col>
        </v-row>

        <v-snackbar v-model="toast.show" :color="toast.color" :timeout="3000">
            {{ toast.message }}
        </v-snackbar>
    </div>
</template>

<script setup>
import { ref, onMounted, reactive } from 'vue';
import apiClient from '@/api';

const loading = ref(true);
const toggling = ref(null); 
const saving = reactive({});
const testing = reactive({});
const modelsLoading = reactive({});
const showKey = reactive({});

const configurations = ref({});
const availableModels = ref({});

const forms = reactive({
    gemini: { api_key: '', selected_model: '' },
    openai: { api_key: '', selected_model: '' },
    openrouter: { api_key: '', selected_model: '' }
});

const providers = ref([
    { key: 'gemini', name: 'Google Gemini', description: 'Multimodal AI by Google.', icon: 'mdi-google', is_custom: false },
    { key: 'openai', name: 'OpenAI', description: 'GPT-4 and GPT-3.5 Turbo.', icon: 'mdi-robot', is_custom: false },
    { key: 'openrouter', name: 'OpenRouter', description: 'Unified interface for various models.', icon: 'mdi-router-wireless', is_custom: false }
]);

const showAddModal = ref(false);
const newProvider = reactive({
    name: '',
    key: '',
    base_url: '',
    api_key: ''
});
const creating = ref(false);

const openAddModal = () => {
    newProvider.name = '';
    newProvider.key = '';
    newProvider.base_url = '';
    newProvider.api_key = '';
    showAddModal.value = true;
};

const createCustomProvider = async () => {
    if (!newProvider.name) return;
    
    // Auto-generate key from name
    const key = newProvider.name.toLowerCase().replace(/[^a-z0-9]/g, '_');
    
    creating.value = true;
    try {
        await apiClient.post('/admin/ai-settings', {
            provider: key,
            display_name: newProvider.name,
            base_url: newProvider.base_url,
            is_custom: true,
            api_key: newProvider.api_key
        });
        
        await fetchSettings();
        showAddModal.value = false;
        showToast('Custom provider added successfully');
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to add provider', 'error');
    } finally {
        creating.value = false;
    }
};

const deleteProvider = async (provider) => {
    if (!confirm('Are you sure you want to remove this provider?')) return;
    
    saving[provider] = true;
    try {
        await apiClient.delete(`/admin/ai-settings/${provider}`);
        await fetchSettings();
        showToast('Provider removed');
    } catch (e) {
        showToast('Failed to remove provider', 'error');
    } finally {
        saving[provider] = false;
    }
};

const toast = reactive({ show: false, message: '', color: 'success' });

const showToast = (message, color = 'success') => {
    toast.message = message;
    toast.color = color;
    toast.show = true;
};

const isActive = (key) => configurations.value[key]?.is_active == true;

const hasKey = (key) => !!configurations.value[key]?.api_key;

const getModels = (key) => availableModels.value[key] || [];

const toggleKeyVisibility = (key) => {
    showKey[key] = !showKey[key];
};

onMounted(async () => {
    await fetchSettings();
});

const fetchSettings = async () => {
    loading.value = true;
    try {
        const res = await apiClient.get('/admin/ai-settings');
        if (res.data.success) {
            configurations.value = res.data.configurations;
            availableModels.value = res.data.availableModels;
            
            // Rebuild providers list
            const defaultKeys = ['gemini', 'openai', 'openrouter'];
            const merged = [
                { key: 'gemini', name: 'Google Gemini', description: 'Multimodal AI by Google.', icon: 'mdi-google', is_custom: false },
                { key: 'openai', name: 'OpenAI', description: 'GPT-4 and GPT-3.5 Turbo.', icon: 'mdi-robot', is_custom: false },
                { key: 'openrouter', name: 'OpenRouter', description: 'Unified interface for various models.', icon: 'mdi-router-wireless', is_custom: false }
            ];

            Object.keys(res.data.configurations).forEach(key => {
                const config = res.data.configurations[key];
                
                // If it's a custom provider not in defaults
                if (config.is_custom && !defaultKeys.includes(key)) {
                    // Check if already in merged (avoid dupes on re-fetch)
                    if (!merged.find(p => p.key === key)) {
                        merged.push({
                            key: config.provider,
                            name: config.display_name || config.provider,
                            description: config.base_url ? `Custom Endpoint: ${config.base_url}` : 'Custom AI Provider',
                            icon: 'mdi-server-network',
                            is_custom: true
                        });
                    }
                }

                // Initialize form state if new
                if (!forms[key]) {
                    forms[key] = { api_key: '', selected_model: config.selected_model || '' };
                } else {
                    forms[key].selected_model = config.selected_model || '';
                }
            });
            
            providers.value = merged;
        }
    } catch (e) {
        showToast('Failed to load settings', 'error');
    } finally {
        loading.value = false;
    }
};

const toggleProvider = async (provider, checked) => {
    if (!checked && isActive(provider)) return; // Don't allow disabling the only active one manually (Backend handles switch)
    
    toggling.value = provider;
    try {
        await apiClient.post('/admin/ai-settings/toggle', {
            provider,
            is_active: checked
        });
        await fetchSettings(); 
        showToast(`${providers.find(p => p.key === provider).name} is now active`);
    } catch (e) {
        showToast('Failed to update status', 'error');
    } finally {
        toggling.value = null;
    }
};

const saveconfig = async (provider) => {
    saving[provider] = true;
    try {
        const payload = {
            provider,
            selected_model: forms[provider].selected_model,
            api_key: forms[provider].api_key || undefined,
            base_url: forms[provider].base_url || undefined
        };
        
        await apiClient.post('/admin/ai-settings', payload);
        await fetchSettings();
        forms[provider].api_key = ''; 
        showToast('Settings saved successfully');
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to save settings', 'error');
    } finally {
        saving[provider] = false;
    }
};

const refreshModels = async (provider) => {
    modelsLoading[provider] = true;
    try {
        const payload = {
            provider,
            api_key: forms[provider].api_key || undefined
        };
        const res = await apiClient.post('/admin/ai-settings/fetch-models', payload);
        if (res.data.success) {
            availableModels.value[provider] = res.data.models;
            if (!forms[provider].selected_model && res.data.models.length > 0) {
                forms[provider].selected_model = res.data.models[0];
            }
            showToast('Models list refreshed');
        } else {
            showToast(res.data.error, 'error');
        }
    } catch (e) {
        showToast('Network error fetching models', 'error');
    } finally {
        modelsLoading[provider] = false;
    }
};

const testConnection = async (provider) => {
    testing[provider] = true;
    try {
        const payload = {
            provider,
            api_key: forms[provider].api_key || undefined
        };
        const res = await apiClient.post('/admin/ai-settings/test', payload);
        if (res.data.success) {
            showToast(res.data.message);
        } else {
            showToast(res.data.error, 'error');
        }
    } catch (e) {
        showToast('Connection test failed', 'error');
    } finally {
        testing[provider] = false;
    }
};
</script>

<style scoped>
.transition-swing {
    transition: all 0.3s ease-in-out;
}
.border-primary {
    border-color: rgb(var(--v-theme-primary)) !important;
    border-width: 2px !important;
}
</style>
