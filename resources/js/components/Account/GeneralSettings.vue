<template>
  <div class="general-settings">
    <v-card class="bg-transparent border-0 pa-0">
      <v-card-title class="px-0 pt-0 pb-4">
        <h3 class="text-h6 font-weight-bold text-white">General Preferences</h3>
        <p class="text-caption text-grey-darken-1">Customize your application experience.</p>
      </v-card-title>

      <v-list class="bg-transparent pa-0" density="compact">
        <!-- Appearance -->
        <v-list-item class="px-0 py-3 border-b border-white border-opacity-5">
            <div class="d-flex align-center justify-space-between w-100">
                <div class="d-flex align-center">
                    <v-icon color="primary" class="mr-3">mdi-palette-outline</v-icon>
                    <div>
                        <v-list-item-title class="text-tiny font-weight-bold text-white">Appearance</v-list-item-title>
                        <v-list-item-subtitle class="text-tiny opacity-40">Customize the look and feel</v-list-item-subtitle>
                    </div>
                </div>
                <div class="d-flex justify-end pr-4" style="width: 140px;">
                    <v-select
                        v-model="settings.theme"
                        :items="['Dark', 'Light', 'System']"
                        variant="plain"
                        density="compact"
                        hide-details
                        class="text-tiny"
                        menu-icon="mdi-chevron-down"
                        color="primary"
                    ></v-select>
                </div>
            </div>
        </v-list-item>

        <!-- Language -->
        <v-list-item class="px-0 py-3 border-b border-white border-opacity-5">
            <div class="d-flex align-center justify-space-between w-100">
                <div class="d-flex align-center">
                    <v-icon color="primary" class="mr-3">mdi-web</v-icon>
                    <div>
                        <v-list-item-title class="text-tiny font-weight-bold text-white">Language</v-list-item-title>
                        <v-list-item-subtitle class="text-tiny opacity-40">Select your preferred language</v-list-item-subtitle>
                    </div>
                </div>
                <div class="d-flex justify-end pr-4" style="width: 180px;">
                    <v-select
                        v-model="settings.language"
                        :items="['English (US)', 'Spanish', 'French', 'German']"
                        variant="plain"
                        density="compact"
                        hide-details
                        class="text-tiny"
                        menu-icon="mdi-chevron-down"
                        color="primary"
                    ></v-select>
                </div>
            </div>
        </v-list-item>

        <!-- Timezone -->
        <v-list-item class="px-0 py-3 border-b border-white border-opacity-5">
            <div class="d-flex align-center justify-space-between w-100">
                <div class="d-flex align-center">
                    <v-icon color="primary" class="mr-3">mdi-map-clock-outline</v-icon>
                    <div>
                        <v-list-item-title class="text-tiny font-weight-bold text-white">Timezone</v-list-item-title>
                        <div class="d-flex align-center">
                            <span class="text-tiny opacity-40 mr-2">Set your local time zone</span>
                            <v-chip size="x-small" color="blue" variant="tonal" class="px-1" link>
                                <v-icon start size="x-small">mdi-facebook</v-icon> Sync
                            </v-chip>
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-end pr-4" style="width: 180px;">
                    <v-select
                        v-model="settings.timezone"
                        :items="['UTC', 'Asia/Kolkata', 'America/New_York', 'Europe/London']"
                        variant="plain"
                        density="compact"
                        hide-details
                        class="text-tiny"
                        menu-icon="mdi-chevron-down"
                        color="primary"
                    ></v-select>
                </div>
            </div>
        </v-list-item>

        <!-- Date Format -->
        <v-list-item class="px-0 py-3 border-b border-white border-opacity-5">
            <div class="d-flex align-center justify-space-between w-100">
                <div class="d-flex align-center">
                    <v-icon color="primary" class="mr-3">mdi-calendar-clock-outline</v-icon>
                    <div>
                        <v-list-item-title class="text-tiny font-weight-bold text-white">Date Format</v-list-item-title>
                        <v-list-item-subtitle class="text-tiny opacity-40">Choose display format</v-list-item-subtitle>
                    </div>
                </div>
                <div class="d-flex justify-end pr-4" style="width: 180px;">
                    <v-select
                        v-model="settings.dateFormat"
                        :items="['MM/DD/YYYY', 'DD/MM/YYYY', 'YYYY-MM-DD']"
                        variant="plain"
                        density="compact"
                        hide-details
                        class="text-tiny"
                        menu-icon="mdi-chevron-down"
                        color="primary"
                    ></v-select>
                </div>
            </div>
        </v-list-item>

        <!-- Email Notifications -->
        <v-list-item class="px-0 py-3 border-b border-white border-opacity-5">
            <div class="d-flex align-center justify-space-between w-100">
                 <div class="d-flex align-center">
                    <v-icon color="primary" class="mr-3">mdi-email-outline</v-icon>
                    <div>
                        <v-list-item-title class="text-tiny font-weight-bold text-white">Email Digest</v-list-item-title>
                        <v-list-item-subtitle class="text-tiny opacity-40">Receive weekly activity summaries</v-list-item-subtitle>
                    </div>
                 </div>
                 <div class="d-flex justify-end pr-4" style="width: 140px;">
                     <v-switch color="primary" v-model="settings.emailDigest" hide-details density="compact"></v-switch>
                 </div>
            </div>
        </v-list-item>

        <!-- Desktop Notifications -->
        <v-list-item class="px-0 py-3 border-b border-white border-opacity-5">
            <div class="d-flex align-center justify-space-between w-100">
                 <div class="d-flex align-center">
                    <v-icon color="primary" class="mr-3">mdi-bell-outline</v-icon>
                    <div>
                        <v-list-item-title class="text-tiny font-weight-bold text-white">Push Notifications</v-list-item-title>
                        <v-list-item-subtitle class="text-tiny opacity-40">Get notified about new messages</v-list-item-subtitle>
                    </div>
                 </div>
                 <div class="d-flex justify-end pr-4" style="width: 140px;">
                     <v-switch color="primary" v-model="settings.pushNotifs" hide-details density="compact"></v-switch>
                 </div>
            </div>
        </v-list-item>

        <!-- HEADER: AI & Content -->
        <v-list-subheader class="px-0 text-white font-weight-bold mt-4 mb-0">AI & Content Preferences</v-list-subheader>

        <!-- Default Tone -->
        <v-list-item class="px-0 py-3 border-b border-white border-opacity-5">
            <div class="d-flex align-center justify-space-between w-100">
                <div class="d-flex align-center">
                    <v-icon color="primary" class="mr-3">mdi-magic-staff</v-icon>
                    <div>
                        <v-list-item-title class="text-tiny font-weight-bold text-white">Default Tone</v-list-item-title>
                        <v-list-item-subtitle class="text-tiny opacity-40">Set the persona for AI generation</v-list-item-subtitle>
                    </div>
                </div>
                <div class="d-flex justify-end pr-4" style="width: 180px;">
                    <v-select
                        v-model="settings.defaultTone"
                        :items="['Professional', 'Witty', 'Friendly', 'Bold', 'Luxury']"
                        variant="plain"
                        density="compact"
                        hide-details
                        class="text-tiny"
                        menu-icon="mdi-chevron-down"
                        color="primary"
                    ></v-select>
                </div>
            </div>
        </v-list-item>

        <!-- Default Model -->
        <v-list-item class="px-0 py-3 border-b border-white border-opacity-5">
            <div class="w-100">
                <div class="d-flex align-center justify-space-between w-100">
                    <div class="d-flex align-center">
                        <v-icon color="primary" class="mr-3">mdi-brain</v-icon>
                        <div>
                            <v-list-item-title class="text-tiny font-weight-bold text-white">Default Model Preference</v-list-item-title>
                            <v-list-item-subtitle class="text-tiny opacity-40">Prioritize speed or quality</v-list-item-subtitle>
                        </div>
                    </div>
                    <div class="d-flex justify-end pr-4" style="width: 180px;">
                        <v-select
                            v-model="settings.defaultModel"
                            :items="aiModels"
                            variant="plain"
                            density="compact"
                            hide-details
                            class="text-tiny"
                            menu-icon="mdi-chevron-down"
                            color="primary"
                            :loading="loadingAi"
                        ></v-select>
                    </div>
                </div>

                <v-expand-transition>
                    <div v-if="settings.defaultModel === 'Custom Model'" class="mt-3 px-2 pb-2">
                        <v-text-field
                            v-model="settings.customModelName"
                            label="Custom Model ID (e.g. llama-3-70b)"
                            variant="outlined"
                            density="compact"
                            class="mb-2 text-tiny"
                            hide-details="auto"
                            color="primary"
                        ></v-text-field>
                        <v-text-field
                            v-model="settings.customApiKey"
                            label="API Key"
                            variant="outlined"
                            density="compact"
                            class="mb-2 text-tiny"
                            hide-details="auto"
                            color="primary"
                            type="password"
                            prepend-inner-icon="mdi-key"
                        ></v-text-field>
                        <v-text-field
                            v-model="settings.customEndpoint"
                            label="API Endpoint (Base URL)"
                            variant="outlined"
                            density="compact"
                            class="text-tiny"
                            color="primary"
                            prepend-inner-icon="mdi-web"
                            hint="The server address (e.g. https://api.deepseek.com). Default: Standard Cloud."
                            persistent-hint
                        ></v-text-field>
                    </div>
                </v-expand-transition>
            </div>
        </v-list-item>

        <!-- HEADER: Work Hours -->
        <v-list-subheader class="px-0 text-white font-weight-bold mt-4 mb-0">Work Hours & Availability</v-list-subheader>

        <!-- Do Not Disturb -->
        <v-list-item class="px-0 py-3 border-b border-white border-opacity-5">
            <div class="d-flex align-center justify-space-between w-100">
                 <div class="d-flex align-center">
                    <v-icon color="primary" class="mr-3">mdi-moon-waning-crescent</v-icon>
                    <div>
                        <v-list-item-title class="text-tiny font-weight-bold text-white">Do Not Disturb</v-list-item-title>
                        <v-list-item-subtitle class="text-tiny opacity-40">Pause notifications outside work hours</v-list-item-subtitle>
                    </div>
                 </div>
                 <div class="d-flex justify-end pr-4" style="width: 140px;">
                     <v-switch color="primary" v-model="settings.dndEnabled" hide-details density="compact"></v-switch>
                 </div>
            </div>
        </v-list-item>
      </v-list>

      <div class="d-flex justify-end mt-6">
        <v-btn color="primary" rounded="pill" size="small" class="font-weight-bold px-6 text-tiny" :loading="saving" @click="saveSettings">
            Save Preferences
        </v-btn>
      </div>

       <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000" location="top">
         {{ snackbar.text }}
       </v-snackbar>
    </v-card>
  </div>
