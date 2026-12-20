<template>
    <div>
        <v-card class="mb-4" elevation="0" rounded="lg">
            <v-card-title class="d-flex align-center py-3 px-4">
                <v-icon icon="mdi-shield-lock-outline" size="24" class="mr-2"></v-icon>
                <span class="text-h5 font-weight-bold">Roles & Permissions</span>
                <v-spacer></v-spacer>
                <v-btn color="secondary" variant="outlined" prepend-icon="mdi-shield-plus" class="mr-2" @click="openPermissionModal">
                    New Permission
                </v-btn>
                <v-btn color="primary" prepend-icon="mdi-plus" elevation="1" @click="openModal()">
                    Create Role
                </v-btn>
            </v-card-title>
        </v-card>

        <!-- (Data Table skipped) -->

        <!-- Permission Creation Dialog -->
        <v-dialog v-model="showPermissionModal" max-width="500px">
            <v-card rounded="lg">
                <v-card-title class="text-h6 pa-4 bg-grey-lighten-4">
                    Create New Permission
                </v-card-title>
                <v-card-text class="pt-4">
                    <v-alert type="info" variant="tonal" density="compact" class="mb-4" icon="mdi-information">
                        Enter a <strong>Resource Name</strong> to auto-generate standard CRUD permissions (View, Create, Edit, Delete).
                    </v-alert>

                    <v-form ref="permFormRef" @submit.prevent="savePermission">
                        <v-text-field
                            v-model="permForm.resource_name"
                            label="Resource Name (e.g. Products)"
                            variant="outlined"
                            density="comfortable"
                            placeholder="e.g. Products"
                            hint="Generates: view_products, create_products, etc."
                            persistent-hint
                        ></v-text-field>

                        <div class="text-center my-2 text-caption text-grey">- OR -</div>

                        <v-expansion-panels flat density="compact">
                            <v-expansion-panel title="Advanced: Custom Single Permission" class="border">
                                <v-expansion-panel-text class="pt-2">
                                    <v-text-field
                                        v-model="permForm.permission_name"
                                        label="Permission Code Name"
                                        variant="outlined"
                                        density="compact"
                                        placeholder="e.g. approve_comments"
                                        class="mb-2"
                                    ></v-text-field>
                                    <v-textarea
                                        v-model="permForm.description"
                                        label="Description"
                                        variant="outlined"
                                        density="compact"
                                        rows="2"
                                    ></v-textarea>
                                </v-expansion-panel-text>
                            </v-expansion-panel>
                        </v-expansion-panels>
                    </v-form>
                </v-card-text>
                <v-card-actions class="pa-4">
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showPermissionModal = false">Cancel</v-btn>
                    <v-btn color="primary" variant="elevated" @click="savePermission" :loading="savingPerm">
                        Generate Permissions
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-card elevation="0" border rounded="lg">
             <v-data-table
                :headers="headers"
                :items="roles"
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
                            label="Search Roles"
                            single-line
                            hide-details
                            variant="outlined"
                            density="compact"
                            style="max-width: 300px;"
                        ></v-text-field>
                    </v-toolbar>
                </template>

                 <template v-slot:item.permissions="{ item }">
                    <div class="d-flex flex-wrap gap-1 py-2">
                        <v-chip
                            v-for="perm in item.permissions"
                            :key="perm.id"
                            size="x-small"
                            color="info"
                            variant="flat"
                            class="mr-1 mb-1"
                        >
                            {{ perm.name }}
                        </v-chip>
                        <span v-if="!item.permissions?.length" class="text-caption text-grey">No specific permissions</span>
                    </div>
                </template>

                <template v-slot:item.users_count="{ item }">
                    <v-chip size="small" variant="text" prepend-icon="mdi-account">
                        {{ item.users_count || 0 }}
                    </v-chip>
                </template>

                <template v-slot:item.created_at="{ item }">
                    {{ new Date(item.created_at).toLocaleDateString() }}
                </template>

                <template v-slot:item.actions="{ item }">
                    <div class="d-flex justify-end">
                         <v-btn icon="mdi-eye" size="small" variant="text" color="info" @click="openViewModal(item)" class="mr-1"></v-btn>
                         <v-btn icon="mdi-pencil" size="small" variant="text" color="primary" @click="openModal(item)" class="mr-1"></v-btn>
                         <v-btn icon="mdi-delete" size="small" variant="text" color="error" @click="confirmDelete(item)" :disabled="item.name === 'admin'"></v-btn>
                    </div>
                </template>
            </v-data-table>
        </v-card>

        <!-- View Role Dialog -->
        <v-dialog v-model="showViewModal" max-width="500px">
            <v-card rounded="lg">
                <v-card-title class="text-h6 pa-4 bg-darken-4">
                    <v-icon class="mr-2 text-info" start>mdi-eye</v-icon>
                    Role Details
                </v-card-title>
                <v-card-text class="pt-4" v-if="selectedRole">
                    <div class="text-h5 font-weight-bold mb-1">{{ selectedRole.name }}</div>
                    <div class="text-body-2 text-grey mb-4">{{ selectedRole.description || 'No description provided.' }}</div>
                    
                    <v-divider class="mb-4"></v-divider>
                    
                    <div class="text-subtitle-2 font-weight-bold mb-2">Permissions</div>
                    <div class="d-flex flex-wrap gap-1" v-if="selectedRole.permissions && selectedRole.permissions.length">
                        <v-chip
                            v-for="perm in selectedRole.permissions"
                            :key="perm.id"
                            size="small"
                            color="info"
                            variant="outlined"
                            class="mr-1 mb-1"
                        >
                            {{ perm.name }}
                        </v-chip>
                    </div>
                    <div v-else class="text-caption text-grey">No permissions assigned.</div>

                </v-card-text>
                <v-card-actions class="pa-4">
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showViewModal = false">Close</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Create/Edit Dialog -->
        <v-dialog v-model="showModal" max-width="500px">
            <v-card rounded="lg">
                <v-card-title class="text-h6 pa-4 bg-darken-4">
                    <v-btn>
                        <v-icon start>
                            {{ isEditing ? 'mdi-shield-lock-outline' : 'mdi-shield-plus-outline' }}
                        </v-icon>
                        {{ isEditing ? 'Edit Role' : 'Create New Role' }}
                    </v-btn>
                </v-card-title>
                
                <v-card-text class="pt-4">
                    <v-form ref="formRef" @submit.prevent="saveRole">
                        <v-text-field
                            v-model="form.name"
                            label="Role Name"
                            variant="outlined"
                            density="comfortable"
                            :rules="[v => !!v || 'Name is required']"
                            class="mb-2"
                        ></v-text-field>
                        
                        <v-textarea
                            v-model="form.description"
                            label="Description"
                            variant="outlined"
                            density="comfortable"
                            rows="3"
                        ></v-textarea>

                        <v-divider class="mb-4"></v-divider>
                        <v-divider class="mb-4"></v-divider>
                        <div class="d-flex align-center justify-space-between mb-2">
                             <div class="text-subtitle-2">Permissions Matrix</div>
                             <v-btn size="x-small" variant="text" @click="toggleAllPermissions" color="primary">
                                {{ hasAllPermissions ? 'Deselect All' : 'Select All' }}
                             </v-btn>
                        </div>
                        
                        <v-table density="compact" class="border rounded-lg" v-if="permissionsMatrix.length">
                            <thead>
                                <tr>
                                    <th class="text-left bg-grey-lighten-4">Module / Resource</th>
                                    <th class="text-center bg-grey-lighten-4" style="width: 80px">View</th>
                                    <th class="text-center bg-grey-lighten-4" style="width: 80px">Create</th>
                                    <th class="text-center bg-grey-lighten-4" style="width: 80px">Edit</th>
                                    <th class="text-center bg-grey-lighten-4" style="width: 80px">Delete</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="group in permissionsMatrix" :key="group.resource">
                                    <td class="font-weight-medium text-capitalize py-2">
                                        {{ group.resource }}
                                    </td>
                                    <td class="text-center">
                                        <v-checkbox 
                                            v-if="group.view" 
                                            v-model="form.permissions" 
                                            :value="group.view.id" 
                                            density="compact" 
                                            hide-details 
                                            class="d-inline-flex justify-center"
                                        ></v-checkbox>
                                    </td>
                                    <td class="text-center">
                                        <v-checkbox 
                                            v-if="group.create" 
                                            v-model="form.permissions" 
                                            :value="group.create.id" 
                                            density="compact" 
                                            hide-details 
                                            class="d-inline-flex justify-center"
                                        ></v-checkbox>
                                    </td>
                                    <td class="text-center">
                                        <v-checkbox 
                                            v-if="group.edit" 
                                            v-model="form.permissions" 
                                            :value="group.edit.id" 
                                            density="compact" 
                                            hide-details 
                                            class="d-inline-flex justify-center"
                                        ></v-checkbox>
                                    </td>
                                    <td class="text-center">
                                        <v-checkbox 
                                            v-if="group.delete" 
                                            v-model="form.permissions" 
                                            :value="group.delete.id" 
                                            density="compact" 
                                            hide-details 
                                            class="d-inline-flex justify-center"
                                        ></v-checkbox>
                                    </td>
                                </tr>
                            </tbody>
                        </v-table>
                        <div v-else class="text-caption text-grey pa-2 text-center border rounded">
                            No permissions found. Generate permissions first.
                        </div>

                    </v-form>
                </v-card-text>

                <v-divider></v-divider>

                <v-card-actions class="pa-4">
                    <v-spacer></v-spacer>
                    <v-btn variant="text" @click="showModal = false">Cancel</v-btn>
                    <v-btn color="primary" variant="elevated" @click="saveRole" :loading="saving">
                        {{ isEditing ? 'Update Role' : 'Create Role' }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Delete Confirmation -->
        <v-dialog v-model="showDeleteModal" max-width="400px">
             <v-card rounded="lg">
                <v-card-title class="text-h6 text-error">Delete Role?</v-card-title>
                <v-card-text>
                    Are you sure you want to delete the role <strong>{{ roleToDelete?.name }}</strong>? This action cannot be undone.
                </v-card-text>
                <v-card-actions class="justify-end pa-4">
                    <v-btn variant="text" @click="showDeleteModal = false">Cancel</v-btn>
                    <v-btn color="error" variant="elevated" @click="deleteRole" :loading="deleting">Delete</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
        
        <!-- Snackbar for notifications -->
        <v-snackbar v-model="toast.show" :color="toast.color" :timeout="3000">
            {{ toast.message }}
        </v-snackbar>
    </div>
</template>

<script setup>
import { ref, onMounted, reactive, computed } from 'vue';
import apiClient from '@/api'; // Using the compliant API client

const roles = ref([]);
const availablePermissions = ref([]);
const loading = ref(true);
const search = ref('');
const showModal = ref(false);
const showViewModal = ref(false);
const showDeleteModal = ref(false);
const isEditing = ref(false);
const saving = ref(false);
const deleting = ref(false);
const roleToDelete = ref(null);
const selectedRole = ref(null);

const form = ref({ id: null, name: '', description: '', permissions: [] });
const formRef = ref(null);

// Permission Creation State
const showPermissionModal = ref(false);
const savingPerm = ref(false);
const permForm = ref({ resource_name: '', permission_name: '', description: '' });
const permFormRef = ref(null);

// Matrix Logic
const permissionsMatrix = computed(() => {
    const groups = {};
    
    availablePermissions.value.forEach(p => {
        // Assume format: action_resource (e.g. view_users, create_posts)
        const parts = p.name.split('_');
        const action = parts[0]; // view, create, edit, delete
        // Handle resources with underscores if needed (e.g. social_accounts)
        const resource = parts.slice(1).join(' '); 

        if (!groups[resource]) {
            groups[resource] = { resource, view: null, create: null, edit: null, delete: null };
        }
        
        // Map common actions to columns
        if (['view', 'create', 'edit', 'delete'].includes(action)) {
            groups[resource][action] = p;
        } else {
            // Handle custom permissions (mapping strictly for now, can extend later)
            // Or maybe treat 'read' as 'view', 'update' as 'edit' etc.
        }
    });

    return Object.values(groups).sort((a, b) => a.resource.localeCompare(b.resource));
});

const hasAllPermissions = computed(() => {
    return availablePermissions.value.length > 0 && 
           form.value.permissions.length === availablePermissions.value.length;
});

const toggleAllPermissions = () => {
    if (hasAllPermissions.value) {
        form.value.permissions = [];
    } else {
        form.value.permissions = availablePermissions.value.map(p => p.id);
    }
};

const openPermissionModal = () => {
    permForm.value = { resource_name: '', permission_name: '', description: '' };
    showPermissionModal.value = true;
};

const savePermission = async () => {
    if (!permForm.value.resource_name && !permForm.value.permission_name) {
        showToast('Please enter a Resource Name or a Permission Name', 'warning');
        return;
    }

    savingPerm.value = true;
    try {
        await apiClient.post('/admin/permissions', permForm.value);
        showToast('Permissions generated successfully');
        showPermissionModal.value = false;
        await fetchPermissions(); // Hot reload list
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to create permissions', 'error');
    } finally {
        savingPerm.value = false;
    }
};

const toast = reactive({ show: false, message: '', color: 'success' });

const headers = [
    { title: 'Role Name', align: 'start', key: 'name' },
    { title: 'Description', align: 'start', key: 'description' },
    { title: 'Users', align: 'center', key: 'users_count' },
    { title: 'Permissions', align: 'start', key: 'permissions', sortable: false },
    { title: 'Created', align: 'end', key: 'created_at' },
    { title: 'Actions', align: 'end', key: 'actions', sortable: false },
];

const showToast = (message, color = 'success') => {
    toast.message = message;
    toast.color = color;
    toast.show = true;
};

const fetchPermissions = async () => {
    try {
        const res = await apiClient.get('/admin/permissions');
        if (res.data.success) {
            availablePermissions.value = res.data.data;
        }
    } catch (e) {
        console.error('Failed to fetch permissions', e);
    }
};

const fetchRoles = async () => {
    loading.value = true;
    try {
        const res = await apiClient.get('/admin/roles');
        if (res.data.data) {
            roles.value = res.data.data;
        } else {
             // Fallback if not paginated structure
            roles.value = res.data;
        }
    } catch (e) {
        showToast('Failed to fetch roles', 'error');
    } finally {
        loading.value = false;
    }
};

const openViewModal = (role) => {
    selectedRole.value = role;
    showViewModal.value = true;
};

const openModal = (role = null) => {
    if (role) {
        isEditing.value = true;
        // Map permission objects to IDs for proper checkbox binding
        const permIds = role.permissions ? role.permissions.map(p => p.id) : [];
        form.value = { ...role, permissions: permIds };
    } else {
        isEditing.value = false;
        form.value = { id: null, name: '', description: '', permissions: [] };
    }
    showModal.value = true;
};

const saveRole = async () => {
    const { valid } = await formRef.value.validate();
    if (!valid) return;

    saving.value = true;
    try {
        if (isEditing.value) {
            await apiClient.put(`/admin/roles/${form.value.id}`, form.value);
            showToast('Role updated successfully');
        } else {
            await apiClient.post('/admin/roles', form.value);
            showToast('Role created successfully');
        }
        await fetchRoles();
        showModal.value = false;
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to save role', 'error');
    } finally {
        saving.value = false;
    }
};

const confirmDelete = (role) => {
    roleToDelete.value = role;
    showDeleteModal.value = true;
};

const deleteRole = async () => {
    deleting.value = true;
    try {
        await apiClient.delete(`/admin/roles/${roleToDelete.value.id}`);
        showToast('Role deleted successfully');
        await fetchRoles();
        showDeleteModal.value = false;
    } catch (e) {
        showToast(e.response?.data?.message || 'Failed to delete role', 'error');
    } finally {
        deleting.value = false;
    }
};

onMounted(() => {
    fetchRoles();
    fetchPermissions();
});
</script>
