<template>
  <v-container fluid class="pa-6">
    <!-- Page Header & Quota -->
    <v-row class="mb-6" align="center">
      <v-col cols="12" md="6">
        <h1 class="text-h4 font-weight-black text-white mb-1">Social Ecosystem</h1>
        <p class="text-subtitle-2 text-white opacity-40">Manage your digital presence and sync health across platforms.</p>
      </v-col>
      <v-col cols="12" md="6" class="text-md-right">
        <v-card class="d-inline-flex pa-4 rounded-xl bg-white-subtle" border="white opacity-10" elevation="0">
          <div class="mr-6">
            <div class="text-caption font-weight-bold text-white opacity-30 text-uppercase">Connected</div>
            <div class="text-h5 font-weight-black text-white">{{ stats.current }} <span class="text-caption opacity-30">/ {{ stats.limit }}</span></div>
          </div>
          <v-divider vertical class="mx-2 opacity-10"></v-divider>
          <div class="ml-6 mr-4">
             <div class="text-caption font-weight-bold text-white opacity-30 text-uppercase">Avg Health</div>
             <div class="text-h5 font-weight-black text-success">{{ averageHealth }}%</div>
          </div>
          <v-progress-circular
            :model-value="averageHealth"
            :color="getHealthColor(averageHealth)"
            size="48"
            width="4"
          ></v-progress-circular>
        </v-card>
      </v-col>
    </v-row>

    <v-row>
      <!-- Platforms Grid -->
      <v-col cols="12" lg="8">
        <v-card class="rounded-xl overflow-hidden bg-transparent" elevation="0">
          <v-tabs
            v-model="activeTab"
            class="mb-6"
            density="compact"
            color="primary"
            align-tabs="start"
          >
            <v-tab value="all">
              <v-icon size="20" class="mr-1">mdi-view-grid-outline</v-icon>
              <span class="text-tiny font-weight-black">ALL</span>
            </v-tab>
            <v-tab 
              v-for="(config, provider) in providerConfig" 
              :key="provider"
              v-show="hasAccountsFor(provider)"
              :value="provider"
              class="px-3"
            >
              <v-tooltip activator="parent" location="top">{{ config.label }}</v-tooltip>
              <v-icon size="24" :color="(config.color && config.color !== '#000000') ? config.color : 'white'">
                {{ config.icon || 'mdi-share-variant' }}
              </v-icon>
            </v-tab>
          </v-tabs>

          <v-divider class="mb-6 opacity-10"></v-divider>

          <div v-if="loading">
             <v-row v-for="i in 3" :key="i" class="mb-4">
                <v-col cols="12">
                   <v-skeleton-loader type="list-item-avatar-two-line" class="rounded-xl bg-white-subtle"></v-skeleton-loader>
                </v-col>
             </v-row>
          </div>

          <div v-else-if="Object.keys(groupedFilteredAccounts).length === 0" class="text-center py-16 bg-white-subtle rounded-xl border-dashed">
             <v-icon size="64" color="white opacity-10" class="mb-4">mdi-link-variant-off</v-icon>
             <h3 class="text-h6 text-white opacity-40 font-weight-bold">No active connections</h3>
             <p class="text-caption text-white opacity-30">Your social network is currently offline. Connect a platform to begin.</p>
          </div>

          <div v-else v-for="(accounts, provider) in groupedFilteredAccounts" :key="provider" class="mb-10">
             <div class="d-flex align-center mb-4 px-2">
                <v-avatar 
                  :style="{ backgroundColor: providerConfig[provider]?.bg || providerConfig[provider]?.color }"
                  size="24" 
                  class="mr-3 shadow-lg"
                >
                   <v-icon color="white" size="14">{{ providerConfig[provider]?.icon || 'mdi-share-variant' }}</v-icon>
                </v-avatar>
                <div class="text-tiny font-weight-black text-white opacity-60 text-uppercase letter-spacing-1">{{ providerConfig[provider]?.label || provider }}</div>
                <v-spacer></v-spacer>
                <div class="text-tiny font-weight-bold text-white opacity-20 text-uppercase letter-spacing-1">{{ accounts.length }} Connections</div>
             </div>
             
             <v-row dense>
                <v-col v-for="account in accounts" :key="account.id" cols="12" class="mb-2">
                  <v-card class="pa-4 rounded-xl account-card" border="white opacity-10" elevation="0">
                    <div class="d-flex align-center">
                      <!-- Avatar & Identity -->
                      <div class="d-flex align-center mr-6" style="min-width: 200px;">
                        <v-avatar size="44" class="mr-4 border-subtle glass-avatar">
                          <v-img 
                              v-if="account.avatar" 
                              :src="'/proxy/attachment?url=' + encodeURIComponent(account.avatar)"
                              @error="account.avatar = null"
                          ></v-img>
                          <v-icon v-else color="white" class="opacity-20">mdi-account-circle</v-icon>
                          <div v-if="providerConfig[account.provider]" class="provider-badge border-subtle" :style="{ background: providerConfig[account.provider].color || 'primary' }">
                            <v-icon size="8" :color="['#ffffff', '#FFFFFF', '#000000'].includes(providerConfig[account.provider].color) ? (providerConfig[account.provider].color === '#000000' ? 'white' : 'black') : 'white'">
                              {{ providerConfig[account.provider].icon || 'mdi-share-variant' }}
                            </v-icon>
                          </div>
                        </v-avatar>
                        <div class="overflow-hidden">
                          <div class="text-subtitle-2 font-weight-bold text-white d-flex align-center text-no-wrap overflow-hidden text-truncate">
                            {{ account.name }}
                            <v-icon v-if="account.is_active && !account.is_expired" color="success" size="12" class="ml-1">mdi-check-decagram</v-icon>
                            <v-tooltip v-if="account.is_expired" location="top" text="Authentication Lost. Please reconnect.">
                              <template v-slot:activator="{ props }">
                                <v-icon v-bind="props" color="error" size="14" class="ml-1 pulse-animation">mdi-alert-circle</v-icon>
                              </template>
                            </v-tooltip>
                          </div>
                          <div class="text-tiny text-white opacity-40 text-capitalize leading-tight">Last sync {{ account.last_sync_human }}</div>
                          <v-btn v-if="account.needs_reconnect" size="x-small" color="error" variant="tonal" class="mt-1 px-2 font-weight-black" style="height: 18px; font-size: 0.6rem;" @click="connectPlatform(account.provider)">
                            RECONNECT
                          </v-btn>
                        </div>
                      </div>

                      <!-- Followers -->
                      <div class="mr-8 text-center" style="min-width: 80px;">
                        <div class="text-tiny font-weight-bold text-white opacity-30 text-uppercase mb-1">Followers</div>
                        <div class="d-flex align-center justify-center">
                           <span class="text-subtitle-2 font-weight-black text-white mr-1">{{ formatNumber(account.follower_count) }}</span>
                           <span v-if="account.follower_delta !== 0" :class="account.follower_delta > 0 ? 'text-success' : 'text-error'" class="text-tiny font-weight-black">
                              {{ account.follower_delta > 0 ? '↑' : '↓' }}{{ Math.abs(account.follower_delta) }}
                           </span>
                        </div>
                      </div>

                       <!-- Health Progress -->
                       <div class="flex-grow-1 mx-4" style="max-width: 180px;">
                         <v-tooltip location="top" offset="10">
                           <template v-slot:activator="{ props }">
                             <div v-bind="props" class="cursor-help">
                               <div class="d-flex justify-space-between align-center mb-1">
                                  <div class="text-tiny font-weight-bold text-white opacity-30 text-uppercase">Sync Health</div>
                                  <span class="text-tiny font-weight-black text-white">{{ account.sync_health }}%</span>
                               </div>
                               <v-progress-linear
                                 :model-value="account.sync_health"
                                 :color="getHealthColor(account.sync_health)"
                                 height="4"
                                 rounded
                               ></v-progress-linear>
                             </div>
                           </template>
                           <div class="text-center">
                             <div class="font-weight-bold">{{ account.health_reason }}</div>
                             <div class="text-caption opacity-70">Calculated based on sync frequency and auth status</div>
                           </div>
                         </v-tooltip>
                       </div>

                      <v-spacer></v-spacer>

                      <!-- Status & Actions -->
                      <div class="d-flex align-center">
                         <v-chip size="x-small" :color="account.is_active ? 'success' : 'warning'" variant="tonal" class="font-weight-black text-uppercase px-2 mr-4 hidden-sm-and-down">
                           {{ account.is_active ? 'Active' : 'Paused' }}
                         </v-chip>

                         <div class="mr-2">
                           <v-tooltip location="top" offset="10">
                             <template v-slot:activator="{ props }">
                               <v-switch
                                 v-bind="props"
                                 v-model="account.is_active"
                                 color="success"
                                 density="compact"
                                 hide-details
                                 @change="toggleAccount(account)"
                               ></v-switch>
                             </template>
                             {{ account.is_active ? 'Status: Active' : 'Status: Paused' }}
                           </v-tooltip>
                         </div>

                         <div class="d-flex align-center ga-1">
                            <v-tooltip location="top" text="Edit Identity">
                              <template v-slot:activator="{ props }">
                                <v-btn 
                                  v-bind="props"
                                  icon="mdi-pencil" 
                                  variant="text" 
                                  size="36" 
                                  color="white"
                                  class="rounded-lg"
                                  @click="openEditModal(account)"
                                ></v-btn>
                              </template>
                            </v-tooltip>

                            <v-tooltip location="top" text="Refresh Stats">
                              <template v-slot:activator="{ props }">
                                <v-btn 
                                  v-bind="props"
                                  icon="mdi-refresh" 
                                  variant="text" 
                                  size="36" 
                                  color="white"
                                  class="rounded-lg"
                                  :loading="refreshingId === account.id"
                                  @click="refreshStats(account)"
                                ></v-btn>
                              </template>
                            </v-tooltip>

                            <v-tooltip location="top" text="Reconnect">
                              <template v-slot:activator="{ props }">
                                <v-btn 
                                  v-bind="props"
                                  icon="mdi-connection" 
                                  variant="text" 
                                  size="36" 
                                  :color="account.needs_reconnect ? 'error' : 'white'"
                                  class="rounded-lg"
                                  @click="connectPlatform(account.provider)"
                                ></v-btn>
                              </template>
                            </v-tooltip>

                            <v-tooltip location="top" text="Disconnect">
                              <template v-slot:activator="{ props }">
                                <v-btn 
                                  v-bind="props"
                                  icon="mdi-link-off" 
                                  variant="text" 
                                  size="36" 
                                  color="error"
                                  class="rounded-lg"
                                  @click="promptDelete(account)"
                                ></v-btn>
                              </template>
                            </v-tooltip>
                         </div>
                      </div>
                    </div>
                  </v-card>
                </v-col>
             </v-row>
          </div>
        </v-card>
      </v-col>

      <!-- Connect Sidebar -->
      <v-col cols="12" lg="4">
        <v-card class="pa-6 rounded-xl connect-card" border="white opacity-10" elevation="0">
          <h2 class="text-h6 font-weight-bold text-white mb-2">Amplify Reach</h2>
          <p class="text-caption text-white opacity-40 mb-6">Connect more platforms to utilize cross-platform AI distribution.</p>
          
          <v-row dense>
            <v-col v-for="provider in connectProviders" :key="provider.id" cols="4">
               <v-hover v-slot="{ isHovering, props }">
                  <v-card
                    v-bind="props"
                    class="pa-4 rounded-xl text-center cursor-pointer transition-all border-subtle"
                    :class="isHovering ? 'bg-white-subtle' : 'bg-transparent'"
                    elevation="0"
                    @click="connectPlatform(provider.id)"
                  >
                    <v-icon :color="provider.color" size="32">{{ provider.icon }}</v-icon>
                    <div class="text-tiny font-weight-bold text-white mt-2">{{ provider.name }}</div>
                  </v-card>
               </v-hover>
            </v-col>
          </v-row>

          <v-divider class="my-6 opacity-10"></v-divider>

          <div class="pa-4 rounded-xl bg-primary-subtle border-primary-subtle d-flex align-center">
             <v-icon color="primary" class="mr-3">mdi-shield-check-outline</v-icon>
             <div>
                <div class="text-caption font-weight-bold text-white">Bank-Grade Security</div>
                <div class="text-tiny text-white opacity-40 leading-tight">We use official OAuth2 protocols. Your passwords are never stored.</div>
             </div>
          </div>
        </v-card>

        <!-- Skill Insights -->
        <v-card class="pa-6 rounded-xl mt-6 bg-white-subtle" border="white opacity-10" elevation="0">
          <h3 class="text-subtitle-2 font-weight-bold text-white mb-4 text-uppercase letter-spacing-1">Skill Insights</h3>
          <div class="d-flex align-center mb-3">
             <v-icon color="amber" size="18" class="mr-3">mdi-robot</v-icon>
             <div class="text-caption text-white opacity-60">AI Drafting active for <span class="text-white font-weight-bold">6/6</span> accounts</div>
          </div>
          <div class="d-flex align-center mb-0">
             <v-icon color="info" size="18" class="mr-3">mdi-chart-timeline-variant</v-icon>
             <div class="text-caption text-white opacity-60">Best-time scheduling active</div>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Edit Modal (Simplified) -->
    <v-dialog v-model="editDialog" max-width="400">
      <v-card class="rounded-xl pa-5 bg-background shadow-2xl" border="white opacity-10">
        <h3 class="text-h6 font-weight-bold text-white mb-4">Identity Settings</h3>
        <v-text-field
          v-model="activeAccount.name"
          label="Internal Label"
          variant="outlined"
          color="primary"
          density="comfortable"
          persistent-hint
          hint="Customize how this handle appears in your workflow."
        ></v-text-field>
        <v-card-actions class="px-0 pt-6">
          <v-spacer></v-spacer>
          <v-btn variant="text" @click="editDialog = false" class="text-white opacity-50">Cancel</v-btn>
          <v-btn color="primary" variant="flat" rounded="pill" class="px-6 font-weight-bold" @click="saveAccountName">Save</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Disconnect Confirmation Dialog (Skill: Product & UX - Step 9) -->
    <v-dialog v-model="disconnectDialog" max-width="400">
      <v-card class="rounded-xl border-subtle glass-card pa-4">
        <div class="text-center mb-4 text-h5 font-weight-black text-white">Disconnect?</div>
        <div class="text-center text-body-2 text-white opacity-70 mb-8">
          This will stop all synchronization for <strong>{{ accountToDelete?.name }}</strong>. 
          You can reconnect it anytime, but scheduled posts may be affected.
        </div>
        <div class="d-flex ga-3">
          <v-btn block variant="tonal" class="rounded-lg" @click="disconnectDialog = false">Cancel</v-btn>
          <v-btn block color="error" variant="flat" class="rounded-lg font-weight-black" @click="confirmDelete">Disconnect</v-btn>
        </div>
      </v-card>
    </v-dialog>

    <v-snackbar
      v-model="snackbar.show"
      :color="snackbar.color"
      location="top"
      class="font-weight-bold"
    >
      {{ snackbar.text }}
      
      <template v-slot:actions>
        <v-btn
          color="white"
          variant="text"
          @click="snackbar.show = false"
        >
          Close
        </v-btn>
      </template>
    </v-snackbar>
  </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import apiClient from '@/api'
