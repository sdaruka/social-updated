<template>
  <v-container fluid class="pa-6">
    <!-- Welcome Header -->
    <v-row class="mb-6">
      <v-col cols="12">
        <v-card class="pa-8 rounded-xl overflow-hidden welcome-card" elevation="0" border="white opacity-10">
          <div class="glow-overlay"></div>
          <v-row align="center">
            <v-col cols="12" md="8">
              <h1 class="text-h3 font-weight-black text-white mb-2">
                Welcome back, <span class="text-primary">{{ user?.name }}</span>!
              </h1>
              <div class="d-flex align-center flex-wrap ga-2">
                <v-chip color="primary" size="small" variant="flat" class="font-weight-bold">{{ user?.plan }} Plan</v-chip>
                <p class="text-subtitle-1 text-white opacity-60 mb-0 ml-2">
                  Your social ecosystem is growing. Engagement is up <span class="text-success font-weight-bold">+12.4%</span> this week.
                </p>
              </div>
            </v-col>
            <v-col cols="12" md="4" class="text-md-right">
              <v-btn color="primary" size="large" rounded="pill" elevation="10" class="px-8 font-weight-bold" to="/posts/create" prepend-icon="mdi-plus">
                Create Post
              </v-btn>
            </v-col>
          </v-row>
        </v-card>
      </v-col>
    </v-row>

    <!-- Main Grid -->
    <v-row>
      <!-- Left Column: Metrics & Charts -->
      <v-col cols="12" lg="8">
        <!-- Performance Metrics Grid -->
        <v-row class="mb-6">
          <v-col v-for="(stat, i) in mainMetrics" :key="i" cols="12" sm="6" md="3">
            <v-card class="pa-5 rounded-xl metric-card" border="white opacity-10">
              <div class="d-flex align-center mb-2">
                <v-icon :color="stat.color" size="20" class="mr-2">{{ stat.icon }}</v-icon>
                <span class="text-caption font-weight-bold text-white opacity-40 text-uppercase">{{ stat.label }}</span>
              </div>
              <div class="d-flex align-end justify-space-between">
                <div class="text-h4 font-weight-black text-white leading-tight">{{ formatNumber(stat.value) }}{{ stat.suffix }}</div>
                <div v-if="stat.trend" :class="stat.trend > 0 ? 'text-success' : 'text-error'" class="text-caption font-weight-bold">
                  <v-icon size="14">{{ stat.trend > 0 ? 'mdi-trending-up' : 'mdi-trending-down' }}</v-icon>
                  {{ Math.abs(stat.trend) }}%
                </div>
              </div>
            </v-card>
          </v-col>
        </v-row>

        <!-- Growth Chart Card -->
        <v-card class="rounded-xl pa-6 mb-6 chart-card" border="white opacity-10">
          <div class="d-flex justify-space-between align-center mb-6">
            <div>
              <h2 class="text-h6 font-weight-bold text-white mb-1">Audience Growth</h2>
              <p class="text-caption text-white opacity-40">Follower trends across all connected platforms</p>
            </div>
            <v-btn-toggle v-model="chartPeriod" density="compact" rounded="pill" color="primary" selected-class="primary">
              <v-btn value="7d" size="x-small">7D</v-btn>
              <v-btn value="30d" size="x-small">30D</v-btn>
              <v-btn value="90d" size="x-small">90D</v-btn>
            </v-btn-toggle>
          </div>
          <div class="chart-container" style="height: 300px;">
             <Line v-if="chartData" :data="chartData" :options="chartOptions" />
             <div v-else class="fill-height d-flex align-center justify-center border-dashed rounded-lg">
                <div class="text-center opacity-30">
                     <v-icon size="48">mdi-chart-line</v-icon>
                     <div class="text-caption mt-2 text-white">Generating growth insights...</div>
                </div>
             </div>
          </div>
        </v-card>
      </v-col>

      <!-- Right Column: Skills & Health -->
      <v-col cols="12" lg="4">
        <!-- AI Assist Quota (Skill: AI Content Gen) -->
        <v-card class="rounded-xl pa-6 mb-6 quota-card" border="white opacity-10">
          <div class="d-flex align-center justify-space-between mb-6">
            <h2 class="text-h6 font-weight-bold text-white">AI Assistant Tokens</h2>
            <v-icon color="amber" size="24">mdi-star</v-icon>
          </div>
          <div class="d-flex align-center justify-center mb-6">
            <v-progress-circular
              :model-value="aiQuotaPercent"
              :size="140"
              :width="12"
              color="primary"
            >
              <div class="text-center">
                <div class="text-h5 font-weight-black text-white">{{ statsData?.ai_usage?.current }}</div>
                <div class="text-caption text-white opacity-40">of {{ statsData?.ai_usage?.limit }} daily</div>
              </div>
            </v-progress-circular>
          </div>
          <p class="text-caption text-center text-white opacity-40 mb-4 px-4">
            AI credits reset every 24 hours. Upgrade your plan for higher limits and GPT-4 Access.
          </p>
          <v-btn block color="primary" variant="tonal" rounded="pill" size="small" class="font-weight-bold" to="/pricing">
            Upgrade Plan
          </v-btn>
        </v-card>

        <!-- Platform Health (Skill: Social Integration) -->
        <v-card class="rounded-xl pa-6 mb-6 health-card" border="white opacity-10">
          <h2 class="text-h6 font-weight-bold text-white mb-6">Platform Sync Status</h2>
          <v-list class="bg-transparent pa-0">
            <v-list-item v-for="(platform, i) in statsData?.platform_health" :key="i" class="px-0 mb-4">
              <template v-slot:prepend>
                <v-avatar size="40" class="mr-3 border-subtle">
                  <v-img v-if="platform.avatar" :src="platform.avatar"></v-img>
                  <v-icon v-else :color="getProviderColor(platform.provider)">{{ getProviderIcon(platform.provider) }}</v-icon>
                </v-avatar>
              </template>
              <v-list-item-title class="text-white font-weight-bold text-subtitle-2">{{ platform.name }}</v-list-item-title>
              <v-list-item-subtitle class="text-white opacity-40 text-caption text-capitalize">{{ platform.provider }}</v-list-item-subtitle>
              <template v-slot:append>
                <v-chip
                  :color="platform.is_active ? 'success' : 'error'"
                  size="x-small"
                  variant="flat"
                  class="font-weight-black"
                  style="height: 18px"
                >
                  {{ platform.is_active ? 'ACTIVE' : 'EXPIRED' }}
                </v-chip>
              </template>
            </v-list-item>
          </v-list>
          <v-btn block variant="outlined" color="white opacity-20" class="mt-4 rounded-pill text-white font-weight-bold text-caption" to="/social-accounts">
            Manage Connectivity
          </v-btn>
        </v-card>

        <!-- Storage Usage (Skill: Media Processing) -->
        <v-card class="rounded-xl pa-4 metric-card" border="white opacity-10">
            <div class="d-flex justify-space-between align-center mb-2">
                <span class="text-caption font-weight-bold text-white opacity-40">STORAGE USAGE</span>
                <span class="text-caption font-weight-bold text-white">{{ statsData?.storage_usage?.current }}MB / {{ statsData?.storage_usage?.limit }}MB</span>
            </div>
            <v-progress-linear
                :model-value="(statsData?.storage_usage?.current / statsData?.storage_usage?.limit) * 100"
                color="info"
                height="6"
                rounded
                class="mb-1"
            ></v-progress-linear>
        </v-card>
      </v-col>
    </v-row>
  </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import apiClient from '@/api'
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
  Filler
} from 'chart.js'
import { Line } from 'vue-chartjs'

