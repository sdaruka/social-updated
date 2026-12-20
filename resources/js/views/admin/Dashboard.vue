<template>
    <v-container fluid>
        <!-- System Health Row -->
        <v-row class="mb-4">
            <v-col cols="12">
                <h2 class="text-h6 font-weight-bold mb-3">System Health</h2>
            </v-col>
            <v-col cols="12" sm="4">
                <v-card class="rounded-lg" elevation="0" border>
                     <v-card-text class="d-flex align-center">
                        <v-progress-circular 
                            :model-value="health.cpu" 
                            :color="health.cpu > 80 ? 'error' : 'primary'"
                            size="48" 
                            width="6"
                        >{{ health.cpu }}%</v-progress-circular>
                        <div class="ml-4">
                            <div class="text-subtitle-2 text-medium-emphasis">CPU Load</div>
                            <div class="text-caption text-grey">Process Utilization</div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
             <v-col cols="12" sm="4">
                <v-card class="rounded-lg" elevation="0" border>
                     <v-card-text class="d-flex align-center">
                        <v-progress-circular 
                            :model-value="health.ram" 
                            :color="health.ram > 80 ? 'warning' : 'info'"
                            size="48" 
                            width="6"
                        >{{ health.ram }}%</v-progress-circular>
                        <div class="ml-4">
                            <div class="text-subtitle-2 text-medium-emphasis">RAM Usage</div>
                            <div class="text-caption text-grey">Memory Allocation</div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
             <v-col cols="12" sm="4">
                <v-card class="rounded-lg" elevation="0" border>
                     <v-card-text class="d-flex align-center">
                        <v-progress-circular 
                            :model-value="health.disk" 
                            :color="health.disk > 90 ? 'error' : 'success'"
                            size="48" 
                            width="6"
                        >{{ health.disk }}%</v-progress-circular>
                        <div class="ml-4">
                            <div class="text-subtitle-2 text-medium-emphasis">Disk Usage</div>
                            <div class="text-caption text-grey">Storage Capacity</div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-row class="mb-4">
             <v-col cols="12" md="8">
                <v-card class="rounded-lg" elevation="0" border>
                     <v-card-title class="text-subtitle-1 font-weight-bold">
                        Architecture & Requirements
                     </v-card-title>
                     <v-card-text>
                        <v-row>
                            <v-col 
                                cols="12" sm="6" md="3" 
                                v-for="(check, i) in health.checks" 
                                :key="i"
                            >
                                <div class="d-flex align-center">
                                    <v-avatar 
                                        :color="check.status ? 'success' : 'error'" 
                                        variant="tonal" 
                                        size="32" 
                                        rounded
                                    >
                                        <v-icon size="small">{{ check.icon }}</v-icon>
                                    </v-avatar>
                                    <div class="ml-3">
                                        <div class="text-caption font-weight-bold">{{ check.name }}</div>
                                        <div class="text-caption" :class="check.status ? 'text-success' : 'text-error'">
                                            {{ check.detail }}
                                        </div>
                                    </div>
                                </div>
                            </v-col>
                        </v-row>
                     </v-card-text>
                </v-card>
             </v-col>
             <v-col cols="12" md="4">
                <v-card class="rounded-lg h-100" elevation="0" border>
                     <v-card-title class="text-subtitle-1 font-weight-bold">
                        Webhook Health
                     </v-card-title>
                     <v-card-text>
                        <div class="d-flex flex-column gap-2">
                            <div class="d-flex align-center justify-space-between">
                                <span class="text-caption font-weight-bold">FACEBOOK</span>
                                <v-chip 
                                    size="x-small" 
                                    :color="webhookHealth.facebook ? 'success' : 'grey'"
                                    variant="flat"
                                >
                                    {{ webhookHealth.facebook ? 'ACTIVE' : 'INACTIVE' }}
                                </v-chip>
                            </div>
                            <div class="d-flex align-center justify-space-between">
                                <span class="text-caption font-weight-bold">TIKTOK</span>
                                <v-chip 
                                    size="x-small" 
                                    :color="webhookHealth.tiktok ? 'success' : 'grey'"
                                    variant="flat"
                                >
                                    {{ webhookHealth.tiktok ? 'ACTIVE' : 'INACTIVE' }}
                                </v-chip>
                            </div>
                        </div>
                     </v-card-text>
                </v-card>
             </v-col>
        </v-row>

        <v-divider class="mb-6"></v-divider>

        <!-- Business Stats Row -->
        <h2 class="text-h6 font-weight-bold mb-3">Overview</h2>
        <v-row>
            <v-col cols="12" sm="6" md>
                <v-card class="rounded-lg cursor-pointer h-100" elevation="0" border @click="$router.push('/admin/users')" v-ripple color="surface">
                    <v-card-text>
                        <div class="d-flex align-center">
                            <v-avatar color="primary" variant="tonal" rounded>
                                <v-icon>mdi-account-group</v-icon>
                            </v-avatar>
                            <div class="ml-4">
                                <div class="text-subtitle-2 text-grey-lighten-2">Total Users</div>
                                <div class="text-h5 font-weight-bold text-white">{{ stats.total_users }}</div>
                            </div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
            <v-col cols="12" sm="6" md>
                <v-card class="rounded-lg cursor-pointer h-100" elevation="0" border @click="$router.push('/admin/orders')" v-ripple color="surface">
                    <v-card-text>
                        <div class="d-flex align-center">
                            <v-avatar color="success" variant="tonal" rounded>
                                <v-icon>mdi-cash-multiple</v-icon>
                            </v-avatar>
                            <div class="ml-4">
                                <div class="text-subtitle-2 text-grey-lighten-2">Revenue</div>
                                <div class="text-h5 font-weight-bold text-white">{{ formatRevenue(stats.revenue_by_currency) }}</div>
                            </div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
            <v-col cols="12" sm="6" md>
                <v-card class="rounded-lg cursor-pointer h-100" elevation="0" border @click="$router.push('/admin/users?filter=subscribed')" v-ripple color="surface">
                    <v-card-text>
                        <div class="d-flex align-center">
                            <v-avatar color="warning" variant="tonal" rounded>
                                <v-icon>mdi-account-star</v-icon>
                            </v-avatar>
                            <div class="ml-4">
                                <div class="text-subtitle-2 text-grey-lighten-2">Active Subscriptions</div>
                                <div class="text-h5 font-weight-bold text-white">{{ stats.active_plans }}</div>
                            </div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
             <v-col cols="12" sm="6" md>
                <v-card class="rounded-lg cursor-pointer h-100" elevation="0" border @click="$router.push('/admin/plans')" v-ripple>
                    <v-card-text>
                        <div class="d-flex align-center">
                            <v-avatar color="secondary" variant="tonal" rounded>
                                <v-icon>mdi-badge-account-horizontal</v-icon>
                            </v-avatar>
                            <div class="ml-4">
                                <div class="text-subtitle-2 text-medium-emphasis">Active Plans</div>
                                <div class="text-h5 font-weight-bold">{{ stats.total_plans }}</div>
                            </div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
            <v-col cols="12" sm="6" md>
                <v-card class="rounded-lg cursor-pointer h-100" elevation="0" border @click="$router.push('/admin/posts')" v-ripple color="surface">
                    <v-card-text>
                        <div class="d-flex align-center">
                            <v-avatar color="info" variant="tonal" rounded>
                                <v-icon>mdi-post</v-icon>
                            </v-avatar>
                            <div class="ml-4">
                                <div class="text-subtitle-2 text-grey-lighten-2">Total Posts</div>
                                <div class="text-h5 font-weight-bold text-white">{{ Number(stats.total_posts).toLocaleString() }}</div>
                                <div class="d-flex mt-1 gap-1">
                                    <v-chip size="x-small" color="success" variant="tonal" v-if="stats.post_status_counts?.published">
                                        {{ stats.post_status_counts.published }} Pub
                                    </v-chip>
                                    <v-chip size="x-small" color="info" variant="tonal" v-if="stats.post_status_counts?.scheduled">
                                        {{ stats.post_status_counts.scheduled }} Sch
                                    </v-chip>
                                    <v-chip size="x-small" color="error" variant="tonal" v-if="stats.post_status_counts?.failed">
                                        {{ stats.post_status_counts.failed }} Fail
                                    </v-chip>
                                </div>
                            </div>
                        </div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-row class="mt-4">
            <v-col cols="12" md="8">
                 <v-card class="pa-4 rounded-lg h-100" border elevation="0" color="surface">
                    <div class="d-flex justify-space-between align-center mb-4">
                        <h2 class="text-subtitle-1 font-weight-bold text-white">User Growth (Last 6 Months)</h2>
                    </div>
                    <div style="height: 300px;">
                        <Line :data="growthChartData" :options="growthChartOptions" />
                    </div>
                 </v-card>
            </v-col>
            <v-col cols="12" md="4">
                 <v-card class="pa-4 rounded-lg h-100" border elevation="0" color="surface">
                    <div class="d-flex justify-space-between align-center mb-4">
                        <h2 class="text-subtitle-1 font-weight-bold text-white">Platform Distribution</h2>
                    </div>
                    <div style="height: 300px;" class="d-flex justify-center">
                        <Pie :data="platformChartData" :options="platformChartOptions" />
                    </div>
                 </v-card>
            </v-col>
        </v-row>

        <v-row class="mt-4">
            <v-col cols="12" md="6">
                <v-card class="pa-6 rounded-lg h-100" border elevation="0">
                    <div class="d-flex justify-space-between align-center mb-4">
                        <h2 class="text-h6 font-weight-bold">Recent Registrations</h2>
                        <v-btn variant="text" color="primary" to="/admin/users" size="small">View All</v-btn>
                    </div>
                    <v-list lines="two" bg-color="transparent" class="pa-0">
                        <v-list-item
                            v-for="user in recentUsers"
                            :key="user.id"
                            prepend-icon="mdi-account-circle"
                            :title="user.name"
                            :subtitle="user.email"
                            class="px-0"
                        >
                            <template v-slot:append>
                                <div class="text-caption text-medium-emphasis">
                                    {{ new Date(user.created_at).toLocaleDateString() }}
                                </div>
                            </template>
                        </v-list-item>
                        <v-list-item v-if="recentUsers.length === 0">
                            <v-list-item-title class="text-grey">No recent users</v-list-item-title>
                        </v-list-item>
                    </v-list>
                </v-card>
            </v-col>

            <v-col cols="12" md="6">
                <v-card class="pa-6 rounded-lg h-100" border elevation="0" color="grey-darken-4">
                    <div class="d-flex justify-space-between align-center mb-4">
                        <div class="d-flex align-center">
                            <v-icon color="error" class="mr-2">mdi-alert-circle</v-icon>
                            <h2 class="text-h6 font-weight-bold text-error">Issue Command Center</h2>
                        </div>
                        <v-chip color="error" size="small" variant="tonal" v-if="failedPosts.length">
                            {{ failedPosts.length }} Failed
                        </v-chip>
                    </div>
                    <v-list lines="two" bg-color="transparent" class="pa-0">
                        <v-list-item
                            v-for="post in failedPosts"
                            :key="post.id"
                            class="px-0"
                        >
                            <v-list-item-title class="font-weight-bold text-body-2">
                                {{ post.user_name }}
                            </v-list-item-title>
                            <v-list-item-subtitle class="text-truncate">
                                {{ post.content || '(No Content)' }}
                            </v-list-item-subtitle>
                            <template v-slot:append>
                                <v-btn 
                                    icon="mdi-refresh" 
                                    size="x-small" 
                                    color="error" 
                                    variant="tonal"
                                    @click="$router.push('/admin/posts')"
                                ></v-btn>
                            </template>
                        </v-list-item>
                        <v-list-item v-if="failedPosts.length === 0">
                            <v-list-item-title class="text-success">
                                <v-icon size="small" class="mr-1">mdi-check-circle</v-icon>
                                All systems operational
                            </v-list-item-title>
                        </v-list-item>
                    </v-list>
                </v-card>
            </v-col>
        </v-row>
    </v-container>