import dayjs from 'dayjs'
import relativeTime from 'dayjs/plugin/relativeTime'

dayjs.extend(relativeTime)

const accounts = ref([])
const providerConfig = ref({})
const stats = ref({ current: 0, limit: 0 })
const loading = ref(true)
const activeTab = ref('all')
const editDialog = ref(false)
const disconnectDialog = ref(false)
const activeAccount = ref({})
const accountToDelete = ref(null)
const snackbar = ref({
  show: false,
  text: '',
  color: 'success'
})

const connectProviders = [
  { name: 'Facebook', id: 'facebook', icon: 'mdi-facebook', color: '#1877F2' },
  { name: 'Instagram', id: 'instagram', icon: 'mdi-instagram', color: '#E4405F' },
  { name: 'YouTube', id: 'google', icon: 'mdi-youtube', color: '#FF0000' },
  { name: 'LinkedIn', id: 'linkedin', icon: 'mdi-linkedin', color: '#0A66C2' },
  { name: 'X', id: 'twitter', icon: 'mdi-twitter', color: '#ffffff' },
  { name: 'TikTok', id: 'tiktok', icon: 'mdi-music-note', color: '#ffffff' },
]

const fetchAccounts = async () => {
  try {
    const response = await apiClient.get('/social-accounts')
    accounts.value = response.data.accounts
    providerConfig.value = response.data.provider_config
    
    // Ensure premium branding mapping
    Object.keys(providerConfig.value).forEach(key => {
      const config = providerConfig.value[key]
      if (key === 'google') {
        config.icon = 'mdi-youtube'
        config.color = '#FF0000'
        config.label = 'YouTube'
      }
      
      // Calculate soft background if not present
      if (!config.bg && config.color) {
        if (['#ffffff', '#FFFFFF'].includes(config.color)) {
          config.bg = 'rgba(255, 255, 255, 0.1)'
        } else {
          config.bg = config.color + '1a' // Add 10% opacity in hex
        }
      }
    })
    
    stats.value = response.data.limits
  } catch (err) {
    console.error('Failed to fetch accounts', err)
    // Show error toast or alert if possible, for now at least stop loading
  } finally {
    loading.value = false
  }
}