ChartJS.register(
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
  Filler
)

const statsData = ref(null)
const user = ref(null)
const loading = ref(true)
const chartPeriod = ref('30d')

const fetchStats = async () => {
  try {
    const response = await apiClient.get('/dashboard/stats')
    statsData.value = response.data.data
    user.value = response.data.user
  } catch (err) {
    console.error('Failed to fetch dashboard stats', err)
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  fetchStats()
})

const mainMetrics = computed(() => [
  { label: 'Total Reach', value: statsData.value?.total_views || 0, icon: 'mdi-eye-outline', color: 'info', trend: 15.2 },
  { label: 'Engagement', value: statsData.value?.engagement_rate || 0, icon: 'mdi-heart-pulse', color: 'primary', trend: 8.4, suffix: '%' },
  { label: 'Audience', value: statsData.value?.total_audience || 0, icon: 'mdi-account-group-outline', color: 'success', trend: 4.1 },
  { label: 'Shared', value: statsData.value?.total_shares || 0, icon: 'mdi-share-variant-outline', color: 'warning', trend: -2.3 },
])

const aiQuotaPercent = computed(() => {
    if (!statsData.value?.ai_usage?.limit) return 0
    return (statsData.value.ai_usage.current / statsData.value.ai_usage.limit) * 100
})

