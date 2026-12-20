<template>
    <div class="d-flex justify-center mt-8">
        <div class="phone-mockup">
            <div class="phone-notch"></div>
            <div class="phone-screen custom-scrollbar">
                <!-- TikTok Preview Layout -->
                <template v-if="layoutMode === 'tiktok'">
                    <!-- Top Header (Posting To) -->
                    <div class="position-absolute top-0 w-100 pa-4 d-flex justify-center" style="z-index: 20; background: linear-gradient(to bottom, rgba(0,0,0,0.4), transparent);">
                        <span class="text-white text-subtitle-2 font-weight-bold shadow-text">Posting to {{ accountName }}</span>
                    </div>
                    
                    <!-- Full Screen Media Container -->
                    <div class="w-100 h-100 bg-black d-flex align-center justify-center position-relative">
                        <template v-if="media.length > 0">
                        <video 
                            v-if="media[0].type === 'video'" 
                            :src="media[0].url" 
                            class="w-100 h-100 object-fit-cover"
                            autoplay loop muted playsinline
                        ></video>
                        <v-img 
                            v-else
                            :src="media[0].url" 
                            cover 
                            class="w-100 h-100"
                        ></v-img>
                        </template>
                        <div v-else class="text-white text-center opacity-50">
                            <v-icon size="48">mdi-music-note</v-icon>
                            <div class="text-caption mt-2">Add content</div>
                        </div>

                        <!-- Bottom Overlay (Badges + Text) -->
                        <div class="position-absolute bottom-0 left-0 w-100 pa-4 d-flex flex-column align-start gradient-overlay-bottom" style="z-index: 10; padding-bottom: 24px !important;">
                            <!-- Badges -->
                            <div class="d-flex flex-column gap-1 mb-3">
                                <div v-if="tiktokSettings.branded_content_toggle" class="d-flex align-center gap-1 bg-black bg-opacity-50 rounded px-2 py-1">
                                    <v-icon color="white" size="12">mdi-handshake</v-icon>
                                    <span class="text-caption font-weight-bold text-white" style="font-size: 10px !important;">Paid partnership</span>
                                </div>
                                <div v-else-if="tiktokSettings.brand_organic_toggle" class="d-flex align-center gap-1 bg-black bg-opacity-50 rounded px-2 py-1">
                                    <v-icon color="white" size="12">mdi-bullhorn-outline</v-icon>
                                    <span class="text-caption font-weight-bold text-white" style="font-size: 10px !important;">Promotional content</span>
                                </div>
                                <div v-if="tiktokSettings.ai_generated_content" class="d-flex align-center gap-1 bg-black bg-opacity-50 rounded px-2 py-1">
                                    <v-icon color="white" size="12">mdi-robot</v-icon>
                                    <span class="text-caption font-weight-bold text-white" style="font-size: 10px !important;">AI-generated</span>
                                </div>
                            </div>

                            <!-- User Info & Caption -->
                            <div class="text-white shadow-text w-75">
                                <div class="font-weight-bold text-subtitle-1 mb-1">{{ accountName }}</div>
                                <div class="text-body-2 mb-2" style="line-height: 1.3; max-height: 80px; overflow-y: auto;">{{ content }}</div>
                                <div class="d-flex align-center">
                                    <v-icon size="14" class="mr-1">mdi-music-note</v-icon>
                                    <span class="text-caption font-weight-medium">Original sound - {{ accountName.substring(1) }}</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Side Actions (Right) -->
                        <div class="position-absolute bottom-0 right-0 pb-4 pr-2 d-flex flex-column align-center gap-4" style="margin-bottom: 60px; z-index: 10;">
                            <div class="position-relative mb-2">
                                <v-avatar size="42" class="border border-white">
                                    <v-img src="/images/avatar-placeholder.png"></v-img>
                                </v-avatar>
                                <div class="bg-red rounded-circle d-flex align-center justify-center position-absolute" style="bottom: -8px; left: 50%; transform: translateX(-50%); width: 18px; height: 18px;">
                                    <v-icon color="white" size="12">mdi-plus</v-icon>
                                </div>
                            </div>
                            <div class="d-flex flex-column align-center">
                                <v-icon color="white" size="30" class="shadow-text">mdi-heart</v-icon>
                                <span class="text-caption text-white font-weight-bold shadow-text">Like</span>
                            </div>
                            <div class="d-flex flex-column align-center">
                                <v-icon color="white" size="30" class="shadow-text">mdi-comment-processing</v-icon>
                                <span class="text-caption text-white font-weight-bold shadow-text">123</span>
                            </div>
                            <div class="d-flex flex-column align-center">
                                    <v-icon color="white" size="30" class="shadow-text">mdi-bookmark</v-icon>
                                    <span class="text-caption text-white font-weight-bold shadow-text">Save</span>
                            </div>
                            <div class="d-flex flex-column align-center">
                                    <v-icon color="white" size="30" class="shadow-text">mdi-share</v-icon>
                                    <span class="text-caption text-white font-weight-bold shadow-text">Share</span>
                            </div>
                        </div>
                    </div>
                </template>
                
                 <!-- YouTube Preview Layout -->
                <template v-else-if="layoutMode === 'youtube'">
                    <!-- Video Player Area -->
                    <div class="w-100 bg-black d-flex align-center justify-center position-relative" style="aspect-ratio: 16/9;">
                        <template v-if="media.length > 0">
                            <video 
                                v-if="media[0].type === 'video'" 
                                :src="media[0].url" 
                                controls 
                                class="w-100 h-100 object-fit-contain"
                            ></video>
                            <v-img 
                                v-else
                                :src="media[0].url" 
                                cover 
                                class="w-100 h-100"
                            ></v-img>
                        </template>
                         <div v-else class="text-white text-center opacity-50">
                             <v-icon size="48">mdi-youtube</v-icon>
                             <div class="text-caption mt-2">Add video</div>
                         </div>
                    </div>

                    <!-- Meta Data -->
                    <div class="pa-3">
                         <div class="text-subtitle-1 font-weight-bold mb-1" style="line-height: 1.2;">{{ title || 'Video Title' }}</div>
                         <div class="d-flex align-center gap-2 mb-3">
                             <div class="text-caption text-grey">1.2K views • 2 hours ago</div>
                             <div class="text-caption text-blue-grey-lighten-2 font-weight-bold">#shorts</div>
                         </div>
                         
                         <!-- Channel Row -->
                         <div class="d-flex align-center justify-space-between mb-4">
                             <div class="d-flex align-center gap-2">
                                <v-avatar size="32" color="grey-darken-3">
                                    <v-img src="/images/avatar-placeholder.png"></v-img>
                                </v-avatar>
                                <div class="text-subtitle-2 font-weight-medium">{{ accountName }}</div>
                             </div>
                             <v-btn size="x-small" color="black" class="text-white rounded-pill px-3" flat>Subscribe</v-btn>
                         </div>
                         
                         <!-- Actions Row -->
                         <div class="d-flex align-center justify-space-around overflow-x-auto gap-2 pb-2">
                             <v-chip size="small" variant="tonal" class="px-2"><v-icon start size="16">mdi-thumb-up-outline</v-icon> 24</v-chip>
                             <v-chip size="small" variant="tonal" class="px-2"><v-icon start size="16">mdi-share-outline</v-icon> Share</v-chip>
                             <v-chip size="small" variant="tonal" class="px-2"><v-icon start size="16">mdi-download-outline</v-icon> Download</v-chip>
                         </div>
                         
                         <!-- Description -->
                         <div class="bg-grey-lighten-4 rounded pa-2 mt-2">
                             <div class="text-caption font-weight-bold mb-1">Description</div>
                             <div class="text-caption text-grey-darken-2" style="white-space: pre-wrap;">{{ content }}</div>
                         </div>
                    </div>
                </template>

                <!-- Standard / Feed Preview Layout -->
                <template v-else>
                    <div class="preview-header pa-3 d-flex align-center">
                        <v-avatar size="32" class="mr-2">
                        <v-img src="/images/avatar-placeholder.png"></v-img>
                        </v-avatar>
                        <div>
                            <div class="text-caption font-weight-bold text-black opacity-90">{{ accountName }}</div>
                            <div class="text-caption text-grey" style="font-size: 10px !important">Sponsored</div>
                        </div>
                        <v-spacer></v-spacer>
                        <v-icon size="18" color="grey">mdi-dots-horizontal</v-icon>
                    </div>

                    <!-- Media -->
                    <div class="preview-media bg-grey-lighten-3 d-flex align-center justify-center overflow-hidden position-relative" style="min-height: 250px;">
                    <template v-if="media.length > 0">
                        <video 
                            v-if="media[0].type === 'video'" 
                            :src="media[0].url" 
                            :poster="media[0].thumbnail_url || '/images/video-placeholder.jpg'" 
                            controls 
                            class="bg-black w-100 h-100 object-fit-cover"
                        ></video>
                        <v-img 
                            v-else
                            :src="media[0].url" 
                            cover 
                            class="bg-black w-100 h-100"
                        ></v-img>
                        <div v-if="media.length > 1" class="d-flex align-center justify-center fill-height bg-black-opacity-50 text-h5 font-weight-bold text-white">
                            +{{ media.length - 1 }}
                        </div>
                        <span v-if="media[0].type === 'video' && media[0].duration" class="position-absolute bottom-0 end-0 text-white text-caption px-1 bg-black bg-opacity-75 font-weight-bold" style="font-size: 10px; border-top-left-radius: 4px;">
                            {{ formatDuration(media[0].duration) }}
                        </span>
                    </template>
                    <div v-else class="text-center pa-8">
                        <v-icon size="48" color="grey ring-2">mdi-image-plus</v-icon>
                    </div>
                    </div>
                    
                    <!-- Action Bar -->
                    <div class="preview-actions pa-2 d-flex justify-space-between">
                        <div class="d-flex gap-2">
                            <v-icon color="black" size="24">mdi-heart-outline</v-icon>
                            <v-icon color="black" size="24">mdi-comment-outline</v-icon>
                            <v-icon color="black" size="24">mdi-send-outline</v-icon>
                        </div>
                        <v-icon color="black" size="24">mdi-bookmark-outline</v-icon>
                    </div>

                    <!-- Caption -->
                    <div class="px-3 pb-4">
                        <div class="text-caption text-black">
                            <span class="font-weight-bold mr-1">{{ accountName }}</span>
                        <span style="white-space: pre-wrap;">{{ content }}</span>
                        </div>
                        <div class="text-caption text-blue mt-1">{{ hashtags }}</div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>