onMounted(fetchAccounts)

const averageHealth = computed(() => {
  if (accounts.value.length === 0) return 0
  const sum = accounts.value.reduce((acc, curr) => acc + curr.sync_health, 0)
  return Math.round(sum / accounts.value.length)
})

const filteredAccounts = computed(() => {
  return activeTab.value === 'all' 
    ? accounts.value 
    : accounts.value.filter(a => a.provider === activeTab.value)
})

const groupedFilteredAccounts = computed(() => {
  const grouped = {}
  filteredAccounts.value.forEach(a => {
    if (!grouped[a.provider]) grouped[a.provider] = []
    grouped[a.provider].push(a)
  })
  return grouped
})

const hasAccountsFor = (provider) => {
  return accounts.value.some(a => a.provider === provider)
}

const openEditModal = (account) => {
  activeAccount.value = { ...account }
  editDialog.value = true
}

const saveAccountName = async () => {
  try {
    await apiClient.put(`/social-accounts/${activeAccount.value.id}`, {
      name: activeAccount.value.name
    })
    const index = accounts.value.findIndex(a => a.id === activeAccount.value.id)
    if (index !== -1) accounts.value[index].name = activeAccount.value.name
    editDialog.value = false
  } catch (err) {
    console.error('Update failed', err)
  }
}

