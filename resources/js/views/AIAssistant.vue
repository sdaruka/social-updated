<template>
  <v-container fluid class="pa-0">
    <v-row>
      <v-col cols="12" lg="4">
        <v-card class="rounded-xl pa-6 h-100" elevation="0" border="white opacity-10">
          <div class="d-flex align-center justify-space-between mb-4">
            <h1 class="text-h5 font-weight-black text-white">AI Assistant</h1>
            <v-chip-group v-model="mode" mandatory color="primary" variant="tonal">
              <v-chip value="content">Content</v-chip>
              <v-chip value="multimedia">Multimedia</v-chip>
            </v-chip-group>
          </div>
          
          <template v-if="mode === 'content'">
            <v-form @submit.prevent="generateContent">
              <v-select
                v-model="form.type"
                :items="types"
                label="What do you need?"
                variant="outlined"
                color="primary"
                class="mb-4"
              ></v-select>

              <v-textarea
                v-model="form.context"
                label="Describe your topic or context"
                variant="outlined"
                rows="4"
                color="primary"
                placeholder="e.g. A motivational post about starting a small business in 2026..."
                class="mb-4"
              ></v-textarea>

              <v-row>
                <v-col cols="6">
                  <v-select
                    v-model="form.platform"
                    :items="['facebook', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube']"
                    label="Platform"
                    variant="outlined"
                    color="primary"
                  ></v-select>
                </v-col>
                <v-col cols="6">
                  <v-select
                    v-model="form.tone"
                    :items="['professional', 'witty', 'hype', 'friendly', 'minimalist']"
                    label="Tone"
                    variant="outlined"
                    color="primary"
                  ></v-select>
                </v-col>
              </v-row>

              <v-btn
                block
                color="primary"
                height="56"
                rounded="pill"
                class="font-weight-bold mt-4"
                :loading="loading"
                type="submit"
              >
                Generate Suggestions
              </v-btn>
            </v-form>
          </template>

          <template v-else>
            <div class="text-caption text-white opacity-40 mb-4">Deep Product Analysis & UGC Generation</div>
            
            <v-file-input
              v-model="mediaFile"
              label="Upload Product Image/Video"
              variant="outlined"
              prepend-icon="mdi-camera"
              accept="image/*,video/*"
              @change="analyzeProduct"
              :loading="analyzing"
              :disabled="loading"
              class="mb-4"
            ></v-file-input>

            <v-expand-transition>
              <div v-if="analysis" class="pa-4 bg-white opacity-5 rounded-lg mb-4">
                <div class="text-caption font-weight-bold primary--text mb-1">Extracted Details</div>
                <div class="text-body-2 text-white opacity-70 whitespace-pre-wrap">{{ analysis }}</div>
              </div>
            </v-expand-transition>

            <v-select
              v-model="visualType"
              :items="[{title: 'UGC Image', value: 'image'}, {title: 'UGC Video', value: 'video'}]"
              label="Generation Type"
              variant="outlined"
              class="mb-4"
            ></v-select>

            <v-select
              v-if="visualType === 'image'"
              v-model="selectedImageModel"
              :items="[...imageModels, {title: 'Other / Custom', value: 'custom', type: 'image', provider: 'Manual'}]"
              label="Image Model"
              variant="outlined"
              class="mb-4"
              density="comfortable"
            >
              <template v-slot:item="{ props, item }">
                <v-list-item v-bind="props" :subtitle="item.raw.provider">
                  <template v-slot:append>
                    <v-chip size="x-small" color="primary" variant="tonal" class="text-uppercase">Image</v-chip>
                  </template>
                </v-list-item>
              </template>
            </v-select>

            <v-select
              v-else
              v-model="selectedVideoModel"
              :items="[...videoModels, {title: 'Other / Custom', value: 'custom', type: 'video', provider: 'Manual'}]"
              label="Video Model"
              variant="outlined"
              class="mb-4"
              density="comfortable"
            >
              <template v-slot:item="{ props, item }">
                <v-list-item v-bind="props" :subtitle="item.raw.provider">
                  <template v-slot:append>
                    <v-chip size="x-small" color="secondary" variant="tonal" class="text-uppercase">Video</v-chip>
                  </template>
                </v-list-item>
              </template>
            </v-select>

            <v-expand-transition>
              <div v-if="selectedImageModel === 'custom' || selectedVideoModel === 'custom'">
                <div v-if="providers.length > 0">
                  <v-select
                    v-model="selectedProvider"
                    :items="providers"
                    label="Use API Key from Provider"
                    variant="outlined"
                    density="comfortable"
                    class="mb-4"
                    hint="Your saved API key for this provider will be used"
                    persistent-hint
                  ></v-select>
                  <v-text-field
                    v-model="customModel"
                    label="Enter Custom Model ID"
                    variant="outlined"
                    class="mb-4"
                    placeholder="e.g. flux-dev, stable-video-diffusion"
                  ></v-text-field>
                </div>
                <div v-else class="pa-4 bg-error-lighten-5 border-error rounded-lg mb-4 text-center">
                  <div class="text-caption text-error mb-2">No API keys found in settings.</div>
                  <v-btn size="small" color="error" variant="flat" to="/admin/ai-settings">Go to AI Settings</v-btn>
                </div>
              </div>
            </v-expand-transition>

            <v-row class="mb-2">
              <v-col cols="6">
                <v-select
                  v-model="lighting"
                  :items="['natural', 'warm', 'cool', 'cinematic', 'studio', 'neon']"
                  label="Lighting"
                  variant="outlined"
                  density="comfortable"
                ></v-select>
              </v-col>
              <v-col cols="6">
                <v-select
                  v-model="colorTemperature"
                  :items="['neutral', 'warm', 'cold', 'sunny', 'cloudy']"
                  label="Color Temp"
                  variant="outlined"
                  density="comfortable"
                ></v-select>
              </v-col>
            </v-row>

            <v-textarea
              v-model="multimediaContext"
              label="Specific Instructions"
              variant="outlined"
              rows="3"
              color="primary"
              placeholder="e.g. Add a mountain background, make it rainy, etc..."
              class="mb-4"
            ></v-textarea>

            <v-btn
              block
              color="primary"
              height="56"
              rounded="pill"
              class="font-weight-bold"
              :loading="loading"
              @click="generateVisual"
              :disabled="!analysis && !multimediaContext"
            >
              Generate UGC Visual
            </v-btn>
          </template>
        </v-card>
      </v-col>

      <v-col cols="12" lg="8">
        <div v-if="!loading && suggestions.length === 0 && !visualResult" class="d-flex flex-column align-center justify-center h-100 pa-12 border-dashed rounded-xl">
          <v-icon size="80" color="white opacity-5">mdi-robot-outline</v-icon>
          <div class="text-h6 text-white opacity-20 mt-4">AI status: Ready to generate</div>
        </div>

        <div v-if="quotaError" class="d-flex flex-column align-center justify-center h-100 pa-12 text-center">
          <v-icon size="80" color="error" class="mb-4">mdi-lock-alert-outline</v-icon>
          <div class="text-h6 text-error mb-2">Quota Exceeded</div>
          <p class="text-body-1 opacity-70 mb-6">{{ quotaError }}</p>
          <v-btn color="primary" size="large" rounded="pill" to="/billing" prepend-icon="mdi-lightning-bolt">Recharge AI Now</v-btn>
        </div>

        <div v-if="loading && !quotaError" class="d-flex flex-column align-center justify-center h-100 pa-12">
          <v-progress-circular indeterminate color="primary" size="64" class="mb-4"></v-progress-circular>
          <div class="text-subtitle-2 text-white opacity-40 animate-pulse">{{ progressText }}</div>
          
          <div v-if="quotaWarning" class="mt-8 pa-4 bg-warning-lighten-5 border-warning rounded-lg text-center max-w-sm">
            <div class="text-caption text-warning font-weight-bold mb-1">QUOTA NOTICE</div>
            <div class="text-body-2 text-warning mb-3">{{ quotaWarning }}</div>
            <v-btn size="small" color="warning" variant="flat" to="/billing">Recharge AI Credits</v-btn>
          </div>
        </div>

        <div v-if="suggestions.length > 0">
          <v-card v-for="(item, i) in suggestions" :key="i" class="rounded-xl pa-6 mb-4 card-glow" elevation="0" border="white opacity-10">
            <div class="d-flex justify-space-between align-center mb-4">
              <span class="text-caption font-weight-bold text-primary text-uppercase">Option {{ i + 1 }}</span>
              <v-btn variant="tonal" color="primary" size="small" rounded="pill" prepend-icon="mdi-content-copy" @click="copyContent(item)">Copy</v-btn>
            </div>

            <template v-if="form.type === 'full_post'">
              <div class="text-h6 font-weight-bold text-white mb-2">{{ item.title }}</div>
              <p class="text-body-1 text-white opacity-70 mb-4 whitespace-pre-wrap">{{ item.content }}</p>
              <div class="text-caption text-primary font-weight-medium">{{ item.hashtags }}</div>
            </template>
            <template v-else>
               <p class="text-body-1 text-white opacity-80 whitespace-pre-wrap">{{ item }}</p>
            </template>

            <v-divider class="my-4 opacity-5"></v-divider>
            <v-btn variant="text" color="white opacity-40" size="small" prepend-icon="mdi-export" class="font-weight-bold" @click="useInPost(item)">Use in new post</v-btn>
          </v-card>
        </div>

        <div v-if="visualResult">
          <v-card class="rounded-xl pa-0 overflow-hidden card-glow" elevation="0" border="white opacity-10">
            <v-img v-if="visualType === 'image'" :src="visualResult" cover height="600" class="align-end">
              <div class="pa-6 bg-gradient-to-t from-black opacity-90">
                <v-btn color="primary" rounded="pill" block @click="download(visualResult)">Download Image</v-btn>
              </div>
            </v-img>
            <div v-else class="pa-12 text-center">
              <v-icon size="80" color="primary">mdi-video-outline</v-icon>
              <div class="text-h6 mt-4">Video Generated!</div>
              <p class="opacity-40 mb-4">Your UGC video is ready for download.</p>
              <v-btn color="primary" rounded="pill" :href="visualResult" target="_blank">Download Video</v-btn>
            </div>

            <!-- Refinement Section -->
            <v-divider class="opacity-10"></v-divider>
            <div class="pa-6 bg-white opacity-5">
              <div class="text-subtitle-2 mb-2">Want changes? Refine it:</div>
              <v-textarea
                v-model="refinementInstructions"
                placeholder="e.g. Change the background to a city street, make the lighting moodier..."
                variant="outlined"
                rows="2"
                density="comfortable"
                hide-details
                class="mb-3"
              ></v-textarea>
              <v-btn
                block
                variant="tonal"
                color="primary"
                :loading="loading"
                :disabled="!refinementInstructions"
                @click="generateVisual(true)"
              >
                Apply Refinement
              </v-btn>
            </div>
          </v-card>
        </div>
      </v-col>
    </v-row>
  </v-container>
