<template>
    <div>
        <v-card class="mb-4" elevation="0" rounded="lg">
            <v-card-title class="d-flex align-center py-3 px-4">
                <v-icon color="primary" class="mr-3">mdi-account-group</v-icon>
                <span class="text-h5 font-weight-bold">Manage Users</span>
                <v-spacer></v-spacer>
                <v-btn
                    color="primary"
                    prepend-icon="mdi-account-plus"
                    variant="elevated"
                    base-color="primary"
                    rounded="lg"
                    @click="openAddModal"
                >
                    Add User
                </v-btn>
            </v-card-title>
        </v-card>

        <v-card elevation="0" border rounded="lg">
             <v-data-table-server
                v-model:items-per-page="itemsPerPage"
                :headers="headers"
                :items="users"
                :items-length="totalUsers"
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
                            label="Search by Name or Email"
                            single-line
                            hide-details
                            variant="outlined"
                            density="compact"
                            style="max-width: 300px;"
                            @update:model-value="loadItems({ page: 1, itemsPerPage, sortBy: [] })" 
                        ></v-text-field>
                    </v-toolbar>
                </template>

                <template v-slot:item.name="{ item }">
                    <div v-if="item" class="d-flex align-center py-2">
                        <v-avatar color="primary" size="36" class="mr-3">
                            <span class="text-white font-weight-bold">{{ (item.name || '').charAt(0).toUpperCase() }}</span>
                        </v-avatar>
                        <div>
                            <div class="font-weight-bold text-body-2">{{ item.name }}</div>
                            <div class="text-caption text-grey">{{ item.email }}</div>
                        </div>
                    </div>
                </template>

                <template v-slot:item.role="{ item }">
                    <v-chip
                        v-if="item"
                        :color="item.role === 'admin' ? 'error' : 'primary'"
                        size="small"
                        variant="tonal"
                        class="font-weight-bold"
                    >
                        {{ (item.role || '').toUpperCase() }}
                    </v-chip>
                </template>

                <template v-slot:item.plan_id="{ item }">
                    <v-chip
                        v-if="item?.plan"
                        color="success"
                        size="small"
                        variant="tonal"
                        class="font-weight-medium"
                    >
                        {{ item.plan.name }}
                    </v-chip>
                    <span v-else class="text-caption text-grey">Free</span>
                </template>

                <template v-slot:item.created_at="{ item }">
                    <span v-if="item" class="text-body-2">{{ new Date(item.created_at).toLocaleDateString() }}</span>
                </template>

                <template v-slot:item.actions="{ item }">
                    <div v-if="item" class="d-flex justify-end">
                         <v-btn 
                            icon="mdi-pencil" 
                            size="small" 
                            variant="text" 
                            color="primary" 
                            class="mr-1"
                            @click="openEditModal(item)"
                            v-tooltip:top="'Edit User'"
                         ></v-btn>
                         
                         <v-btn 
                            icon="mdi-eye" 
                            size="small" 
                            variant="text" 
                            color="info" 
                            class="mr-1"
                            @click="impersonateUser(item)"
                            v-tooltip:top="'Login as User'"
                         ></v-btn>
                         
                         <v-btn 
                            icon="mdi-delete" 
                            size="small" 
                            variant="text" 
                            color="error" 
                            @click="confirmDelete(item)" 
                            :disabled="item.id === currentUserId"
                            v-tooltip:top="'Delete User'"
                         ></v-btn>
                    </div>
                </template>
            </v-data-table-server>
        </v-card>

    <v-dialog v-model="showFormModal" max-width="600px" persistent>
        <v-card rounded="lg">
            <v-card-title class="text-h6 px-6 pt-4">
                <v-icon :icon="isEditing ? 'mdi-account-edit' : 'mdi-account-plus'" class="mr-2"></v-icon>
                {{ isEditing ? 'Edit User' : 'Add New User' }}
            </v-card-title>
            <v-card-text class="pa-6">
                <v-form ref="userForm" v-model="formValid">
                    <v-row dense>
                        <v-col cols="12">
                            <v-text-field
                                v-model="formData.name"
                                label="Full Name"
                                variant="outlined"
                                :rules="[v => !!v || 'Name is required']"
                                prepend-inner-icon="mdi-account"
                            ></v-text-field>
                        </v-col>
                        
                        <v-col cols="12">
                            <v-text-field
                                v-model="formData.email"
                                label="Email Address"
                                variant="outlined"
                                :rules="[v => !!v || 'Email is required', v => /.+@.+\..+/.test(v) || 'Email must be valid']"
                                prepend-inner-icon="mdi-email"
                            ></v-text-field>
                        </v-col>

                        <v-col cols="12" v-if="!isEditing">
                            <v-text-field
                                v-model="formData.password"
                                label="Password"
                                type="password"
                                variant="outlined"
                                :rules="[v => !!v || 'Password is required', v => v.length >= 8 || 'Min 8 characters']"
                                prepend-inner-icon="mdi-lock"
                            ></v-text-field>
                        </v-col>

                        <v-col cols="12" v-if="!isEditing">
                            <v-text-field
                                v-model="formData.password_confirmation"
                                label="Confirm Password"
                                type="password"
                                variant="outlined"
                                :rules="[v => !!v || 'Confirmation is required', v => v === formData.password || 'Passwords must match']"
                                prepend-inner-icon="mdi-lock-check"
                            ></v-text-field>
                        </v-col>

                        <v-col cols="12" sm="6">
                            <v-select
                                v-model="formData.role"
                                :items="roles"
                                item-title="name"
                                item-value="name"
                                label="Assign Role"
                                variant="outlined"
                                prepend-inner-icon="mdi-shield-account"
                                :rules="[v => !!v || 'Role is required']"
                            ></v-select>
                        </v-col>

                        <v-col cols="12" sm="6">
                            <v-select
                                v-model="formData.plan_id"
                                :items="plans"
                                item-title="name"
                                item-value="id"
                                label="Subscription Plan"
                                variant="outlined"
                                clearable
                                prepend-inner-icon="mdi-crown"
                            ></v-select>
                        </v-col>

                        <v-col cols="12" sm="4">
                            <v-menu v-model="menuPurchased" :close-on-content-click="false" transition="scale-transition">
                                <template v-slot:activator="{ props }">
                                    <v-text-field
                                        v-model="formData.plan_purchased_at"
                                        label="Purchased At"
                                        v-bind="props"
                                        variant="outlined"
                                        prepend-inner-icon="mdi-calendar-start"
                                        persistent-placeholder
                                        density="compact"
                                        placeholder="YYYY-MM-DD"
                                    ></v-text-field>
                                </template>
                                <v-date-picker
                                    v-model="datePurchasedValue"
                                    @update:model-value="onPurchasedDateSelected"
                                    color="primary"
                                    :show-adjacent-months="false"
                                    hide-header
                                ></v-date-picker>
                            </v-menu>
                        </v-col>

                        <v-col cols="12" sm="4">
                            <v-menu v-model="menuExpires" :close-on-content-click="false" transition="scale-transition">
                                <template v-slot:activator="{ props }">
                                    <v-text-field
                                        v-model="formData.plan_expires_at"
                                        label="Expires At"
                                        v-bind="props"
                                        variant="outlined"
                                        prepend-inner-icon="mdi-calendar-end"
                                        persistent-placeholder
                                        density="compact"
                                        placeholder="YYYY-MM-DD"
                                    ></v-text-field>
                                </template>
                                <v-date-picker
                                    v-model="dateExpiresValue"
                                    @update:model-value="onExpiresDateSelected"
                                    color="primary"
                                    :show-adjacent-months="false"
                                    hide-header
                                ></v-date-picker>
                            </v-menu>
                        </v-col>

                        <v-col cols="12" sm="4">
                            <v-text-field
                                v-model="formData.plan_payment_details"
                                label="Payment Details"
                                placeholder="e.g., Stripe ID, Notes"
                                variant="outlined"
                                prepend-inner-icon="mdi-credit-card"
                                density="compact"
                            ></v-text-field>
                        </v-col>
                    </v-row>

                    <v-divider class="my-6"></v-divider>

                    <div class="text-subtitle-2 font-weight-bold mb-2">ASSIGN TO MANAGER (FOR ASSET SHARING)</div>
                    <v-select
                        v-model="formData.manager_id"
                        :items="managerAccounts"
                        item-title="name"
                        item-value="id"
                        label="Independent User (No Manager)"
                        variant="outlined"
                        clearable
                        prepend-inner-icon="mdi-account-tie"
                        class="mb-1"
                        @update:model-value="onManagerChange"
                    >
                        <template v-slot:item="{ props, item }">
                            <v-list-item v-bind="props" :title="item?.title" :subtitle="item?.raw?.email"></v-list-item>
                        </template>
                        <template v-slot:selection="{ item }">
                            {{ item?.title }} ({{ item?.raw?.email || item?.value }})
                        </template>
                    </v-select>
                    <div class="text-caption text-grey mb-6">Users assigned to a manager will be able to see and manage the manager's connected social accounts.</div>

                    <v-card v-if="formData.manager_id && (managerAssets.length > 0 || assetsLoading)" variant="outlined" border class="pa-4 rounded-lg">
                        <div class="text-subtitle-2 font-weight-bold mb-4">SHARE SPECIFIC ASSETS</div>
                        
                        <div v-if="assetsLoading" class="text-center py-4">
                            <v-progress-circular indeterminate color="primary" size="24"></v-progress-circular>
                        </div>
                        
                        <v-row v-else dense>
                            <v-col v-for="asset in managerAssets" :key="asset.id" cols="12" sm="6">
                                <v-checkbox
                                    v-model="formData.shared_accounts"
                                    :value="asset.id"
                                    hide-details
                                    density="compact"
                                    class="mt-0"
                                >
                                    <template v-slot:label>
                                        <div class="d-flex align-center">
                                            <v-icon :icon="getPlatformIcon(asset.platform)" size="small" class="mr-2" :color="getPlatformColor(asset.platform)"></v-icon>
                                            <span class="text-body-2">{{ asset.name }}</span>
                                        </div>
                                    </template>
                                </v-checkbox>
                            </v-col>
                        </v-row>
                    </v-card>

                    <v-card border variant="outlined" class="pa-4 rounded-lg mt-4">
                        <div class="text-subtitle-2 font-weight-bold mb-4">PERMISSIONS</div>
                        <v-switch
                            v-model="formData.can_import_youtube"
                            color="primary"
                            hide-details
                            inset
                        >
                            <template v-slot:label>
                                <div>
                                    <div class="text-body-2 font-weight-bold">Allow YouTube Video Import</div>
                                    <div class="text-caption text-medium-emphasis">Enables the ability to import videos from YouTube channels via yt-dlp.</div>
                                </div>
                            </template>
                        </v-switch>
                    </v-card>
                </v-form>
            </v-card-text>
            <v-card-actions class="justify-end px-6 pb-6">
                <v-btn variant="text" @click="showFormModal = false" :disabled="saving">Cancel</v-btn>
                <v-btn 
                    color="primary" 
                    variant="elevated" 
                    @click="saveUser" 
                    :loading="saving" 
                    :disabled="!formValid"
                    min-width="120"
                >
                    {{ isEditing ? 'Save Changes' : 'Create User' }}
                </v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>

    <!-- Delete Confirmation -->
    <v-dialog v-model="showDeleteModal" max-width="400px">
            <v-card rounded="lg">
            <v-card-title class="text-h6 text-error">Delete User?</v-card-title>
            <v-card-text>
                Are you sure you want to delete user <strong>{{ userToDelete?.name }}</strong>? This action cannot be undone.
            </v-card-text>
            <v-card-actions class="justify-end pa-4">
                <v-btn variant="text" @click="showDeleteModal = false">Cancel</v-btn>
                <v-btn color="error" variant="elevated" @click="deleteUser" :loading="deleting">Delete</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
    
    <v-snackbar v-model="toast.show" :color="toast.color" :timeout="3000">
        {{ toast.message }}
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import apiClient from '@/api';
import { useEscapeKey } from '@/composables/useEscapeKey';