const toggleAccount = async (account) => {
  try {
    const response = await apiClient.post(`/social-accounts/${account.id}/toggle`)
    account.is_active = response.data.is_active
    // Re-fetch health/status
    fetchAccounts()
  } catch (err) {
    console.error('Toggle failed', err)
  }
}

const promptDelete = (account) => {
  accountToDelete.value = account
  disconnectDialog.value = true
}

const confirmDelete = async () => {
  if (!accountToDelete.value) return
  
  try {
    await apiClient.delete(`/social-accounts/${accountToDelete.value.id}`)
    accounts.value = accounts.value.filter(a => a.id !== accountToDelete.value.id)
    disconnectDialog.value = false
    accountToDelete.value = null
    fetchAccounts() // Re-fetch accounts to update any related stats/UI
  } catch (err) {
    console.error('Failed to delete account', err)
  }
}

const refreshingId = ref(null)

const showMessage = (text, color = 'success') => {
  snackbar.value = {
    show: true,
    text,
    color
  }
}

const refreshStats = async (account) => {
  refreshingId.value = account.id
  try {
    const response = await apiClient.post(`/social-accounts/${account.id}/refresh`)
    if (response.data.success) {
      // Update local stats immediately
      account.follower_count = response.data.stats.follower_count
      account.follower_delta = response.data.stats.follower_delta
      account.last_sync_human = 'Just now'
      showMessage('Stats refreshed successfully')
    }
  } catch (err) {
    console.error('Failed to refresh stats', err)
    showMessage('Failed to refresh stats', 'error')
  } finally {
    refreshingId.value = null
  }
}

