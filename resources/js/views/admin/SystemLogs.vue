<template>
    <div>
        <v-card class="mb-4" elevation="0" rounded="lg">
            <v-card-title class="d-flex align-center py-3 px-4">
                <v-icon color="primary" class="mr-3">mdi-text-box-search-outline</v-icon>
                <div>
                    <span class="text-h5 font-weight-bold">System Logs</span>
                    <div class="text-subtitle-2 text-grey">Monitor application events and errors</div>
                </div>
                <v-spacer></v-spacer>
                <div class="d-flex align-center" style="gap: 12px">
                    <v-select
                        v-model="selectedFile"
                        :items="files"
                        item-title="title"
                        item-value="value"
                        label="Log File"
                        density="compact"
                        variant="outlined"
                        hide-details
                        style="width: 250px"
                        bg-color="surface"
                        @update:model-value="fetchLogs(1)"
                    ></v-select>
                    <v-btn
                        color="error"
                        variant="outlined"
                        prepend-icon="mdi-delete"
                        @click="clearLog"
                        :loading="clearing"
                    >
                        Clear
                    </v-btn>
                </div>
            </v-card-title>
        </v-card>

        <v-card elevation="0" rounded="lg" class="mb-4">
             <div class="px-4 py-3 border-b d-flex gap-2 bg-grey-lighten-5 overflow-x-auto">
                <span class="text-caption font-weight-bold align-self-center mr-2 text-uppercase">Filter:</span>
                <v-chip
                    v-for="level in levels"
                    :key="level"
                    :color="currentLevel === level ? getColor(level) : undefined"
                    :variant="currentLevel === level ? 'flat' : 'outlined'"
                    size="small"
                    class="mr-2 cursor-pointer"
                    @click="filterBy(level)"
                >
                    {{ level.toUpperCase() }}
                </v-chip>
                <v-chip
                    :variant="!currentLevel ? 'flat' : 'outlined'"
                    color="grey-darken-3"
                    size="small"
                    @click="filterBy('')"
                >
                    ALL
                </v-chip>
            </div>
            
            <div v-if="loading" class="d-flex justify-center py-12">
                <v-progress-circular indeterminate color="primary"></v-progress-circular>
            </div>

            <v-table v-else hover>
                <thead>
                    <tr>
                        <th class="text-uppercase text-caption font-weight-bold text-grey" style="width: 180px">Timestamp</th>
                        <th class="text-uppercase text-caption font-weight-bold text-grey" style="width: 100px">Level</th>
                        <th class="text-uppercase text-caption font-weight-bold text-grey">Message</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(log, i) in logs" :key="i">
                        <td class="text-caption font-weight-medium">
                           {{ log.timestamp }}
                           <div class="text-grey-lighten-1" style="font-size: 10px">{{ log.env }}</div>
                        </td>
                        <td>
                            <v-chip :color="getColor(log.level)" size="x-small" label class="font-weight-bold">
                                {{ log.level.toUpperCase() }}
                            </v-chip>
                        </td>
                        <td class="py-3">
                            <div class="text-body-2 font-mono text-break bg-grey-lighten-4 pa-2 rounded mb-1" style="font-family: monospace; font-size: 0.85rem">
                                {{ log.message.substring(0, 300) }}...
                            </div>
                            <v-expansion-panels v-if="log.message.length > 300" variant="popout" class="mt-1">
                                <v-expansion-panel elevation="0" bg-color="transparent">
                                    <v-expansion-panel-title class="pa-0 min-h-0 text-primary text-caption" hide-actions>
                                        View Full Trace
                                    </v-expansion-panel-title>
                                    <v-expansion-panel-text>
                                        <pre class="bg-grey-darken-4 text-grey-lighten-3 pa-3 rounded text-caption overflow-auto" style="max-height: 300px">{{ log.message }}</pre>
                                    </v-expansion-panel-text>
                                </v-expansion-panel>
                            </v-expansion-panels>
                        </td>
                    </tr>
                    <tr v-if="logs.length === 0">
                        <td colspan="3" class="text-center py-12 text-grey">
                            <v-icon size="48" color="grey-lighten-2" class="mb-2">mdi-text-box-remove-outline</v-icon>
                            <div class="text-body-1">No logs found</div>
                            <div class="text-caption">Try switching files or filters</div>
                        </td>
                    </tr>
                </tbody>
            </v-table>
             <v-pagination
                v-if="pagination.last_page > 1"
                v-model="pagination.current_page"
                :length="pagination.last_page"
                @update:model-value="fetchLogs"
                density="comfortable"
                class="my-4"
            ></v-pagination>
        </v-card>

        <v-snackbar v-model="toast.show" :color="toast.color">{{ toast.message }}</v-snackbar>
    </div>
</template>

<script setup>
import { ref, onMounted, reactive } from 'vue';
import apiClient from '@/api';

const loading = ref(false);
const clearing = ref(false);
const logs = ref([]);
const files = ref([]);
const selectedFile = ref('');
const currentLevel = ref('');
const pagination = reactive({
    current_page: 1,
    last_page: 1,
    total: 0
});

const levels = ['error', 'warning', 'info', 'debug'];

const toast = reactive({ show: false, message: '', color: 'success' });
const showToast = (msg, color = 'success') => {
    toast.message = msg;
    toast.color = color;
    toast.show = true;
};

const getColor = (level) => {
    const map = {
        emergency: 'red-darken-4',
        alert: 'red-darken-3',
        critical: 'red-darken-2',
        error: 'red',
        warning: 'orange-darken-2',
        notice: 'blue',
        info: 'info',
        debug: 'grey'
    };
    return map[level] || 'grey';
};

const fetchLogs = async (page = 1) => {
    loading.value = true;
    try {
        const params = {
            page,
            log_file: selectedFile.value || undefined, // Send undefined if empty to verify backend default
            level: currentLevel.value
        };
        
        const res = await apiClient.get('/admin/logs', { params });

        if (res.data.success) {
            logs.value = res.data.logs.data;
            
            // Map files to objects for safer Vuetify binding
            files.value = res.data.files.map(f => ({ title: f, value: f }));
            
            // Only update selectedFile if empty (initial load)
            if (!selectedFile.value && res.data.current_file) {
                selectedFile.value = res.data.current_file;
            }
            
            pagination.current_page = res.data.logs.current_page;
            pagination.last_page = res.data.logs.last_page;
            pagination.total = res.data.logs.total;
        } else {
             showToast('Failed to load logs: ' + (res.data.error || 'Unknown error'), 'error');
        }
    } catch (e) {
        console.error('Log Fetch Error:', e);
        showToast('Failed to load logs', 'error');
    } finally {
        loading.value = false;
    }
};

const filterBy = (level) => {
    currentLevel.value = level;
    fetchLogs(1);
};

const clearLog = async () => {
    if (!confirm(`Are you sure you want to clear ${selectedFile.value}?`)) return;
    
    clearing.value = true;
    try {
        await apiClient.delete('/admin/logs', { params: { log_file: selectedFile.value } });
        fetchLogs(1);
        showToast('Log cleared successfully');
    } catch (e) {
        showToast('Failed to clear log', 'error');
    } finally {
        clearing.value = false;
    }
};

onMounted(() => {
    fetchLogs();
});
</script>

<style scoped>
.font-mono {
    font-family: 'Consolas', 'Monaco', monospace !important;
}
</style>
