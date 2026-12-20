<template>
  <v-dialog v-model="dialog" max-width="800" persistent>
    <v-card class="rounded-xl overflow-hidden glass-card border-subtle">
      <v-toolbar color="transparent" class="px-2 border-bottom border-opacity-10">
        <v-toolbar-title class="text-h6 font-weight-bold text-white">
          Import from Social Media
        </v-toolbar-title>
        <v-btn icon="mdi-close" variant="text" color="white" @click="closeModal"></v-btn>
      </v-toolbar>

      <v-card-text class="pa-0" style="height: 500px; overflow-y: auto;">
        <!-- Step 1: Select Account -->
        <div v-if="step === 1" class="pa-6">
          <p class="text-body-1 text-grey mb-6">Select a connected account to browse media.</p>
          
          <v-layout v-if="loadingAccounts" class="d-flex justify-center align-center py-12">
             <v-progress-circular indeterminate color="primary"></v-progress-circular>
          </v-layout>

          <v-row v-else>
            <v-col
              v-for="account in accounts"
              :key="account.id"
              cols="12"
              sm="6"
              md="4"
            >
              <v-card
                @click="selectAccount(account)"
                class="rounded-lg pa-4 cursor-pointer hover-card border-subtle h-100"
                :class="{'selected-card': selectedAccount?.id === account.id}"
                variant="outlined"
              >
                 <div class="d-flex align-center gap-3">
                    <v-avatar :image="account.avatar" size="48">
                        <v-img :src="account.avatar" :alt="account.name"></v-img>
                    </v-avatar>
                    <div>
                        <div class="font-weight-bold text-white">{{ account.name }}</div>
                        <div class="text-caption text-capitalize" :class="getProviderColor(account.provider)">
                            {{ account.provider }}
                        </div>
                    </div>
                 </div>
              </v-card>
            </v-col>
          </v-row>
        </div>

        <!-- Step 2: Browse Media -->
        <div v-else-if="step === 2" class="pa-6">
           <div class="d-flex align-center justify-space-between mb-4">
              <v-btn variant="text" prepend-icon="mdi-arrow-left" color="white" @click="step = 1">
                  Back to Accounts
              </v-btn>
              <div class="text-caption text-grey">
                  Browsing {{ selectedAccount?.name }}
              </div>
           </div>

           <v-layout v-if="loadingMedia" class="d-flex justify-center align-center py-12">
             <v-progress-circular indeterminate color="primary"></v-progress-circular>
           </v-layout>

           <div v-else-if="mediaItems.length === 0" class="text-center py-12">
              <p class="text-grey">No media found for this account.</p>
           </div>

           <v-row v-else>
              <v-col
                v-for="item in mediaItems"
                :key="item.id"
                cols="6"
                md="4"
              >
                 <v-card
                   class="rounded-lg overflow-hidden cursor-pointer hover-card border-subtle position-relative"
                   @click="selectMedia(item)"
                   :class="{'selected-card': selectedMedia?.id === item.id}"
                 >
                    <v-img
                      :src="item.thumbnail_url || '/images/video-placeholder.jpg'"
                      height="140"
                      cover
                    >
                       <div v-if="selectedMedia?.id === item.id" class="overlay-selected d-flex align-center justify-center">
                           <v-icon color="white" size="40">mdi-check-circle</v-icon>
                       </div>
                    </v-img>
                    <div class="pa-2 text-caption text-white text-truncate">
                        {{ item.caption || 'Untitled' }}
                    </div>
                 </v-card>
              </v-col>
           </v-row>
        </div>
      </v-card-text>

      <v-card-actions class="bg-surface-darken-1 pa-4 border-top border-opacity-10">
         <v-spacer></v-spacer>
         <v-btn
           variant="text"
           color="white"
           @click="closeModal"
         >
           Cancel
         </v-btn>
         <v-btn
           v-if="step === 2"
           color="primary"
           variant="flat"
           rounded="pill"
           class="px-6 font-weight-bold"
           :disabled="!selectedMedia"
           :loading="importing"
           @click="importMedia"
         >
           Import Selected
         </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import apiClient from '@/api'

const props = defineProps({
  modelValue: Boolean
})

const emit = defineEmits(['update:modelValue', 'imported'])

const dialog = computed({
  get: () => props.modelValue,
  set: (value) => emit('update:modelValue', value)
})

const step = ref(1)
const accounts = ref([])
const mediaItems = ref([])
const selectedAccount = ref(null)
const selectedMedia = ref(null)
const loadingAccounts = ref(false)
const loadingMedia = ref(false)
const importing = ref(false)

onMounted(() => {
    fetchAccounts()
})

const fetchAccounts = async () => {
    loadingAccounts.value = true
    try {
        const response = await apiClient.get('/social-accounts')
        // Filter for supported providers only
        accounts.value = response.data.accounts.filter(acc => 
            ['facebook', 'instagram', 'youtube', 'tiktok', 'google'].includes(acc.provider)
        )
    } catch (err) {
        console.error('Failed to fetch accounts', err)
    } finally {
        loadingAccounts.value = false
    }
}

const selectAccount = async (account) => {
    selectedAccount.value = account
    step.value = 2
    loadingMedia.value = true
    mediaItems.value = []
    
    try {
        const response = await apiClient.get('/media/import/list', {
            params: { account_id: account.id }
        })
        mediaItems.value = response.data
    } catch (err) {
        console.error('Failed to fetch media list', err)
        alert('Failed to fetch media: ' + (err.response?.data?.error || err.message))
        step.value = 1
    } finally {
        loadingMedia.value = false
    }
}

const selectMedia = (item) => {
    selectedMedia.value = item
}

const importMedia = async () => {
    if (!selectedAccount.value || !selectedMedia.value) return

    importing.value = true
    try {
        const response = await apiClient.post('/media/import', {
            account_id: selectedAccount.value.id,
            media_id: selectedMedia.value.id
        })
        
        emit('imported', response.data.media)
        closeModal()
    } catch (err) {
        console.error('Import failed', err)
        alert('Import failed: ' + (err.response?.data?.message || err.message))
    } finally {
        importing.value = false
    }
}

const closeModal = () => {
    dialog.value = false
    step.value = 1
    selectedAccount.value = null
    selectedMedia.value = null
    mediaItems.value = []
}

const getProviderColor = (provider) => {
    const colors = {
        facebook: 'text-blue',
        instagram: 'text-pink',
        youtube: 'text-red',
        tiktok: 'text-black', // or white depending on theme, handle safely
        google: 'text-red',
        twitter: 'text-blue-lighten-2',
        linkedin: 'text-blue-darken-2'

    }
    return colors[provider] || 'text-grey'
}

</script>

<style scoped>
.glass-card {
    background: rgba(20, 20, 20, 0.95);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255, 255, 255, 0.1);
}
.border-subtle {
    border: 1px solid rgba(255, 255, 255, 0.1);
}
.bg-surface-darken-1 {
    background: rgba(0, 0, 0, 0.3);
}
.hover-card {
    transition: all 0.2s ease;
}
.hover-card:hover {
    background: rgba(255, 255, 255, 0.05);
    transform: translateY(-2px);
}
.selected-card {
    border-color: rgb(var(--v-theme-primary)) !important;
    background: rgba(var(--v-theme-primary), 0.1) !important;
}
.overlay-selected {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(var(--v-theme-primary), 0.4);
}
</style>