const route = useRoute();

// Global ESC to close modal
useEscapeKey(() => {
    if (showFormModal.value) {
        showFormModal.value = false;
    }
    if (showDeleteModal.value) {
        showDeleteModal.value = false;
    }
});

// State
const users = ref([]);
const totalUsers = ref(0);
const loading = ref(true);
const itemsPerPage = ref(10);
const search = ref('');
const showDeleteModal = ref(false);
const showFormModal = ref(false); // Unified modal
const isEditing = ref(false);
const deleting = ref(false);
const saving = ref(false);
const userToDelete = ref(null);
const currentUserId = ref(null);
const formValid = ref(false);
const userForm = ref(null);

// Form Data
const formData = reactive({
    id: null,
    name: '',
    email: '',
    role: 'user',
    plan_id: null,
    plan_purchased_at: '',
    plan_expires_at: '',
    plan_payment_details: '',
    manager_id: null,
    shared_accounts: [],
    can_import_youtube: false,
    password: '',
    password_confirmation: ''
});
const roles = ref([]);
const plans = ref([]);
const managerAccounts = ref([]);
const managerAssets = ref([]);
const assetsLoading = ref(false);

// Date Picker Menus
const menuPurchased = ref(false);
const menuExpires = ref(false);
const datePurchasedValue = ref(null);
const dateExpiresValue = ref(null);