</template>

<script setup>
import { ref, watch, onMounted } from 'vue'
import axios from 'axios'
import { useRouter } from 'vue-router'

const router = useRouter()
const loading = ref(false)
const analyzing = ref(false)
const mode = ref('content')
const suggestions = ref([])
const progressText = ref('Consulting the digital oracle...')

const mediaFile = ref(null)
const analysis = ref(null)
const visualType = ref('image')
const visualResult = ref(null)
const lighting = ref('natural')
const colorTemperature = ref('neutral')
const multimediaContext = ref('')
const refinementInstructions = ref('')
const quotaWarning = ref(null)

const imageModels = ref([])

const videoModels = ref([])

const selectedImageModel = ref('')
const selectedVideoModel = ref('')
const customModel = ref('')
const selectedProvider = ref('')
const providers = ref([])

const fetchModels = async () => {
  try {
    const response = await axios.get('/api/v1/ai/models')
    imageModels.value = response.data.image
    videoModels.value = response.data.video
    providers.value = response.data.providers
    
    if (imageModels.value.length > 0) selectedImageModel.value = imageModels.value[0].value
    if (videoModels.value.length > 0) selectedVideoModel.value = videoModels.value[0].value
    if (providers.value.length > 0) selectedProvider.value = providers.value[0].value
  } catch (err) {
    console.error('Failed to fetch models', err)
  }
}