<script setup>
defineProps({
    layoutMode: {
        type: String,
        default: 'standard',
        validator: (value) => ['tiktok', 'standard', 'youtube'].includes(value) || true // Loose validation
    },
    accountName: {
        type: String,
        default: '@username'
    },
    media: {
        type: Array,
        default: () => []
    },
    content: {
        type: String,
        default: ''
    },
    title: {
        type: String,
        default: ''
    },
    tiktokSettings: {
        type: Object,
        required: true
    },
    hashtags: {
        type: String,
        default: ''
    }
})

const formatDuration = (seconds) => {
    if (!seconds) return '';
    const m = Math.floor(seconds / 60);
    const s = Math.floor(seconds % 60);
    return `${m}:${s.toString().padStart(2, '0')}`;
};
</script>

<style scoped>
.phone-mockup {
    width: 320px;
    height: 650px;
    background: #000;
    border-radius: 35px;
    padding: 12px;
    box-shadow: 0 20px 40px rgba(0,0,0,0.4);
    position: relative;
    border: 4px solid #333;
}
.phone-notch {
    position: absolute;
    top: 0;
    left: 50%;
    transform: translateX(-50%);
    width: 120px;
    height: 25px;
    background: #000;
    border-bottom-left-radius: 12px;
    border-bottom-right-radius: 12px;
    z-index: 100;
}
.phone-screen {
    width: 100%;
    height: 100%;
    background: #fff;
    border-radius: 25px;
    overflow-y: auto;
    overflow-x: hidden;
    position: relative;
}
.shadow-text {
  text-shadow: 0 1px 3px rgba(0,0,0,0.8);
}
.gradient-overlay-bottom {
    background: linear-gradient(to top, rgba(0,0,0,0.8) 0%, rgba(0,0,0,0.4) 50%, transparent 100%);
}
.custom-scrollbar::-webkit-scrollbar {
    width: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: rgba(0,0,0,0.2);
    border-radius: 4px;
}
</style>