</template>

<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import apiClient from '@/api';
import { Line, Pie } from 'vue-chartjs';
import { 
    Chart as ChartJS, 
    Title, 
    Tooltip, 
    Legend, 
    LineElement, 
    CategoryScale, 
    LinearScale, 
    PointElement, 
    ArcElement 
} from 'chart.js';

ChartJS.register(Title, Tooltip, Legend, LineElement, CategoryScale, LinearScale, PointElement, ArcElement);

const loading = ref(true);
const stats = ref({
    total_users: 0,
    total_posts: 0,
    active_plans: 0,
    total_plans: 0,
    revenue_by_currency: {},
    monthly_growth: [],
    platform_stats: {},
    post_status_counts: {}
});

// Chart Data Computed Properties
const growthChartData = computed(() => ({
    labels: stats.value.monthly_growth.map(m => m.month),
    datasets: [{
        label: 'New Users',
        backgroundColor: '#D946EF',
        borderColor: '#D946EF',
        data: stats.value.monthly_growth.map(m => m.count),
        tension: 0.4
    }]
}));

const growthChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
        y: { 
            beginAtZero: true, 
            grid: { color: 'rgba(255, 255, 255, 0.05)' },
            ticks: { color: '#888' }
        },
        x: { 
            grid: { display: false },
            ticks: { color: '#888' }
        }
    }
};

