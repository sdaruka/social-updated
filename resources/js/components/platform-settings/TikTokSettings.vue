<template>
  <div>
    <v-textarea
      v-model="localVersion.content"
      label="TikTok Caption"
      variant="outlined"
      rows="4"
      color="primary"
      counter="2200"
      bg-color="rgba(0,0,0,0.2)"
      class="premium-input mb-4"
    ></v-textarea>
    
      <!-- Unified TikTok Settings Panel -->
    <div class="bg-surface-lighten-1 rounded-lg pa-4 mb-4 border border-opacity-10 mt-2">
        <v-row>
            <!-- Col 1: Privacy -->
            <v-col cols="12" md="6" class="border-e border-opacity-10">
                <div class="text-caption font-weight-bold mb-2">Privacy Level</div>
                <v-select
                  v-model="localVersion.privacy_level"
                  :items="privacyOptions"
                  item-title="label"
                  item-value="value"
                  variant="outlined"
                  density="compact"
                  bg-color="rgba(0,0,0,0.2)"
                  class="premium-input text-caption"
                  hide-details
                  menu-icon="mdi-chevron-down"
                  single-line
                ></v-select>
            </v-col>

              <!-- Col 2: Interactions -->
            <v-col cols="12" md="6" class="pl-md-4">
                <div class="text-caption font-weight-bold mb-2">Interactions</div>
                <div class="d-flex flex-column gap-1">
                    <v-switch 
                      :model-value="!localVersion.disable_comment" 
                      @update:model-value="v => localVersion.disable_comment = !v" 
                      color="success" 
                      density="compact" 
                      hide-details 
                      inset
                      style="transform: scale(0.9); transform-origin: left center;"
                      class="mb-n2"
                  >
                      <template v-slot:label>
                          <span class="text-caption font-weight-bold" style="font-size: 10px !important;">Allow Comments</span>
                      </template>
                  </v-switch>
                  <v-switch 
                      :model-value="!localVersion.disable_duet" 
                      @update:model-value="v => localVersion.disable_duet = !v" 
                      color="success" 
                      density="compact" 
                      hide-details 
                      inset
                      style="transform: scale(0.9); transform-origin: left center;"
                      class="mb-n2"
                  >
                      <template v-slot:label>
                          <span class="text-caption font-weight-bold" style="font-size: 10px !important;">Allow Duet</span>
                      </template>
                  </v-switch>
                  <v-switch 
                      :model-value="!localVersion.disable_stitch" 
                      @update:model-value="v => localVersion.disable_stitch = !v" 
                      color="success" 
                      density="compact" 
                      hide-details 
                      inset
                      style="transform: scale(0.9); transform-origin: left center;"
                  >
                      <template v-slot:label>
                          <span class="text-caption font-weight-bold" style="font-size: 10px !important;">Allow Stitch</span>
                      </template>
                  </v-switch>
                </div>
            </v-col>
        </v-row>
    </div>

      <!-- Content Disclosure Section -->
    <div class="bg-surface-lighten-1 rounded-lg pa-4 mb-4 border border-opacity-10">
          <div class="text-caption font-weight-bold mb-2">Content Disclosure</div>
          
          <!-- Disclosure Toggle -->
          <v-switch
          v-model="localVersion.disclose_video_content"
          color="primary"
          density="compact"
          hide-details
          inset
          style="transform: scale(0.9); transform-origin: left center;"
          class="mb-2"
        >
            <template v-slot:label>
              <div>
                  <div class="text-caption font-weight-bold">Disclose post content</div>
                  <div class="text-caption text-grey" style="line-height: 1.2;">Let others know this post promotes a brand, product or service.</div>
              </div>
            </template>
        </v-switch>

        <!-- Sub Options -->
        <v-expand-transition>
          <div v-if="localVersion.disclose_video_content" class="ml-4 pl-4 border-start border-opacity-25 mb-4">
              <v-checkbox
                  v-model="localVersion.brand_organic_toggle"
                  color="primary"
                  density="compact"
                  hide-details
                  class="mb-1"
                  style="transform: scale(0.9); transform-origin: left center;"
              >
                    <template v-slot:label>
                      <div>
                          <div class="text-caption font-weight-bold">Your brand</div>
                          <div class="text-caption text-grey" style="line-height: 1.2;">You are promoting yourself. Classified as Brand Organic.</div>
                      </div>
                    </template>
              </v-checkbox>
              <!-- Info Label for Brand -->
                <div v-if="localVersion.brand_organic_toggle && !localVersion.branded_content_toggle" class="d-flex align-center gap-1 ml-7 mb-2">
                    <v-icon size="12" color="purple-accent-2">mdi-information</v-icon>
                    <span class="text-purple-accent-2 font-weight-bold" style="font-size: 10px;">Your photo/video will be labeled as "Promotional content"</span>
                </div>

              <v-checkbox
                  v-model="localVersion.branded_content_toggle"
                  color="primary"
                  density="compact"
                  hide-details
                  style="transform: scale(0.9); transform-origin: left center;"
              >
                    <template v-slot:label>
                      <div>
                          <div class="text-caption font-weight-bold">Branded content</div>
                          <div class="text-caption text-grey" style="line-height: 1.2;">You are promoting a third party. Classified as Branded Content.</div>
                      </div>
                    </template>
              </v-checkbox>
                <!-- Info Label for Branded -->
                <div v-if="localVersion.branded_content_toggle" class="d-flex align-center gap-1 ml-7 mb-2">
                    <v-icon size="12" color="purple-accent-2">mdi-information</v-icon>
                    <span class="text-purple-accent-2 font-weight-bold" style="font-size: 10px;">Your photo/video will be labeled as "Paid partnership"</span>
                </div>

              <v-alert
                  v-if="!localVersion.brand_organic_toggle && !localVersion.branded_content_toggle"
                  type="error"
                  variant="text"
                  density="compact"
                  class="mt-1 ml-6 text-caption py-0"
              >
                  Selection required.
              </v-alert>
          </div>
        </v-expand-transition>

          <!-- AI Toggle -->
          <v-switch
          v-model="localVersion.ai_generated_content"
          color="primary"
          density="compact"
          hide-details
          inset
          style="transform: scale(0.9); transform-origin: left center;"
        >
            <template v-slot:label>
              <div>
                  <div class="text-caption font-weight-bold">AI-generated content</div>
                  <div class="text-caption text-grey" style="line-height: 1.2;">Label as AI-generated content.</div>
              </div>
            </template>
        </v-switch>
    </div>              
    <!-- Music Usage & Processing Time (Static Info) -->
    <div class="mb-4">
        <div class="d-flex align-top gap-2 pa-3 bg-amber-lighten-5 rounded mb-2">
            <v-icon size="16" color="amber-darken-3" class="mt-1">mdi-clock-outline</v-icon>
            <div class="text-caption text-amber-darken-4" style="line-height: 1.3;">
                <strong>Processing Time:</strong> Video will be processed by TikTok after publishing.
            </div>
        </div>
          <div class="d-flex align-top gap-2 pa-3 bg-amber-lighten-5 rounded">
            <v-icon size="16" color="amber-darken-3" class="mt-1">mdi-music-note</v-icon>
            <div class="text-caption text-amber-darken-4" style="line-height: 1.3;">
                <strong>Required:</strong> By posting, you agree to TikTok's <a href="https://www.tiktok.com/legal/page/global/music-usage-confirmation/en" class="text-decoration-underline text-amber-darken-4 font-weight-bold">Music Usage Confirmation</a>.
            </div>
        </div>
    </div>

    <v-checkbox
      v-model="localConsent"
      color="primary"
      hide-details
      density="compact"
    >
        <template v-slot:label>
            <span class="text-caption">I confirm this content complies with TikTok guidelines</span>
        </template>
    </v-checkbox>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  modelValue: {
    type: Object,
    required: true
  },
  consent: {
    type: Boolean,
    default: true
  },
  privacyOptions: {
    type: Array,
    required: true
  }
});

const emit = defineEmits(['update:modelValue', 'update:consent']);

const localVersion = computed({
  get: () => props.modelValue,
  set: (val) => emit('update:modelValue', val)
});

const localConsent = computed({
  get: () => props.consent,
  set: (val) => emit('update:consent', val)
});
</script>