const onPurchasedDateSelected = (date) => {
    if (date) {
        formData.plan_purchased_at = formatDateForInput(date);
        menuPurchased.value = false;
    }
};

const onExpiresDateSelected = (date) => {
    if (date) {
        formData.plan_expires_at = formatDateForInput(date);
        menuExpires.value = false;
    }
};

// Sync manual input back to date picker objects
watch(() => formData.plan_purchased_at, (val) => {
    if (val && !isNaN(Date.parse(val))) {
        datePurchasedValue.value = new Date(val);
    }
});

watch(() => formData.plan_expires_at, (val) => {
    if (val && !isNaN(Date.parse(val))) {
        dateExpiresValue.value = new Date(val);
    }
});

// Toast
const toast = reactive({ show: false, message: '', color: 'success' });
const showToast = (message, color = 'success') => {
    toast.message = message;
    toast.color = color;
    toast.show = true;
};

// Headers
const headers = [
    { title: 'User', align: 'start', key: 'name', sortable: false },
    { title: 'Role', align: 'start', key: 'role', sortable: false },
    { title: 'Plan', align: 'start', key: 'plan_id', sortable: false },
    { title: 'Joined', align: 'start', key: 'created_at', sortable: true },
    { title: 'Actions', align: 'end', key: 'actions', sortable: false },
];

