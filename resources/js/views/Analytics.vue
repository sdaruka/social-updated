<template>
  <v-container fluid class="pa-0">
    <!-- Header & Date Filter -->
    <v-row>
      <v-col cols="12">
        <v-card class="rounded-xl pa-2 mb-4" elevation="0" border="white opacity-10">
          <div class="d-flex align-center overflow-x-auto no-scrollbar gap-2 px-1">
            <!-- Date Filter Groups -->
            <div class="d-flex align-center gap-1 shrink-0">
              <v-btn-toggle
                v-model="dateRange"
                mandatory
                rounded="lg"
                color="primary"
                variant="outlined"
                density="compact"
                class="bg-white-subtle"
                style="height: 32px;"
              >
                <v-btn value="7" class="text-caption font-weight-bold" style="min-width: 40px; height: 32px">7D</v-btn>
                <v-btn value="30" class="text-caption font-weight-bold" style="min-width: 40px; height: 32px">30D</v-btn>
                <v-btn value="month" class="text-caption font-weight-bold" style="min-width: 60px; height: 32px">MONTH</v-btn>
              </v-btn-toggle>

              <div class="d-flex align-center gap-1 ml-2">
                <v-text-field
                  v-model="customStartDate"
                  type="date"
                  density="compact"
                  variant="outlined"
                  hide-details
                  rounded="lg"
                  class="bg-white-subtle tiny-input"
                  style="width: 110px;"
                ></v-text-field>
                <v-text-field
                  v-model="customEndDate"
                  type="date"
                  density="compact"
                  variant="outlined"
                  hide-details
                  rounded="lg"
                  class="bg-white-subtle tiny-input"
                  style="width: 110px"
                ></v-text-field>
                <v-btn
                  color="indigo-darken-1"
                  rounded="lg"
                  density="compact"
                  class="font-weight-bold text-caption px-2"
                  style="height: 32px"
                  @click="applyCustomDates"
                >
                  Apply
                </v-btn>
              </div>
            </div>

            <v-spacer></v-spacer>

            <!-- Action Buttons -->
            <div class="d-flex align-center gap-1 shrink-0">
              <v-btn
                color="cyan"
                variant="outlined"
                rounded="lg"
                density="compact"
                class="font-weight-bold text-caption px-2"
                prepend-icon="mdi-refresh"
                style="height: 32px"
                :loading="loading"
                @click="fetchData"
              >
                Sync
              </v-btn>
              <v-btn
                color="success"
                variant="outlined"
                rounded="lg"
                density="compact"
                class="font-weight-bold text-caption px-2"
                prepend-icon="mdi-download"
                style="height: 32px"
                @click="downloadCSV"
              >
                Export
              </v-btn>
            </div>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Stats Grid -->
    <v-row class="mb-6">
      <v-col v-for="(stat, key) in displayStats" :key="key" cols="6" md="3">
        <v-card 
          class="rounded-xl pa-5 h-100 clickable-card" 
          elevation="0" 
          border="white opacity-5"
          @click="navigateTo(stat.link)"
          v-ripple="!!stat.link"
        >
          <div class="d-flex align-center mb-4">
            <v-avatar :color="stat.color + '18'" size="32" class="mr-3" rounded="lg">
              <v-icon :color="stat.color" size="18">{{ stat.icon }}</v-icon>
            </v-avatar>
            <span class="text-caption font-weight-bold text-white opacity-60 text-uppercase letter-spacing-1">
              {{ stat.label }}
            </span>
          </div>
          <div class="d-flex align-center justify-space-between mt-auto">
            <div class="d-flex align-end gap-2">
              <div class="text-h4 font-weight-black text-white">{{ formatValue(stat.value, stat.format) }}</div>
              <div v-if="stat.suffix" class="text-caption text-white opacity-40 mb-1">{{ stat.suffix }}</div>
            </div>
            
            <div v-if="stat.sparkline?.length" style="width: 80px; height: 30px;">
               <svg v-if="stat.sparkline" viewBox="0 0 100 30" class="sparkline">
                  <path 
                    :d="getSparklinePath(stat.sparkline)" 
                    fill="none" 
                    :stroke="stat.color" 
                    stroke-width="2.5" 
                    stroke-linecap="round" 
                    stroke-linejoin="round"
                    class="sparkline-path"
                  />
               </svg>
            </div>
          </div>

          <div class="text-caption font-weight-bold mt-2 d-flex align-center" :class="stat.trend >= 0 ? 'text-success' : 'text-error'" v-if="stat.trend !== undefined">
            <v-icon size="14" class="mr-1">{{ stat.trend >= 0 ? 'mdi-trending-up' : 'mdi-trending-down' }}</v-icon>
            {{ Math.abs(stat.trend) }}% <span class="text-white opacity-20 ml-1 font-weight-regular">vs last period</span>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Charts Row -->
    <v-row class="mb-6">
      <v-col cols="12" lg="8">
        <v-card class="rounded-xl pa-6 h-100" elevation="0" border="white opacity-10">
          <div class="text-subtitle-1 font-weight-bold text-white mb-6">Engagement Over Time</div>
          <div style="height: 350px">
            <Line v-if="chartData.labels" :data="chartData" :options="lineOptions" />
            <div v-else class="d-flex align-center justify-center fill-height">
              <v-progress-circular indeterminate color="primary"></v-progress-circular>
            </div>
          </div>
        </v-card>
      </v-col>
      <v-col cols="12" lg="4">
        <v-card class="rounded-xl pa-6 h-100" elevation="0" border="white opacity-10">
          <div class="text-subtitle-1 font-weight-bold text-white mb-6">Audience Distribution</div>
          <div style="height: 300px" class="d-flex align-center justify-center">
             <Doughnut v-if="doughnutData.labels" :data="doughnutData" :options="doughnutOptions" />
          </div>
          <div class="mt-4 text-center text-caption text-white opacity-40">
            Follower split across connected platforms.
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Deep Dive: Platforms & Best Time -->
    <v-row class="mb-6">
      <!-- Platform Breakdown -->
      <v-col cols="12" lg="6">
        <v-card class="rounded-xl overflow-hidden h-100" elevation="0" border="white opacity-10">
          <v-card-title class="pa-6 border-bottom border-white opacity-50 text-subtitle-1 font-weight-bold text-white">
            Platform Performance
          </v-card-title>
          <v-table class="bg-transparent">
            <thead>
              <tr>
                <th class="text-left text-white opacity-40 font-weight-bold text-uppercase text-caption">Platform</th>
                <th class="text-center text-white opacity-40 font-weight-bold text-uppercase text-caption">Reach</th>
                <th class="text-center text-white opacity-40 font-weight-bold text-uppercase text-caption">Eng. Rate</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in platformStats" :key="p.name" class="hover-row">
                <td class="py-3">
                  <div class="d-flex align-center">
                    <v-icon :color="getProviderColor(p.name.toLowerCase())" size="20" class="mr-3">mdi-{{ p.name.toLowerCase() }}</v-icon>
                    <span class="text-white font-weight-bold">{{ p.name }}</span>
                  </div>
                </td>
                <td class="text-center text-white">{{ formatValue(p.reach, 'short') }}</td>
                <td class="text-center">
                  <v-chip :color="p.engagement_rate > 1 ? 'success' : 'warning'" size="x-small" variant="flat" class="font-weight-bold">
                    {{ p.engagement_rate }}%
                  </v-chip>
                </td>
              </tr>
               <tr v-if="platformStats.length === 0">
                <td colspan="3" class="text-center py-8 text-white opacity-20">No platform data.</td>
              </tr>
            </tbody>
          </v-table>
        </v-card>
      </v-col>

      <!-- Best Time Heatmap -->
      <v-col cols="12" lg="6">
        <v-card class="rounded-xl pa-6 h-100" elevation="0" border="white opacity-10">
          <div class="d-flex align-center justify-space-between mb-4">
             <div class="text-subtitle-1 font-weight-bold text-white">Best Time to Post</div>
             <div class="d-flex align-center gap-2">
                <div class="text-caption text-white opacity-40">Less</div>
                <div class="d-flex gap-1">
                   <div style="width: 10px; height: 10px; background: rgba(217, 70, 239, 0.1); border-radius: 2px;"></div>
                   <div style="width: 10px; height: 10px; background: rgba(217, 70, 239, 0.4); border-radius: 2px;"></div>
                   <div style="width: 10px; height: 10px; background: rgba(217, 70, 239, 0.8); border-radius: 2px;"></div>
                   <div style="width: 10px; height: 10px; background: #D946EF; border-radius: 2px;"></div>
                </div>
                <div class="text-caption text-white opacity-40">More</div>
             </div>
          </div>
          
          <div class="heatmap-grid" v-if="bestTimeData.length === 7">
             <!-- Hours Header -->
             <div class="heatmap-header"></div> <!-- Spacer -->
             <div v-for="h in 24" :key="'h'+h" class="text-caption text-center text-white opacity-60 font-weight-bold" style="font-size: 9px;">
               {{ (h-1) % 4 === 0 ? formatHour(h-1) : '' }}
             </div>

             <!-- Rows -->
             <template v-for="(dayRow, dIndex) in bestTimeData" :key="'d'+dIndex">
                <div class="text-caption text-right pr-2 text-white opacity-60 font-weight-bold" style="font-size: 10px; line-height: 20px;">
                   {{ ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'][dIndex] }}
                </div>
                <div 
                   v-for="(score, hIndex) in dayRow" 
                   :key="'c'+dIndex+'-'+hIndex" 
                   class="heatmap-cell"
                   v-tooltip="`${['Sun','Mon','Tue','Wed','Thu','Fri','Sat'][dIndex]} ${formatHour(hIndex)}: ${score} engagements`"
                   :style="{
                      backgroundColor: `rgba(217, 70, 239, ${Math.min(score / 50, 1)})`,
                      opacity: score > 0 ? 1 : 0.05
                   }"
                ></div>
             </template>
          </div>
          <div v-else class="fill-height d-flex align-center justify-center text-white opacity-20">
             Not enough data for heatmap.
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Top Posts -->
    <v-row>
      <v-col cols="12">
        <v-card class="rounded-xl overflow-hidden" elevation="0" border="white opacity-10">
          <v-card-title class="pa-6 border-bottom border-white opacity-10 text-subtitle-1 font-weight-bold text-white">
            Top Performing Posts
          </v-card-title>
          <v-table class="bg-transparent">
            <thead>
              <tr>
                <th class="text-left text-white opacity-40 font-weight-bold text-uppercase text-caption" style="width: 35%; min-width: 250px">Post</th>
                <th class="text-center text-white opacity-40 font-weight-bold text-uppercase text-caption">Platform</th>
                <th class="text-center text-white opacity-40 font-weight-bold text-uppercase text-caption">Date</th>
                <th class="text-center text-white opacity-40 font-weight-bold text-uppercase text-caption">Views</th>
                <th class="text-right text-white opacity-40 font-weight-bold text-uppercase text-caption">Engagement</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="post in topPosts" :key="post.id" class="hover-row">
                <td class="py-4">
                  <div class="d-flex align-center">
                    <v-avatar 
                        size="44" 
                        rounded="lg" 
                        class="mr-3 bg-white-subtle"
                    >
                      <v-img v-if="post.media?.length" :src="post.media[0].thumbnail_url || post.media[0].url" cover></v-img>
                      <v-icon v-else color="white opacity-20">mdi-text-box-outline</v-icon>
                    </v-avatar>
                    <div class="overflow-hidden" style="max-width: 350px">
                      <div 
                        class="text-subtitle-2 font-weight-bold text-white text-truncate"
                      >
                        {{ post.title || post.content[0]?.content || 'Post' }}
                      </div>
                      <div class="text-caption text-white opacity-40 text-truncate" v-if="post.content && post.content[0]?.content">
                        {{ post.content[0].content }}
                      </div>
                    </div>
                  </div>
                </td>
                <td class="text-center">
                  <div class="d-flex justify-center align-center h-100">
                    <div class="d-flex align-center gap-1">
                      <template v-for="p in (post.detected_platforms || post.platforms || [])" :key="p">
                          <v-tooltip location="top" v-if="post.permalinks && post.permalinks[p]">
                              <template v-slot:activator="{ props }">
                                  <div 
                                      v-bind="props"
                                      class="clickable-icon-wrapper d-flex align-center justify-center rounded-circle"
                                      @click="openExternal(post.permalinks[p])"
                                  >
                                      <v-icon 
                                          :color="getProviderColor(p)" 
                                          size="20" 
                                      >
                                          mdi-{{ p }}
                                      </v-icon>
                                  </div>
                              </template>
                              <span>Open in {{ p.charAt(0).toUpperCase() + p.slice(1) }}</span>
                          </v-tooltip>
                          <div v-else class="pa-2">
                             <v-icon :color="getProviderColor(p)" size="18">mdi-{{ p }}</v-icon>
                          </div>
                      </template>
                      
                      <template v-if="(!post.platforms || post.platforms.length === 0) && !post.detected_platforms && post.results">
                          <div v-for="(v, k) in post.results" :key="k" class="pa-2">
                               <v-icon v-if="k !== 'errors'" :color="getProviderColor(k)" size="18">mdi-{{ k }}</v-icon>
                          </div>
                      </template>
                    </div>
                  </div>
                </td>
                <td class="text-center text-white text-caption opacity-60">
                  {{ formatDate(post.created_at) }}
                </td>
                <td class="text-center">
                  <div class="text-subtitle-2 font-weight-bold text-white">{{ formatValue(post.calculated_stats.views, 'commas') }}</div>
                </td>
                <td class="text-right">
                  <v-chip color="success" size="x-small" variant="flat" class="font-weight-bold px-3" style="min-width: 32px; justify-content: center;">
                    {{ formatValue(post.engagement, 'commas') }}
                  </v-chip>
                </td>
              </tr>
              <tr v-if="topPosts.length === 0">
                <td colspan="5" class="text-center py-12 text-white opacity-20">No data available for this period.</td>
              </tr>
            </tbody>
          </v-table>
        </v-card>
      </v-col>
    </v-row>
  </v-container>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import axios from 'axios'
import dayjs from 'dayjs'
import {
  Chart as ChartJS,
  Title,
  Tooltip,
  Legend,
  LineElement,
  PointElement,
  LinearScale,
  CategoryScale,
  ArcElement,
  Filler
} from 'chart.js'
import { Line, Doughnut } from 'vue-chartjs'

ChartJS.register(
  Title,
  Tooltip,
  Legend,
  LineElement,
  PointElement,
  LinearScale,
  CategoryScale,
  ArcElement,
  Filler
)

const router = useRouter()
const loading = ref(true)
const dateRange = ref('30')
const customStartDate = ref(dayjs().subtract(29, 'day').format('YYYY-MM-DD'))
const customEndDate = ref(dayjs().format('YYYY-MM-DD'))
const stats = ref({})
const topPosts = ref([])
const chartData = ref({})
const doughnutData = ref({})
const platformStats = ref([])
const bestTimeData = ref([])

const displayStats = computed(() => [
  { label: 'Total Posts', value: stats.value.total_posts || 0, trend: stats.value.total_posts_trend || 0, icon: 'mdi-file-document-multiple', color: '#6366F1', format: 'commas', sparkline: stats.value.sparklines?.posts || [], link: '/posts' },
  { label: 'Published', value: stats.value.published || 0, trend: stats.value.published_trend || 0, icon: 'mdi-check-circle-outline', color: '#10B981', format: 'commas', link: '/posts?status=published' },
  { label: 'Scheduled', value: stats.value.scheduled || 0, icon: 'mdi-clock-outline', color: '#F59E0B', format: 'commas', link: '/posts?status=scheduled' },
  { label: 'Avg. Engagement', value: stats.value.avg_engagement || 0, trend: stats.value.avg_engagement_trend || 0, icon: 'mdi-chart-line', color: '#06B6D4', format: 'percent', suffix: '(Avg)', sparkline: stats.value.sparklines?.engagement || [] },
  { label: 'Total Reach', value: stats.value.total_reach || 0, trend: stats.value.total_reach_trend || 0, icon: 'mdi-account-group-outline', color: '#0EA5E9', format: 'commas' },
  { label: 'Total Views', value: stats.value.total_views || 0, trend: stats.value.total_views_trend || 0, icon: 'mdi-eye-outline', color: '#22C55E', format: 'commas', sparkline: stats.value.sparklines?.views || [] },
  { label: 'Total Likes', value: stats.value.total_likes || 0, trend: stats.value.total_likes_trend || 0, icon: 'mdi-heart-outline', color: '#EF4444', format: 'commas' },
  { label: 'Comments', value: stats.value.total_comments || 0, trend: stats.value.total_comments_trend || 0, icon: 'mdi-comment-outline', color: '#8B5CF6', format: 'commas' },
])

const navigateTo = (path) => {
  if (path) router.push(path)
}

const openExternal = (url) => {
  if (url) window.open(url, '_blank')
}

const fetchData = async () => {
  loading.value = true
  try {
    let start, end
    
    if (dateRange.value === 'month') {
      start = dayjs().startOf('month').format('YYYY-MM-DD')
      end = dayjs().format('YYYY-MM-DD')
    } else if (dateRange.value === 'custom') {
      start = customStartDate.value
      end = customEndDate.value
    } else {
      start = dayjs().subtract(parseInt(dateRange.value) - 1, 'day').format('YYYY-MM-DD')
      end = dayjs().format('YYYY-MM-DD')
    }
    
    // Update custom date refs to match chosen range for consistency if not already custom
    if (dateRange.value !== 'custom') {
      customStartDate.value = start
      customEndDate.value = end
    }

    const response = await axios.get('/api/v1/analytics', {
      params: { start_date: start, end_date: end }
    })
    
    const data = response.data.data || response.data // Handle standardized wrapper

    stats.value = data.stats
    topPosts.value = data.top_posts
    chartData.value = data.chart_data
    platformStats.value = Object.values(data.platform_stats || {})
    bestTimeData.value = data.best_time_data || []
    
    // Process doughnut data locally
    const providers = {}
    data.chart_data.datasets.forEach(ds => {
      providers[ds.provider] = (providers[ds.provider] || 0) + ds.data.reduce((a, b) => a + b, 0)
    })
    
    doughnutData.value = {
      labels: Object.keys(providers).map(p => p.charAt(0).toUpperCase() + p.slice(1)),
      datasets: [{
        data: Object.values(providers),
        backgroundColor: Object.keys(providers).map(p => getProviderColor(p)),
        borderWidth: 0
      }]
    }
  } catch (err) {
    console.error('Analytics fetch failed', err)
  } finally {
    loading.value = false
  }
}

const downloadCSV = () => {
  const start = dayjs().subtract(parseInt(dateRange.value) - 1, 'day').format('YYYY-MM-DD')
  const end = dayjs().format('YYYY-MM-DD')
  const url = `/api/v1/analytics/export?start_date=${start}&end_date=${end}`
  window.open(url, '_blank')
}

const applyCustomDates = () => {
  dateRange.value = 'custom'
  fetchData()
}

onMounted(fetchData)
watch(dateRange, fetchData)

const lineOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: {
      display: true,
      position: 'top',
      align: 'end',
      labels: { color: 'rgba(255,255,255,0.5)', boxWidth: 10, usePointStyle: true }
    },
    tooltip: {
      mode: 'index',
      intersect: false,
      backgroundColor: '#1E1E2E',
      titleColor: '#fff',
      bodyColor: '#fff',
      borderColor: 'rgba(255,255,255,0.1)',
      borderWidth: 1
    }
  },
  scales: {
    x: { display: true, grid: { display: false }, ticks: { color: 'rgba(255,255,255,0.3)' } },
    y: { display: true, grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: 'rgba(255,255,255,0.3)' } }
  }
}

const doughnutOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { position: 'bottom', labels: { color: 'rgba(255,255,255,0.5)', usePointStyle: true } }
  },
  cutout: '75%'
}

const getProviderColor = (p) => {
  const colors = { facebook: '#1877F2', instagram: '#E4405F', youtube: '#FF0000', tiktok: '#000000', linkedin: '#0A66C2' }
  return colors[p] || '#666'
}

const formatValue = (val, format) => {
  if (format === 'percent') return val + '%'
  if (format === 'short') {
    if (val >= 1000000) return (val / 1000000).toFixed(1) + 'M'
    if (val >= 1000) return (val / 1000).toFixed(1) + 'K'
    return val
  }
  return val.toLocaleString()
}

const formatDate = (date) => dayjs(date).format('MMM D, YYYY')

const formatHour = (h) => {
  if (h === 0) return '12a'
  if (h === 12) return '12p'
  return h > 12 ? (h - 12) + 'p' : h + 'a'
}

const getSparklinePath = (data) => {
  if (!data || data.length < 2) return ''
  const max = Math.max(...data) || 1
  const min = Math.min(...data)
  const range = max - min || 1
  
  const width = 100
  const height = 30
  const step = width / (data.length - 1)
  
  return data.map((val, i) => {
    const x = i * step
    const y = height - ((val - min) / range) * height
    return `${i === 0 ? 'M' : 'L'} ${x.toFixed(2)} ${y.toFixed(2)}`
  }).join(' ')
}