// Chart Configuration
const chartData = computed(() => {
    return {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul'],
        datasets: [
            {
                label: 'Followers',
                backgroundColor: 'rgba(224, 0, 108, 0.1)',
                borderColor: '#e0006c',
                pointBackgroundColor: '#e0006c',
                pointBorderColor: '#fff',
                fill: true,
                tension: 0.4,
                data: [4000, 4500, 5100, 5800, 6200, 7100, 8500]
            }
        ]
    }
})

const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: {
            backgroundColor: 'rgba(15, 10, 30, 0.9)',
            titleColor: '#fff',
            bodyColor: 'rgba(255,255,255,0.7)',
            padding: 12,
            boxPadding: 4,
            usePointStyle: true,
            borderColor: 'rgba(255,255,255,0.1)',
            borderWidth: 1
        }
    },
    scales: {
        x: {
            grid: { display: false },
            ticks: { color: 'rgba(255,255,255,0.4)', font: { size: 10 } }
        },
        y: {
            grid: { color: 'rgba(255,255,255,0.05)' },
            ticks: { color: 'rgba(255,255,255,0.4)', font: { size: 10 } }
        }
    }
}

const formatNumber = (num) => {
  if (num >= 1000000) return (num / 1000000).toFixed(1) + 'M'
  if (num >= 1000) return (num / 1000).toFixed(1) + 'K'
  return num
}

const getProviderIcon = (provider) => {
    switch(provider) {
        case 'facebook': return 'mdi-facebook'
        case 'instagram': return 'mdi-instagram'
        case 'twitter': return 'mdi-twitter'
        case 'linkedin': return 'mdi-linkedin'
        case 'youtube': return 'mdi-youtube'
        case 'tiktok': return 'mdi-music-note'
        default: return 'mdi-share-variant'
    }
}

const getProviderColor = (provider) => {
    switch(provider) {
        case 'facebook': return '#1877F2'
        case 'instagram': return '#E4405F'
        case 'twitter': return '#ffffff'
        case 'google': return '#FF0000'
        case 'youtube': return '#FF0000'
        case 'linkedin': return '#0A66C2'
        case 'tiktok': return '#ffffff'
        default: return 'primary'
    }
}
</script>

<style scoped>
.welcome-card {
  background: linear-gradient(135deg, rgba(224, 0, 108, 0.05) 0%, rgba(15, 12, 18, 1) 100%);
  position: relative;
}

.glow-overlay {
  position: absolute;
  top: -50%;
  right: -20%;
  width: 80%;
  height: 200%;
  background: radial-gradient(circle at center, rgba(224, 0, 108, 0.08) 0%, transparent 70%);
  transform: rotate(-15deg);
  pointer-events: none;
}

.metric-card {
    background: rgba(255, 255, 255, 0.03);
    backdrop-filter: blur(10px);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.5) !important;
}

.metric-card:hover {
    background: rgba(255, 255, 255, 0.05);
    transform: translateY(-4px);
    box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.7) !important;
}

.chart-card, .quota-card, .health-card {
    background: rgba(255, 255, 255, 0.02);
    backdrop-filter: blur(10px);
    box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.5) !important;
}

.border-dashed {
    border: 1px dashed rgba(255,255,255,0.1);
}

.border-subtle {
    border: 1px solid rgba(255,255,255,0.05);
}

:deep(.v-btn-group--density-compact) {
    height: 28px;
}
</style>