const formatDateForInput = (dateString) => {
    if (!dateString) return '';
    try {
        const date = new Date(dateString);
        return date.toISOString().split('T')[0]; // Format as YYYY-MM-DD
    } catch (e) {
        return '';
    }
}

const loadItems = async ({ page, itemsPerPage, sortBy }) => {
    loading.value = true;
    try {
        const params = {
            page,
            itemsPerPage,
            search: search.value,
            filter: route.query.filter // Add filter from route
        };
        
        const res = await apiClient.get('admin/users', { params });
        
        if (res.data.success) {
            users.value = res.data.data;
            totalUsers.value = res.data.meta.total;
        }
    } catch (e) {
        showToast('Failed to fetch users', 'error');
    } finally {
        loading.value = false;
    }
};

const openAddModal = async () => {
    isEditing.value = false;
    Object.assign(formData, {
        id: null,
        name: '',
        email: '',
        role: 'user',
        plan_id: null,
        plan_purchased_at: '',
        plan_expires_at: '',
        plan_payment_details: '',
        manager_id: null,
        shared_accounts: [],
        can_import_youtube: false,
        password: '',
        password_confirmation: ''
    });
    
    managerAssets.value = [];
    datePurchasedValue.value = null;
    dateExpiresValue.value = null;
    
    // Fetch roles/plans for the first time if needed
    if (roles.value.length === 0) {
       await fetchOptions();
    }
    
    showFormModal.value = true;
};

const fetchOptions = async () => {
    try {
        const res = await apiClient.get('admin/users/create');
        if (res.data.success || res.status === 200) {
            roles.value = res.data.roles || [];
            plans.value = res.data.plans || [];
            managerAccounts.value = res.data.manager_accounts || [];
        }
    } catch (e) {
        console.error("Failed to load options", e);
    }
}

const openEditModal = async (user) => {
    isEditing.value = true;
    saving.value = true;
    try {
        const res = await apiClient.get(`admin/users/${user.id}/edit`);
        if (res.data.success) {
            roles.value = res.data.roles;
            plans.value = res.data.plans;
            managerAccounts.value = res.data.manager_accounts || [];
            
            Object.assign(formData, {
                id: user.id,
                name: user.name,
                email: user.email,
                role: user.role,
                plan_id: user.plan_id,
                plan_purchased_at: formatDateForInput(res.data.user.plan_purchased_at),
                plan_expires_at: formatDateForInput(res.data.user.plan_expires_at),
                plan_payment_details: res.data.user.plan_payment_details || '',
                manager_id: res.data.user.manager_id,
                shared_accounts: res.data.shared_account_ids || [],
                can_import_youtube: !!res.data.user.can_import_youtube,
                password: '',
                password_confirmation: ''
            });

            if (formData.manager_id) {
                fetchManagerAssets(formData.manager_id);
            } else {
                managerAssets.value = [];
            }
            
            // Sync picker values
            datePurchasedValue.value = res.data.user.plan_purchased_at ? new Date(res.data.user.plan_purchased_at) : null;
            dateExpiresValue.value = res.data.user.plan_expires_at ? new Date(res.data.user.plan_expires_at) : null;
            
            showFormModal.value = true;
        }
    } catch (e) {
        showToast('Failed to load user details', 'error');
    } finally {
        saving.value = false;
    }
};