const platformChartData = computed(() => {
    const labels = Object.keys(stats.value.platform_stats);
    const data = Object.values(stats.value.platform_stats);
    
    return {
        labels: labels.map(l => l.toUpperCase()),
        datasets: [{
            backgroundColor: ['#1877F2', '#E4405F', '#1DA1F2', '#0A66C2', '#FF0000', '#000000'],
            data: data
        }]
    };
});

const platformChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { 
        legend: { 
            position: 'bottom',
            labels: {
                color: '#fff',
                padding: 15,
                font: { size: 11, weight: '500' }
            }
        } 
    }
};
const health = ref({
    cpu: 0,
    ram: 0,
    disk: 0,
    checks: []
});
const recentUsers = ref([]);
const failedPosts = ref([]);
const webhookHealth = ref({ facebook: null, tiktok: null });
let interval = null;

const formatRevenue = (revenueObj) => {
    if (!revenueObj || Object.keys(revenueObj).length === 0) return '$0.00';
    
    return Object.entries(revenueObj).map(([currency, amount]) => {
        const symbol = currency === 'INR' ? '₹' : (currency === 'USD' ? '$' : currency + ' ');
        return `${symbol}${Number(amount).toLocaleString()}`;
    }).join(' + ');
};

const fetchDashboard = async () => {
    try {
        const res = await apiClient.get('/admin/dashboard');
        if (res.data.success) {
            stats.value = res.data.stats;
            recentUsers.value = res.data.recentUsers;
            failedPosts.value = res.data.failedPosts;
            webhookHealth.value = res.data.webhookHealth;
        }
    } catch (e) {
        console.error('Dashboard Load Failed', e);
    }
};

const fetchHealth = async () => {
    try {
        const res = await apiClient.get('/admin/system-health');
        if (res.data.success) {
            health.value = res.data.health;
        }
    } catch (e) {
        console.error('Health Load Failed', e);
    }
};

onMounted(() => {
    fetchDashboard();
    fetchHealth();
    loading.value = false;
    
    // Refresh stats every 30 seconds
    interval = setInterval(fetchHealth, 30000);
});

onUnmounted(() => {
    if (interval) clearInterval(interval);
});
</script>