onMounted(() => {
  fetchModels()
})

const types = [
  { title: 'Full Post Bundle', value: 'full_post' },
  { title: 'Catchy Titles', value: 'title' },
  { title: 'Hashtag Sets', value: 'hashtags' },
  { title: 'Video Hooks', value: 'video_hook' },
  { title: 'Ideas', value: 'content_idea' },
]

const form = ref({
  type: 'full_post',
  context: '',
  platform: 'facebook',
  tone: 'professional'
})

const generateContent = async () => {
  if (!form.value.context) return
  loading.value = true
  suggestions.value = []
  visualResult.value = null
  quotaError.value = null
  progressText.value = 'Brewing your content...';
  
  try {
    const response = await axios.post('/api/v1/ai/suggest', form.value)
    pollStatus(response.data.job_id, 'content')
  } catch (err) {
    if (err.response?.status === 403) {
      quotaError.value = err.response.data.error
    } else {
      alert('AI failed to generate content. Please try again.')
    }
    loading.value = false
  }
}

const analyzeProduct = async () => {
  if (!mediaFile.value) return
  analyzing.value = true
  progressText.value = 'Deep analyzing product details...';
  
  const formData = new FormData()
  formData.append('media', mediaFile.value[0])

  try {
    const response = await axios.post('/api/v1/ai/analyze', formData)
    pollStatus(response.data.job_id, 'analysis')
  } catch (err) {
    alert('Analysis failed.')
    analyzing.value = false
  }
}