const saveUser = async () => {
    if (!formValid.value) return;
    
    saving.value = true;
    try {
        let res;
        if (isEditing.value) {
            res = await apiClient.put(`admin/users/${formData.id}`, formData);
        } else {
            res = await apiClient.post('admin/users', formData);
        }
        
        if (res.data.success) {
            showToast(isEditing.value ? 'User updated successfully' : 'User created successfully');
            showFormModal.value = false;
            loadItems({ page: 1, itemsPerPage: itemsPerPage.value, sortBy: [] });
        }
    } catch (e) {
         showToast(e.response?.data?.message || 'Failed to save user', 'error');
    } finally {
        saving.value = false;
    }
};

const onManagerChange = (val) => {
    if (val) {
        fetchManagerAssets(val);
    } else {
        managerAssets.value = [];
        formData.shared_accounts = [];
    }
};

const fetchManagerAssets = async (managerId) => {
    assetsLoading.value = true;
    try {
        const res = await apiClient.get(`admin/users/${managerId}/manager-assets`);
        if (res.data.success) {
            managerAssets.value = res.data.social_accounts;
        }
    } catch (e) {
        console.error("Failed to fetch assets", e);
    } finally {
        assetsLoading.value = false;
    }
};

const getPlatformIcon = (platform) => {
    const icons = {
        facebook: 'mdi-facebook',
        instagram: 'mdi-instagram',
        tiktok: 'mdi-music-note',
        youtube: 'mdi-youtube'
    };
    return icons[platform] || 'mdi-share-variant';
};

const getPlatformColor = (platform) => {
    const colors = {
        facebook: '#1877F2',
        instagram: '#E4405F',
        tiktok: '#FFFFFF',
        youtube: '#FF0000'
    };
    return colors[platform] || 'grey';
};

const impersonateUser = async (user) => {
    try {
        const response = await apiClient.post(`admin/users/${user.id}/impersonate`);

        if (response.data.success) {
            // Save original admin token if not already saved
            if (!localStorage.getItem('original_admin_token')) {
                const currentToken = localStorage.getItem('token') || sessionStorage.getItem('token');
                const currentUser = localStorage.getItem('user') || sessionStorage.getItem('user');
                
                if (currentToken && currentUser) {
                    localStorage.setItem('original_admin_token', currentToken);
                    localStorage.setItem('original_admin_user', currentUser);
                }
            }

            // Update Auth Store manually or reload
            localStorage.setItem('token', response.data.token);
            localStorage.setItem('user', JSON.stringify(response.data.user));
            sessionStorage.removeItem('token'); // Clear session if any
            
            // Redirect to dashboard (Force reload to reset state)
            window.location.href = '/dashboard';
        }
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to impersonate user', 'error');
    }
};

const confirmDelete = (user) => {
    userToDelete.value = user;
    showDeleteModal.value = true;
};

const deleteUser = async () => {
    deleting.value = true;
    try {
        await apiClient.delete(`admin/users/${userToDelete.value.id}`);
        showToast('User deleted successfully');
        
        // Refresh table
        loadItems({ page: 1, itemsPerPage: itemsPerPage.value, sortBy: [] });
        showDeleteModal.value = false;
    } catch (e) {
        showToast('Failed to delete user', 'error');
    } finally {
        deleting.value = false;
    }
};

onMounted(async () => {
    // 1. Fetch options (Roles/Plans)
    fetchOptions();

    // 2. Get current user ID to prevent self-deletion UI
    try {
        const res = await apiClient.get('auth/me');
        currentUserId.value = res.data.id;
    } catch (e) {
        console.error("Failed to get current user", e);
    }
});
</script>
