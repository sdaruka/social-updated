<template>
    <v-container fluid :class="{'pa-0': compact}">
        <v-row justify="center" class="mb-8" v-if="!compact">
            <v-col cols="12" md="8" class="text-center">
                <h1 class="text-h3 font-weight-bold mb-4">Choose the Perfect Plan</h1>
                <p class="text-h6 text-medium-emphasis">Unlock the full potential of your social media presence.</p>
            </v-col>
        </v-row>

        <v-row justify="center" v-if="loading">
            <v-col cols="12" class="text-center">
                <v-progress-circular indeterminate color="primary" :size="compact ? 32 : 64"></v-progress-circular>
            </v-col>
        </v-row>

        <v-row justify="center" v-else :dense="compact">
            <v-col cols="12" md="4" lg="3" v-for="plan in plans" :key="plan.id">
                <v-card 
                    class="h-100 d-flex flex-column position-relative shadow-lg"
                    :class="[
                      plan.is_featured ? 'border-primary elevation-4' : 'border-thin',
                      compact ? 'rounded-lg' : 'rounded-xl'
                    ]"
                    :variant="plan.is_featured ? 'flat' : 'outlined'"
                    :color="plan.is_featured ? 'surface' : ''"
                    border="white opacity-10"
                >
                    <div v-if="plan.is_featured" class="position-absolute top-0 right-0 ma-2">
                         <v-chip color="primary" label :size="compact ? 'x-small' : 'small'" class="font-weight-black">MOST POPULAR</v-chip>
                    </div>

                    <v-card-item class="text-center" :class="compact ? 'pt-4' : 'pt-8'">
                        <div class="text-overline mb-0" :style="compact ? 'font-size: 10px !important' : ''">{{ plan.name }}</div>
                        <div class="d-flex justify-center align-baseline">
                            <span :class="compact ? 'text-h6' : 'text-h3'" class="font-weight-black">{{ plan.formatted_price }}</span>
                            <span class="text-tiny text-medium-emphasis ml-1">/{{ plan.duration_in_days == 365 ? 'yr' : 'mo' }}</span>
                        </div>
                    </v-card-item>

                    <v-card-text class="flex-grow-1" :class="compact ? 'pt-2' : 'pt-6'">
                        <v-list density="compact" bg-color="transparent">
                            <v-list-item v-for="(feature, i) in safeFeatures(plan.features)" :key="i" class="px-0" :class="compact ? 'min-height-24' : ''">
                                <template v-slot:prepend>
                                    <v-icon color="success" icon="mdi-check-circle" :size="compact ? 12 : 'small'" class="mr-1"></v-icon>
                                </template>
                                <v-list-item-title :class="compact ? 'text-tiny' : 'text-body-2'" class="font-weight-medium">{{ feature }}</v-list-item-title>
                            </v-list-item>
                        </v-list>
                    </v-card-text>

                    <v-divider :alpha="0.05"></v-divider>

                    <v-card-actions :class="compact ? 'pa-3' : 'pa-6'">
                        <v-btn 
                            block 
                            :size="compact ? 'small' : 'large'" 
                            variant="flat"
                            color="primary"
                            rounded="pill"
                            class="font-weight-black"
                            :class="{'text-tiny': compact}"
                            :to="{ name: 'user.checkout', params: { plan: plan.slug } }"
                        >
                            Select Plan
                        </v-btn>
                    </v-card-actions>
                </v-card>
            </v-col>
        </v-row>
    </v-container>
</template>

<script setup>
import { ref, onMounted, defineProps } from 'vue';
import apiClient from '@/api';

const props = defineProps({
    compact: {
        type: Boolean,
        default: false
    }
});

const plans = ref([]);
const loading = ref(true);

const safeFeatures = (features) => {
    if (Array.isArray(features)) return features;
    try {
        return JSON.parse(features);
    } catch {
        return [];
    }
};

const fetchPlans = async () => {
    try {
        const res = await apiClient.get('/plans'); // Cleaned up path
        if (res.data.success) {
            plans.value = res.data.data;
        }
    } catch (e) {
        console.error('Failed to load plans', e);
    } finally {
        loading.value = false;
    }
};

onMounted(() => {
    fetchPlans();
});
</script>

<style scoped>
.text-tiny {
    font-size: 0.7rem !important;
    line-height: 1.2 !important;
}

.min-height-24 {
    min-height: 24px !important;
}

.shadow-lg {
    box-shadow: 0 20px 50px rgba(0,0,0,0.5) !important;
}

.border-thin {
    border: 1px solid rgba(255,255,255,0.05) !important;
}
</style>