const connectPlatform = async (provider) => {
  try {
    loading.value = true
    const response = await apiClient.get('/social-accounts/auth/init', {
      params: { provider }
    })
    
    if (response.data.auth_url) {
      window.location.href = response.data.auth_url
    }
  } catch (err) {
    console.error('Failed to initiate auth', err)
    showMessage('Failed to connect to provider', 'error')
    loading.value = false
  }
}

const formatNumber = (num) => {
  if (num >= 1000000) return (num / 1000000).toFixed(1) + 'M'
  if (num >= 1000) return (num / 1000).toFixed(1) + 'K'
  return num
}

const getHealthColor = (score) => {
   if (score >= 90) return 'success'
   if (score >= 60) return 'warning'
   return 'error'
}
</script>

<style scoped>
.bg-white-subtle {
  background: rgba(255, 255, 255, 0.03) !important;
}
.bg-black-subtle {
  background: rgba(0, 0, 0, 0.1) !important;
}
.bg-primary-subtle {
  background: rgba(224, 0, 108, 0.05) !important;
}
.border-subtle {
  border: 1px solid rgba(255, 255, 255, 0.05) !important;
}
.border-primary-subtle {
  border: 1px solid rgba(224, 0, 108, 0.1) !important;
}
.border-dashed {
  border: 2px dashed rgba(255, 255, 255, 0.05) !important;
}