</script>

<style scoped>
.bg-white-subtle {
  background: rgba(255, 255, 255, 0.03) !important;
}
.letter-spacing-1 {
  letter-spacing: 0.1em;
}
.hover-row:hover {
  background: rgba(255, 255, 255, 0.02);
}
.clickable-card {
  cursor: pointer;
  transition: all 0.2s ease-in-out;
}
.clickable-card:hover {
  background: rgba(255, 255, 255, 0.06) !important;
  transform: translateY(-2px);
  border-color: rgba(255, 255, 255, 0.2) !important;
}
.clickable-icon-wrapper {
  cursor: pointer;
  width: 44px;
  height: 44px;
  transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
}
.clickable-icon-wrapper:hover {
  background: rgba(255, 255, 255, 0.08);
  transform: scale(1.1);
  filter: drop-shadow(0 0 8px rgba(217, 70, 239, 0.3));
}
.clickable-icon-wrapper:active {
  transform: scale(0.95);
}
.no-scrollbar {
  -ms-overflow-style: none;
  scrollbar-width: none;
}
.no-scrollbar::-webkit-scrollbar {
  display: none;
}
:deep(.v-table) {
  background: transparent !important;
}
.heatmap-grid {
  display: grid;
  grid-template-columns: 40px repeat(24, 1fr);
  gap: 4px;
  align-items: center;
}
.heatmap-cell {
  aspect-ratio: 0.8;
  border-radius: 2px;
  transition: all 0.2s;
}
.heatmap-cell:hover {
  transform: scale(1.2);
  z-index: 10;
  box-shadow: 0 0 10px rgba(217, 70, 239, 0.5);
}
.sparkline-path {
  stroke-dasharray: 200;
  stroke-dashoffset: 200;
  animation: draw 2s ease forwards;
}
@keyframes draw {
  to {
    stroke-dashoffset: 0;
  }
}
</style>
