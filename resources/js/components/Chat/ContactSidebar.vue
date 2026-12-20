<template>
  <v-navigation-drawer
    v-model="show"
    location="right"
    temporary
    width="280"
    class="contact-sidebar border-l"
  >
    <div class="d-flex flex-column h-100 bg-white">
      <!-- Header -->
      <div class="pa-2 d-flex align-center justify-space-between">
        <v-btn 
          size="x-small" 
          color="primary" 
          variant="flat" 
          :loading="saving"
          @click="saveContact"
          class="text-caption font-weight-bold"
        >SAVE</v-btn>
        <v-btn icon="mdi-close" variant="text" size="x-small" density="compact" @click="show = false" color="grey-darken-2"></v-btn>
      </div>

      <!-- Profile Section -->
      <div class="px-3 pb-3 text-center border-b">
        <v-avatar size="64" class="mb-2 border elevation-1">
          <v-img :src="participant?.avatar || '/images/default-avatar.png'" cover></v-img>
        </v-avatar>
        <h3 class="text-body-2 font-weight-bold mb-0 text-grey-darken-4">{{ participant?.name }}</h3>
        <div class="d-flex align-center justify-center mb-3">
          <v-icon size="12" :color="platformColor" class="mr-1">mdi-{{ platform }}</v-icon>
          <span class="text-caption text-grey-darken-1 capitalize" style="font-size: 0.65rem;">{{ platform }}</span>
        </div>

        <div class="d-flex justify-center gap-3">
          <v-btn icon="mdi-email-outline" variant="outlined" size="x-small" color="primary" density="compact"></v-btn>
          <v-btn icon="mdi-cancel" variant="outlined" size="x-small" color="error" density="compact"></v-btn>
        </div>
      </div>

      <!-- Content -->
      <div class="flex-grow-1 overflow-y-auto pa-3 bg-grey-lighten-5">
        <!-- Connected To -->
        <v-card variant="flat" class="mb-3 rounded-lg border bg-white overflow-hidden" elevation="0">
          <v-card-text class="pa-2 d-flex align-center gap-3">
             <v-avatar size="32" color="grey-lighten-4" border>
               <v-icon size="16" :color="platformColor">mdi-{{ platform }}</v-icon>
             </v-avatar>
             <div class="overflow-hidden" style="line-height: 1.2;">
               <div class="text-caption text-grey-darken-1 font-weight-bold" style="font-size: 0.55rem; letter-spacing: 0.1em;">CHANNEL</div>
               <div class="text-caption font-weight-bold text-truncate text-grey-darken-4" style="font-size: 0.7rem;">{{ socialAccount?.name }}</div>
             </div>
          </v-card-text>
        </v-card>

        <!-- Dynamic Sections -->
        <v-expansion-panels v-model="panels" multiple variant="accordion" class="custom-panels">
          
          <v-expansion-panel elevation="0" class="border-b-0">
            <v-expansion-panel-title class="py-1 px-0 min-h-0">
               <template v-slot:default="{ expanded }">
                 <div class="d-flex align-center">
                    <v-icon size="16" color="primary" class="mr-2">mdi-account-box-outline</v-icon>
                    <span class="font-weight-bold text-grey-darken-4" style="font-size: 0.75rem;">Contact Info</span>
                 </div>
               </template>
            </v-expansion-panel-title>
            <v-expansion-panel-text class="pa-0">
               <div class="contact-fields pt-1">
                 <div class="mb-2">
                   <div class="d-flex align-center justify-space-between">
                     <span class="text-overline text-grey-darken-1 font-weight-bold" style="font-size: 0.55rem;">EMAIL</span>
                     <v-btn icon="mdi-pencil" size="x-small" variant="text" density="compact" color="grey" style="font-size: 10px;"></v-btn>
                   </div>
                   <v-text-field 
                     v-model="form.participant_email" 
                     placeholder="Add Email" 
                     variant="outlined" 
                     density="compact" 
                     hide-details 
                     class="tiny-input"
                   ></v-text-field>
                 </div>
                 <div class="mb-2">
                   <div class="text-overline text-grey-darken-1 font-weight-bold mb-0" style="font-size: 0.55rem;">PHONE</div>
                   <v-text-field v-model="form.participant_phone" placeholder="Add Phone" variant="outlined" density="compact" hide-details class="tiny-input"></v-text-field>
                 </div>
                 <div>
                   <div class="text-overline text-grey-darken-1 font-weight-bold mb-0" style="font-size: 0.55rem;">LOCATION</div>
                   <v-text-field v-model="form.participant_location" placeholder="Add Location" variant="outlined" density="compact" hide-details class="tiny-input"></v-text-field>
                 </div>
               </div>
            </v-expansion-panel-text>
          </v-expansion-panel>

          <v-expansion-panel elevation="0">
            <v-expansion-panel-title class="py-1 px-0 min-h-0">
              <div class="d-flex align-center">
                <v-icon size="16" color="cyan" class="mr-2">mdi-tag-outline</v-icon>
                <span class="font-weight-bold text-grey-darken-4" style="font-size: 0.75rem;">Labels</span>
              </div>
            </v-expansion-panel-title>
            <v-expansion-panel-text class="pa-0">
               <v-chip-group column class="mt-1">
                 <v-chip size="x-small" closable class="text-caption font-weight-bold" style="font-size: 0.65rem;">Lead</v-chip>
                 <v-chip size="x-small" variant="outlined" color="primary" class="text-caption font-weight-bold" style="font-size: 0.65rem;">+ Add Label</v-chip>
               </v-chip-group>
            </v-expansion-panel-text>
          </v-expansion-panel>

          <v-expansion-panel elevation="0">
            <v-expansion-panel-title class="py-1 px-0 min-h-0">
              <div class="d-flex align-center">
                <v-icon size="16" color="amber-darken-2" class="mr-2">mdi-note-edit-outline</v-icon>
                <span class="font-weight-bold text-grey-darken-4" style="font-size: 0.75rem;">Notes</span>
              </div>
            </v-expansion-panel-title>
             <v-expansion-panel-text class="pa-0">
                <v-textarea v-model="form.notes" placeholder="Add internal notes..." variant="outlined" density="compact" hide-details rows="2" class="tiny-input mt-2"></v-textarea>
             </v-expansion-panel-text>
          </v-expansion-panel>

        </v-expansion-panels>
      </div>

      <!-- Footer -->
      <div class="pa-2 border-t bg-white text-center">
        <div class="text-overline text-grey-darken-1 font-weight-bold" style="font-size: 0.55rem;">UID: {{ conversationId }}</div>
      </div>
    </div>
  </v-navigation-drawer>