.account-card {
  background: rgba(255, 255, 255, 0.03);
  backdrop-filter: blur(10px);
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.5) !important;
}
.account-card:hover {
  background: rgba(255, 255, 255, 0.05);
  transform: translateY(-4px);
  border-color: rgba(255, 255, 255, 0.2) !important;
  box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.7) !important;
}

.connect-card {
  background: linear-gradient(180deg, rgba(255,255,255,0.03) 0%, rgba(255,255,255,0) 100%);
  box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.5) !important;
}

.glass-avatar {
  background: rgba(255, 255, 255, 0.05);
  position: relative;
  overflow: visible !important;
}

.provider-badge {
  position: absolute;
  bottom: -2px;
  right: -2px;
  width: 18px;
  height: 18px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2px solid #0f0c12;
}

.text-tiny {
  font-size: 0.7rem;
}

.letter-spacing-1 {
  letter-spacing: 0.1em;
}

.transition-all {
  transition: all 0.2s ease-in-out;
}

.action-btn {
  background: rgba(255, 255, 255, 0);
  transition: all 0.2s ease;
}
.action-btn:hover {
  background: rgba(255, 255, 255, 0.05) !important;
  color: white !important;
}

.pulse-animation {
  animation: pulse 2s infinite;
}

@keyframes pulse {
  0% { opacity: 1; transform: scale(1); }
  50% { opacity: 0.5; transform: scale(1.2); }
  100% { opacity: 1; transform: scale(1); }
}

:deep(.v-window__container) {
  height: auto !important;
}
</style>
