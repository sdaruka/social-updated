<template>
    <div>
        <v-card class="mb-4" elevation="0" rounded="lg">
            <v-card-title class="d-flex align-center py-3 px-4">
                <v-icon color="primary" class="mr-3">mdi-badge-account-horizontal</v-icon>
                <span class="text-h5 font-weight-bold">Manage Plans</span>
                <v-spacer></v-spacer>
                <v-btn color="primary" prepend-icon="mdi-plus" elevation="1" @click="openModal()">
                    Create Plan
                </v-btn>
            </v-card-title>
        </v-card>

        <v-card elevation="0" border rounded="lg">
             <v-data-table
                :headers="headers"
                :items="plans"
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
                            label="Search Plans"
                            single-line
                            hide-details
                            variant="outlined"
                            density="compact"
                            style="max-width: 300px;"
                        ></v-text-field>
                    </v-toolbar>
                </template>

                <template v-slot:item.price="{ item }">
                    <span class="font-weight-bold text-success">${{ Number(item.price).toFixed(2) }}</span>
                </template>

                <template v-slot:item.is_active="{ item }">
                    <v-switch
                        :model-value="!!item.is_active"
                        color="success"
                        density="compact"
                        hide-details
                        inset
                        @update:model-value="togglePlanStatus(item)"
                        :loading="item.loading"
                    ></v-switch>
                </template>

                <template v-slot:item.duration_in_days="{ item }">
                    <v-chip size="small" variant="tonal">{{ item.duration_in_days }} Days</v-chip>
                </template>

                 <template v-slot:item.features="{ item }">
                    <div v-if="item.features && item.features.length">
                        <v-chip v-for="(feat, i) in item.features.slice(0, 2)" :key="i" size="x-small" class="mr-1 mb-1">
                            {{ feat.length > 20 ? feat.substring(0, 20) + '...' : feat }}
                        </v-chip>
                        <span v-if="item.features.length > 2" class="text-caption text-grey">+{{ item.features.length - 2 }} more</span>
                    </div>
                </template>

                <template v-slot:item.actions="{ item }">
                    <div class="d-flex justify-end">
                         <v-btn icon="mdi-eye" size="small" variant="text" color="info" @click="openViewModal(item)" class="mr-1"></v-btn>
                         <v-btn icon="mdi-pencil" size="small" variant="text" color="primary" @click="openModal(item)" class="mr-1"></v-btn>
                         <v-btn icon="mdi-delete" size="small" variant="text" color="error" @click="confirmDelete(item)"></v-btn>
                    </div>
                </template>
            </v-data-table>
        </v-card>

        <!-- Create/Edit Dialog -->
        <v-dialog v-model="showModal" max-width="600px">
            <v-card rounded="lg">
                <v-card-title class="text-h6 pa-4 bg-surface">
                    <v-btn> 
                        <v-icon class="mr-2 text-primary" start>{{ isEditing ? 'mdi-badge-account-horizontal' : 'mdi-badge-account-horizontal' }}</v-icon>
                        {{ isEditing ? 'Edit Plan' : 'Create New Plan' }}
                    </v-btn> 
                </v-card-title>
                
                <v-card-text class="pt-4">
                    <v-form ref="formRef" @submit.prevent="savePlan">
                        <v-row>
                            <v-col cols="12" sm="8">
                                <v-text-field
                                    v-model="form.name"
                                    label="Plan Name"
                                    variant="outlined"
                                    density="comfortable"
                                    :rules="[v => !!v || 'Name is required']"
                                ></v-text-field>
                            </v-col>
                            <v-col cols="12" sm="4">
                                <v-text-field
                                    v-model="form.price"
                                    label="Price ($)"
                                    type="number"
                                    step="0.01"
                                    variant="outlined"
                                    density="comfortable"
                                    :rules="[v => !!v || 'Price is required']"
                                ></v-text-field>
                            </v-col>
                        </v-row>
                        
                        <v-row>
                            <v-col cols="12" sm="6">
                                <v-text-field
                                    v-model="form.duration_in_days"
                                    label="Duration (Days)"
                                    type="number"
                                    variant="outlined"
                                    density="comfortable"
                                    :rules="[v => !!v || 'Duration is required']"
                                ></v-text-field>
                            </v-col>
                            <v-col cols="12" sm="6">
                                <v-switch
                                    v-model="form.is_active"
                                    color="success"
                                    label="Active & Visible"
                                    hide-details
                                    inset
                                ></v-switch>
                            </v-col>
                        </v-row>

                        <label class="text-subtitle-2 font-weight-bold mb-2 d-block">Plan Limits (-1 for Unlimited)</label>
                        <v-row dense>
                             <v-col cols="6" sm="4">
                                <v-text-field v-model="form.limits.social_accounts" label="Social Accounts" type="number" density="compact" variant="outlined"></v-text-field>
                             </v-col>
                             <v-col cols="6" sm="4">
                                <v-text-field v-model="form.limits.posts_per_month" label="Posts / Month" type="number" density="compact" variant="outlined"></v-text-field>
                             </v-col>
                             <v-col cols="6" sm="4">
                                <v-text-field v-model="form.limits.media_storage_mb" label="Storage (MB)" type="number" density="compact" variant="outlined"></v-text-field>
                             </v-col>
                             <v-col cols="6" sm="4">
                                <v-text-field v-model="form.limits.ai_requests_per_day" label="AI Req / Day" type="number" density="compact" variant="outlined"></v-text-field>
                             </v-col>
                             <v-col cols="6" sm="4">
                                <v-text-field v-model="form.limits.team_members" label="Team Members" type="number" density="compact" variant="outlined"></v-text-field>
                             </v-col>
                             <v-col cols="6" sm="4">
                                <v-text-field v-model="form.limits.analytics_retention_days" label="Analytics (Days)" type="number" density="compact" variant="outlined"></v-text-field>
                             </v-col>
                        </v-row>
                        
                        <v-textarea
                            v-model="form.description"
                            label="Description"
                            variant="outlined"
                            density="comfortable"
                            rows="2"
                        ></v-textarea>

                        <div class="mb-2">
                            <label class="text-caption font-weight-bold text-grey">Features</label>
                            <div v-for="(feature, index) in form.features" :key="index" class="d-flex align-center mb-2">
                                <v-text-field
                                    v-model="form.features[index]"
                                    density="compact"
                                    variant="outlined"
                                    hide-details
                                    class="mr-2"
                                ></v-text-field>
                                <v-btn icon="mdi-close" size="small" variant="text" color="grey" @click="removeFeature(index)"></v-btn>
                            </div>
                            <v-btn size="small" variant="tonal" color="primary" prepend-icon="mdi-plus" @click="addFeature">Add Feature</v-btn>
                        </div>

                    </v-form>
                </v-card-text>

                <v-divider></v-divider>

                <v-card-actions class="pa-4">
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showModal = false">Cancel</v-btn>
                    <v-btn color="primary" variant="elevated" @click="savePlan" :loading="saving">
                        {{ isEditing ? 'Update Plan' : 'Create Plan' }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- View Plan Dialog -->
        <v-dialog v-model="showViewModal" max-width="600px">
            <v-card rounded="lg">
                <v-card-title class="text-h6 pa-4 bg-darken-4">
                    <v-icon class="mr-2 text-info" start>mdi-eye</v-icon>
                    Plan Details
                </v-card-title>
                <v-card-text class="pt-4" v-if="selectedPlan">
                    <div class="d-flex justify-space-between align-center mb-4">
                        <span class="text-h5 font-weight-bold">{{ selectedPlan.name }}</span>
                        <v-chip color="success" class="font-weight-bold">${{ Number(selectedPlan.price).toFixed(2) }}</v-chip>
                    </div>
                    <p class="text-body-2 text-grey mb-4">{{ selectedPlan.description || 'No description provided.' }}</p>
                    
                    <v-divider class="mb-4"></v-divider>
                    
                    <div class="text-subtitle-2 font-weight-bold mb-2">Duration</div>
                    <div class="mb-4">
                        <v-icon size="small" class="mr-1">mdi-clock-outline</v-icon>
                        {{ selectedPlan.duration_in_days }} Days
                    </div>

                    <div class="text-subtitle-2 font-weight-bold mb-2">Limits</div>
                    <v-row dense class="mb-4">
                        <v-col cols="6" v-for="(limit, key) in selectedPlan.limits" :key="key">
                            <v-card variant="tonal" class="pa-2">
                                <div class="text-caption text-uppercase text-grey">{{ formatLimitName(key) }}</div>
                                <div class="font-weight-bold">{{ limit === -1 ? 'Unlimited' : limit }}</div>
                            </v-card>
                        </v-col>
                        <v-col cols="6" v-if="!selectedPlan.limits || Object.keys(selectedPlan.limits).length === 0">
                             <span class="text-grey text-caption">No specific limits set.</span>
                        </v-col>
                    </v-row>

                    <div class="text-subtitle-2 font-weight-bold mb-2">Features</div>
                    <v-chip-group v-if="selectedPlan.features && selectedPlan.features.length">
                        <v-chip v-for="(feat, i) in selectedPlan.features" :key="i" size="small" color="primary" variant="outlined">
                            {{ feat }}
                        </v-chip>
                    </v-chip-group>
                    <div v-else class="text-grey text-caption">No features listed.</div>

                </v-card-text>
                <v-card-actions class="pa-4">
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showViewModal = false">Close</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Delete Confirmation -->
        <v-dialog v-model="showDeleteModal" max-width="400px">
             <v-card rounded="lg">
                <v-card-title class="text-h6 text-error">Delete Plan?</v-card-title>
                <v-card-text>
                    Are you sure you want to delete the plan <strong>{{ planToDelete?.name }}</strong>? This action cannot be undone.
                </v-card-text>
                <v-card-actions class="justify-end pa-4">
                    <v-btn variant="text" @click="showDeleteModal = false">Cancel</v-btn>
                    <v-btn color="error" variant="elevated" @click="deletePlan" :loading="deleting">Delete</v-btn>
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

const plans = ref([]);
const loading = ref(true);
const search = ref('');
const showModal = ref(false);
const showViewModal = ref(false);
const showDeleteModal = ref(false);
const isEditing = ref(false);
const saving = ref(false);
const deleting = ref(false);
const planToDelete = ref(null);
const selectedPlan = ref(null);

const formatLimitName = (key) => {
    return key.split('_').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ');
};

const openViewModal = (plan) => {
    selectedPlan.value = plan;
    showViewModal.value = true;
};

const form = ref({ 
    id: null, 
    name: '', 
    price: 0, 
    duration_in_days: 30, 
    is_active: true,
    description: '', 
    features: [],
    limits: {
        social_accounts: 0,
        posts_per_month: 0,
        media_storage_mb: 0,
        ai_requests_per_day: 0,
        team_members: 0,
        analytics_retention_days: 0
    }
});
const formRef = ref(null);

const toast = reactive({ show: false, message: '', color: 'success' });

const headers = [
    { title: 'Name', align: 'start', key: 'name' },
    { title: 'Price', align: 'start', key: 'price' },
    { title: 'Duration', align: 'start', key: 'duration_in_days' },
    { title: 'Status', align: 'center', key: 'is_active', sortable: false },
    { title: 'Features', align: 'start', key: 'features', sortable: false },
    { title: 'Actions', align: 'end', key: 'actions', sortable: false },
];

const showToast = (message, color = 'success') => {
    toast.message = message;
    toast.color = color;
    toast.show = true;
};

const togglePlanStatus = async (plan) => {
    plan.loading = true;
    try {
        const newValue = !plan.is_active;
        await apiClient.put(`/admin/plans/${plan.id}`, { 
            ...plan, 
            is_active: newValue 
        });
        plan.is_active = newValue;
        showToast(`Plan ${newValue ? 'activated' : 'deactivated'} successfully`);
    } catch (e) {
        showToast('Failed to update plan status', 'error');
    } finally {
        plan.loading = false;
    }
};

const fetchPlans = async () => {
    loading.value = true;
    try {
        const res = await apiClient.get('/admin/plans');
        // Check if response is array or wrapped
        const data = res.data.data ? res.data.data : res.data;
        plans.value = Array.isArray(data) ? data : [];
    } catch (e) {
        showToast('Failed to fetch plans', 'error');
        plans.value = [];
    } finally {
        loading.value = false;
    }
};

const openModal = (plan = null) => {
    if (plan) {
        isEditing.value = true;
        form.value = { 
            ...plan, 
            features: plan.features ? [...plan.features] : [], // Clone array
            limits: plan.limits ? { ...plan.limits } : { // Clone limits or default
                social_accounts: 0,
                posts_per_month: 0,
                media_storage_mb: 0,
                ai_requests_per_day: 0,
                team_members: 0,
                analytics_retention_days: 30
            }
        };
    } else {
        isEditing.value = false;
        form.value = { 
            id: null, 
            name: '', 
            price: 0, 
            duration_in_days: 30, 
            is_active: true,
            description: '', 
            features: [''],
            limits: {
                social_accounts: 5,
                posts_per_month: 20,
                media_storage_mb: 100,
                ai_requests_per_day: 5,
                team_members: 1,
                analytics_retention_days: 30
            }
        };
    }
    showModal.value = true;
};

const addFeature = () => {
    if (!form.value.features) form.value.features = [];
    form.value.features.push('');
};

const removeFeature = (index) => {
    form.value.features.splice(index, 1);
};

const savePlan = async () => {
    const { valid } = await formRef.value.validate();
    if (!valid) return;

    // Filter empty features
    const payload = { ...form.value };
    if (payload.features) {
        payload.features = payload.features.filter(f => f.trim() !== '');
    }

    saving.value = true;
    try {
        if (isEditing.value) {
            await apiClient.put(`/admin/plans/${form.value.id}`, payload);
            showToast('Plan updated successfully');
        } else {
            await apiClient.post('/admin/plans', payload);
            showToast('Plan created successfully');
        }
        await fetchPlans();
        showModal.value = false;
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to save plan', 'error');
    } finally {
        saving.value = false;
    }
};

const confirmDelete = (plan) => {
    planToDelete.value = plan;
    showDeleteModal.value = true;
};

const deletePlan = async () => {
    deleting.value = true;
    try {
        await apiClient.delete(`/admin/plans/${planToDelete.value.id}`);
        showToast('Plan deleted successfully');
        await fetchPlans();
        showDeleteModal.value = false;
    } catch (e) {
        showToast('Failed to delete plan', 'error');
    } finally {
        deleting.value = false;
    }
};

onMounted(() => {
    fetchPlans();
});
</script>