const generateVisual = async (isRefinement = false) => {
  loading.value = true
  progressText.value = isRefinement ? 'Refining your visual...' : `Generating your UGC ${visualType.value}...`;
  
  if (!isRefinement) visualResult.value = null
  
  try {
    const isCustom = (visualType.value === 'image' ? selectedImageModel.value : selectedVideoModel.value) === 'custom'
    const finalModel = isCustom ? customModel.value : (visualType.value === 'image' ? selectedImageModel.value : selectedVideoModel.value)
    
    // Find provider from list for non-custom, or use selectedProvider for custom
    let finalProvider = null
    if (isCustom) {
      finalProvider = selectedProvider.value
    } else {
      const modelObj = (visualType.value === 'image' ? imageModels.value : videoModels.value).find(m => m.value === finalModel)
      finalProvider = modelObj ? modelObj.provider_value : null 
    }

    const response = await axios.post('/api/v1/ai/generate-visual', {
      type: visualType.value,
      details: {
        analysis: analysis.value,
        user_context: multimediaContext.value,
        lighting: lighting.value,
        color_temperature: colorTemperature.value,
        model: finalModel,
        provider: finalProvider,
        is_refinement: isRefinement,
        refinement_instructions: isRefinement ? refinementInstructions.value : null,
        previous_url: isRefinement ? visualResult.value : null
      }
    })
    
    if (isRefinement) refinementInstructions.value = ''
    pollStatus(response.data.job_id, 'visual')
  } catch (err) {
    alert('Generation failed.')
    loading.value = false
  }
}

const pollStatus = async (jobId, type) => {
  const check = async () => {
    try {
      const response = await axios.get(`/api/v1/ai/status/${jobId}`)
      if (response.data.status === 'completed') {
        if (response.data.quota_warning) {
          quotaWarning.value = response.data.quota_warning
        }
        if (type === 'analysis') {
          analysis.value = response.data.result
          analyzing.value = false
        } else if (type === 'visual') {
          visualResult.value = response.data.url
          loading.value = false
        } else {
          // Parse complex text results
          const content = response.data.content
          if (form.value.type === 'full_post') {
            const blocks = content.split(/\s*\|\|\|\s*/)
            suggestions.value = blocks.map(block => {
              const bundle = { title: null, content: null, hashtags: null }
              const titleMatch = block.match(/\[TITLE\](.*?)\[\/TITLE\]/si)
              if (titleMatch) bundle.title = titleMatch[1].trim()
              const contentMatch = block.match(/\[CONTENT\](.*?)\[\/CONTENT\]/si)
              if (contentMatch) bundle.content = contentMatch[1].trim()
              const hashtagMatch = block.match(/\[HASHTAGS\](.*?)\[\/HASHTAGS\]/si)
              if (hashtagMatch) bundle.hashtags = hashtagMatch[1].trim()
              return bundle
            }).filter(b => b.title || b.content)
          } else {
            suggestions.value = content.split(/\s*\|\|\|\s*/).map(s => s.trim()).filter(s => s)
          }
          loading.value = false
        }
        return true
      }
      if (response.data.status === 'failed') {
        alert(response.data.error)
        analyzing.value = false
        loading.value = false
        return true
      }
      return false
    } catch (e) {
      return true
    }
  }

  const poller = setInterval(async () => {
    const done = await check()
    if (done) clearInterval(poller)
  }, 3000)
}

const copyContent = (item) => {
  let text = ''
  if (form.value.type === 'full_post') {
      text = `${item.title}\n\n${item.content}\n\n${item.hashtags}`
  } else {
      text = item
  }
  navigator.clipboard.writeText(text)
}

const useInPost = (item) => {
  sessionStorage.setItem('ai_draft', JSON.stringify({
      type: form.value.type,
      data: item
  }))
  router.push('/posts/create')
}

const download = (url) => {
  const link = document.createElement('a')
  link.href = url
  link.download = 'ai-generation.png'
  link.click()
}
</script>

<style scoped>
.border-dashed {
  border: 2px dashed rgba(255, 255, 255, 0.05);
}
.whitespace-pre-wrap {
  white-space: pre-wrap;
}
.card-glow {
  transition: all 0.3s ease;
}
.card-glow:hover {
  border-color: rgba(var(--v-theme-primary), 0.3) !important;
  box-shadow: 0 0 20px rgba(var(--v-theme-primary), 0.1) !important;
}
.animate-pulse {
  animation: pulse 2s infinite;
}
@keyframes pulse {
  0%, 100% { opacity: 0.4; }
  50% { opacity: 0.8; }
}
</style>
