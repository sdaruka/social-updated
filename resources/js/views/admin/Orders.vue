<template>
    <div>
        <v-card class="mb-4" elevation="0" rounded="lg">
            <v-card-title class="d-flex align-center py-3 px-4">
                <v-icon color="success" class="mr-3">mdi-cash-multiple</v-icon>
                <span class="text-h5 font-weight-bold">Revenue & Transactions</span>
                <v-spacer></v-spacer>
            </v-card-title>
        </v-card>

        <v-card elevation="0" border rounded="lg">
             <v-data-table-server
                v-model:items-per-page="itemsPerPage"
                :headers="headers"
                :items="orders"
                :items-length="totalOrders"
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
                            label="Search Transaction, User or Email"
                            single-line
                            hide-details
                            variant="outlined"
                            density="compact"
                            style="max-width: 350px;"
                            @update:model-value="loadItems({ page: 1, itemsPerPage, sortBy: [] })" 
                        ></v-text-field>
                    </v-toolbar>
                </template>

                <template v-slot:item.user="{ item }">
                    <div v-if="item.user" class="d-flex align-center py-2">
                        <v-avatar color="primary" size="32" class="mr-3">
                            <span class="text-white font-weight-bold text-caption">{{ (item.user.name || 'U').charAt(0).toUpperCase() }}</span>
                        </v-avatar>
                        <div>
                            <div class="font-weight-bold text-body-2">{{ item.user.name }}</div>
                            <div class="text-caption text-medium-emphasis">{{ item.user.email }}</div>
                        </div>
                    </div>
                    <div v-else class="text-grey text-caption">Unknown User</div>
                </template>

                <template v-slot:item.gateway_transaction_id="{ item }">
                    <div class="text-caption text-medium-emphasis" v-if="item.gateway_transaction_id">
                        {{ item.gateway_transaction_id.length > 20 ? item.gateway_transaction_id.substring(0, 18) + '...' : item.gateway_transaction_id }}
                         <v-tooltip activator="parent" location="top" v-if="item.gateway_transaction_id.length > 20">
                            {{ item.gateway_transaction_id }}
                        </v-tooltip>
                    </div>
                    <span v-else class="text-caption text-grey">-</span>
                </template>

                <template v-slot:item.amount="{ item }">
                    <span class="font-weight-bold" :class="item.status === 'paid' ? 'text-success' : ''">
                        {{ item.currency }} {{ Number(item.amount).toFixed(2) }}
                    </span>
                </template>

                <template v-slot:item.gateway="{ item }">
                    <div class="d-flex align-center">
                         <v-icon v-if="item.gateway === 'razorpay'" color="blue" size="small" class="mr-1">mdi-triangle</v-icon>
                         <v-icon v-else-if="item.gateway === 'stripe'" color="indigo" size="small" class="mr-1">mdi-alpha-s-box</v-icon>
                         <span class="text-capitalize">{{ item.gateway }}</span>
                    </div>
                </template>

                 <template v-slot:item.status="{ item }">
                    <v-chip
                        :color="getStatusColor(item.status)"
                        size="small"
                        variant="tonal"
                        class="font-weight-bold text-capitalize"
                    >
                        {{ item.status }}
                    </v-chip>
                </template>

                <template v-slot:item.created_at="{ item }">
                    <span class="text-body-2">{{ new Date(item.created_at).toLocaleString() }}</span>
                </template>

                 <template v-slot:item.actions="{ item }">
                    <v-btn icon="mdi-eye" size="small" variant="text" color="info" @click="viewOrder(item)"></v-btn>
                </template>
            </v-data-table-server>
        </v-card>

        <!-- View Dialog -->
        <v-dialog v-model="showDialog" max-width="500px">
            <v-card v-if="selectedOrder" rounded="lg">
                <v-card-title class="bg-surface pa-4 border-b">
                    Order Details #{{ selectedOrder.id }}
                </v-card-title>
                <v-card-text class="pa-4">
                     <v-row dense>
                        <v-col cols="6" class="text-body-2 text-medium-emphasis">Transaction ID:</v-col>
                        <v-col cols="6" class="text-body-2 font-weight-bold text-right">{{ selectedOrder.gateway_transaction_id || 'N/A' }}</v-col>
                        
                        <v-col cols="6" class="text-body-2 text-medium-emphasis">Plan:</v-col>
                        <v-col cols="6" class="text-body-2 font-weight-bold text-right">{{ selectedOrder.plan?.name || 'Unknown' }}</v-col>

                        <v-col cols="6" class="text-body-2 text-medium-emphasis">Gateway:</v-col>
                        <v-col cols="6" class="text-body-2 font-weight-bold text-right text-capitalize">{{ selectedOrder.gateway }}</v-col>
                        
                        <v-col cols="12"><v-divider class="my-2"></v-divider></v-col>
                        
                        <v-col cols="6" class="text-subtitle-1 font-weight-bold">Amount Paid:</v-col>
                        <v-col cols="6" class="text-subtitle-1 font-weight-bold text-success text-right">
                             {{ selectedOrder.currency }} {{ Number(selectedOrder.amount).toFixed(2) }}
                        </v-col>
                     </v-row>
                </v-card-text>
                <v-card-actions class="justify-end pa-4">
                    <v-btn variant="text" @click="showDialog = false">Close</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import apiClient from '@/api';

const orders = ref([]);
const totalOrders = ref(0);
const loading = ref(true);
const itemsPerPage = ref(10);
const search = ref('');
const showDialog = ref(false);
const selectedOrder = ref(null);

const headers = [
    { title: 'ID', key: 'id', align: 'start', sortable: true },
    { title: 'Transaction ID', key: 'gateway_transaction_id', align: 'start', sortable: false },
    { title: 'User', key: 'user', align: 'start', sortable: false },
    { title: 'Plan', key: 'plan.name', align: 'start', sortable: false },
    { title: 'Amount', key: 'amount', align: 'end', sortable: true },
    { title: 'Gateway', key: 'gateway', align: 'start', sortable: false },
    { title: 'Status', key: 'status', align: 'center', sortable: false },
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
        const res = await apiClient.get('/admin/orders', { params });
         if (res.data.success) {
            orders.value = res.data.data.data;
            totalOrders.value = res.data.data.total;
        }
    } catch (e) {
        console.error('Failed to load orders', e);
    } finally {
        loading.value = false;
    }
};

const getStatusColor = (status) => {
    switch(status) {
        case 'paid': return 'success';
        case 'pending': return 'warning';
        case 'failed': return 'error';
        default: return 'grey';
    }
};

const viewOrder = (item) => {
    selectedOrder.value = item;
    showDialog.value = true;
};
</script>