</template>

<script setup>
import { reactive, ref, onMounted } from 'vue'
import apiClient from '@/api'

const saving = ref(false)
const snackbar = reactive({ show: false, text: '', color: 'success' })

const settings = reactive({
    theme: 'Dark',
    language: 'English (US)',
    timezone: 'UTC',
    dateFormat: 'MM/DD/YYYY',
    emailDigest: true,
    pushNotifs: false,
    defaultTone: 'Professional',
    defaultModel: 'Quality (GPT-4o)',
    dndEnabled: false,
    customModelName: '',
    customApiKey: '',
    customEndpoint: ''
})

const saveSettings = () => {
    saving.value = true
    // Simulate API call
    setTimeout(() => {
        saving.value = false
        snackbar.text = 'Preferences saved successfully'
        snackbar.color = 'success'
        snackbar.show = true
    }, 800)
}

const aiModels = ref(['Custom Model'])
const loadingAi = ref(false)

const fetchAiDetails = async () => {
    loadingAi.value = true
    try {
        const res = await apiClient.get('/admin/ai-settings')
        if (res.data.success) {
            // Flatten all available models from all providers
            const models = []
            Object.keys(res.data.availableModels).forEach(provider => {
                if (res.data.configurations[provider]?.is_active) {
                     res.data.availableModels[provider].forEach(model => {
                        models.push(`${model}`) // Could prepend provider if needed
                    })
                }
            })
            // Append Custom option
            aiModels.value = [...models, 'Custom Model']
            
            // Set default if empty and not set
            if (models.length > 0 && !settings.defaultModel) {
                settings.defaultModel = models[0]
            }
        } else {
             // Fallback if API fails but we still want Custom option
             aiModels.value = ['Custom Model']
        }
    } catch (e) {
        console.error('Failed to fetch AI settings', e)
        aiModels.value = ['Custom Model']
    } finally {
        loadingAi.value = false
    }
}

onMounted(() => {
    fetchAiDetails()
})
</script>

<style scoped>
.text-tiny {
  font-size: 13px !important;
}
.width-100 {
    width: 120px;
}
</style>