</template>

<script setup>
import { ref, computed } from 'vue'

const props = defineProps({
  modelValue: Boolean,
  participant: Object,
  platform: String,
  socialAccount: Object,
  conversationId: [String, Number],
  email: String
})

const emit = defineEmits(['update:modelValue', 'saved'])

const show = computed({
  get: () => props.modelValue,
  set: (val) => emit('update:modelValue', val)
})

const panels = ref([0, 1, 2])
const saving = ref(false)

const form = ref({
  participant_email: props.email || props.participant?.email || '',
  participant_phone: props.participant?.phone || '',
  participant_location: props.participant?.location || '',
  notes: props.participant?.notes || ''
})

// Update form when props change
import { watch } from 'vue'
import axios from '@/api'

watch(() => props.participant, (newP) => {
  if (newP) {
    form.value = {
      participant_email: props.email || newP.email || '',
      participant_phone: newP.phone || '',
      participant_location: newP.location || '',
      notes: newP.notes || ''
    }
  }
}, { immediate: true })

const saveContact = async () => {
  if (!props.conversationId) return
  saving.value = true
  try {
    const response = await axios.post(`/chat/${props.conversationId}/contact`, form.value)
    if (response.data.success) {
      emit('saved', response.data.data)
    }
  } catch (error) {
    console.error('Failed to save contact:', error)
  } finally {
    saving.value = false
  }
} 

const platformColor = computed(() => {
    switch (props.platform) {
        case 'facebook': return '#1877F2'
        case 'instagram': return '#E1306C'
        case 'youtube': return '#FF0000'
        case 'tiktok': return '#ff0050'
        case 'linkedin': return '#0A66C2'
        default: return 'grey'
    }
})
</script>

<style scoped>
.contact-sidebar {
  box-shadow: -4px 0 12px rgba(0,0,0,0.05) !important;
}

.capitalize {
  text-transform: capitalize;
}

.custom-panels :deep(.v-expansion-panel) {
  background: transparent !important;
  border-bottom: 1px solid rgba(0,0,0,0.05) !important;
}

.custom-panels :deep(.v-expansion-panel-title) {
  min-height: 64px !important;
  padding: 16px 0 !important;
  color: #212121 !important; /* Force dark text */
}

.custom-panels :deep(.v-expansion-panel-title__overlay) {
  display: none;
}

.custom-panels :deep(.v-expansion-panel-text__wrapper) {
  padding: 8px 0 16px 0 !important;
}

.tiny-input :deep(.v-field__input) {
  font-size: 0.7rem !important;
  min-height: 28px !important;
  padding: 4px 8px !important;
  line-height: 1.2 !important;
  color: #212121 !important;
}

.tiny-input :deep(.v-field__outline__start),
.tiny-input :deep(.v-field__outline__end),
.tiny-input :deep(.v-field__outline__notch) {
  border-color: rgba(0,0,0,0.15) !important;
}

.contact-fields .text-overline {
   letter-spacing: 0.05em !important;
   line-height: 1.2 !important;
}
</style>
