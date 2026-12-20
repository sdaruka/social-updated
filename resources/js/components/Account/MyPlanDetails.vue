<template>
  <div class="my-plan-view pt-4">
    <div v-if="loading" class="d-flex align-center justify-center py-12">
      <v-progress-circular indeterminate color="primary"></v-progress-circular>
    </div>

    <div v-else>
      <!-- Top Overview Card -->
      <v-card class="pa-4 mb-4 rounded-lg border-thin bg-card shadow-lg">
        <v-row align="center" no-gutters>
          <v-col cols="12" md="6">
            <div class="text-tiny text-primary font-weight-black mb-0 opacity-60 text-uppercase">Subscription Status
            </div>
            <h2 class="text-body-1 font-weight-black text-high-emphasis mb-1">Active Plan: <span class="text-primary">{{
              plan.name }}</span></h2>
            <div class="d-flex align-center">
              <v-chip size="x-small" color="primary" variant="flat" class="font-weight-black mr-2"
                style="height: 16px; font-size: 9px">LIVE</v-chip>
              <span class="text-tiny text-low-emphasis">Renews Feb 28, 2026</span>
            </div>
          </v-col>
          <v-col cols="12" md="6" class="text-md-right mt-4 mt-md-0">
            <div class="d-flex flex-column align-md-end">
              <div class="text-h6 font-weight-black text-high-emphasis mb-0 leading-none">{{ plan.formatted_price }}
              </div>
              <div class="text-tiny text-low-emphasis mb-2">billed monthly</div>
              <div class="d-flex gap-2 justify-md-end">
                <v-btn size="x-small" rounded="pill" variant="tonal" color="white"
                  class="text-tiny text-none height-24">Cancel</v-btn>
                <v-btn size="x-small" rounded="pill" variant="flat" color="primary"
                  class="text-tiny text-none height-24 px-4" :loading="portalLoading" @click="openBillingPortal">Billing
                  Portal</v-btn>
              </div>
            </div>
          </v-col>
        </v-row>
      </v-card>

      <!-- Usage Metrics Grid -->
      <v-row dense>
        <!-- AI Skills Quota -->
        <v-col cols="12" md="6">
          <v-card class="pa-4 rounded-lg border-thin h-100 usage-card" hover link to="/account?tab=plans">
            <div class="d-flex align-center justify-space-between mb-3">
              <div class="d-flex align-center">
                <v-icon color="primary" size="16" class="mr-1">mdi-robot-outline</v-icon>
                <span class="text-tiny font-weight-black text-medium-emphasis text-uppercase">AI MULTIMEDIA QUOTA</span>
              </div>
              <v-btn size="x-small" color="primary" variant="text" class="text-tiny height-20"
                to="/account?tab=plans">Recharge</v-btn>
            </div>

            <div class="usage-stat mb-1">
              <div class="d-flex justify-space-between text-tiny font-weight-bold mb-1">
                <span class="text-medium-emphasis">Current Usage</span>
                <span class="text-low-emphasis">
                  {{ (stats.ai_cost?.limit > 0 ? ((stats.ai_cost?.current / stats.ai_cost?.limit) * 100) : 0).toFixed(2)
                  }}% / 100%
                </span>
              </div>
              <v-progress-linear :model-value="(stats.ai_cost?.current / stats.ai_cost?.limit) * 100" height="4" rounded
                color="primary" class="mb-3"></v-progress-linear>
            </div>

            <p class="text-tiny text-low-emphasis leading-tight mb-0">
              Your AI budget is 40% of plan price. Use the AI Wallet for extra credits.
            </p>
          </v-card>
        </v-col>

        <!-- Social Slots -->
        <v-col cols="12" md="6">
          <v-card class="pa-4 rounded-lg border-thin h-100 usage-card" hover link to="/social-accounts">
            <div class="d-flex align-center mb-3">
              <v-icon color="info" size="16" class="mr-1">mdi-share-variant</v-icon>
              <span class="text-tiny font-weight-black text-medium-emphasis text-uppercase">SOCIAL ACCOUNT SLOTS</span>
            </div>

            <div class="d-flex align-center mb-2">
              <div class="text-h6 font-weight-black text-high-emphasis mr-3 leading-none">{{ stats.connected_accounts ||
                0 }} <span class="text-caption text-low-emphasis">/ {{ plan.limits?.social_accounts || '∞' }}</span>
              </div>
              <v-progress-circular
                :model-value="(stats.connected_accounts / (plan.limits?.social_accounts || stats.connected_accounts || 1)) * 100"
                size="24" width="3" color="info"></v-progress-circular>
            </div>

            <p class="text-tiny text-low-emphasis leading-tight mb-0">
              Slots available for TikTok, IG, and YouTube platforms.
            </p>
          </v-card>
        </v-col>

        <!-- Monthly Content -->
        <v-col cols="12" md="4">
          <v-card class="pa-3 rounded-lg border-thin usage-card" hover link to="/posts">
            <div class="text-tiny font-weight-black text-medium-emphasis text-uppercase mb-1">Monthly Posts</div>
            <div class="text-subtitle-2 font-weight-black text-high-emphasis mb-1 leading-none">{{
              stats.posts_usage?.current || 0 }} <span class="text-tiny text-low-emphasis">/ {{
                (plan.limits?.posts_per_month == -1 || !plan.limits?.posts_per_month) ? '∞' :
                  plan.limits?.posts_per_month }}</span></div>
            <v-progress-linear
              :model-value="(!plan.limits?.posts_per_month || plan.limits?.posts_per_month == -1) ? 0 : (stats.posts_usage?.current / plan.limits?.posts_per_month) * 100"
              height="3" rounded color="success"></v-progress-linear>
          </v-card>
        </v-col>

        <!-- Media Storage -->
        <v-col cols="12" md="4">
          <v-card class="pa-3 rounded-lg border-thin usage-card" hover link to="/media">
            <div class="text-tiny font-weight-black text-medium-emphasis text-uppercase mb-1">Media Storage</div>
            <div class="text-subtitle-2 font-weight-black text-high-emphasis mb-1 leading-none">{{
              stats.storage_usage?.current || 0 }}MB <span class="text-tiny text-low-emphasis">/ {{
                plan.limits?.media_storage_mb || '∞' }}MB</span></div>
            <v-progress-linear
              :model-value="!plan.limits?.media_storage_mb ? 0 : (stats.storage_usage?.current / plan.limits?.media_storage_mb) * 100"
              height="3" rounded color="warning"></v-progress-linear>
          </v-card>
        </v-col>

        <!-- Team Slots -->
        <v-col cols="12" md="4">
          <v-card class="pa-3 rounded-lg border-thin">
            <div class="text-tiny font-weight-black text-medium-emphasis text-uppercase mb-1">Team Members</div>
            <div class="text-subtitle-2 font-weight-black text-high-emphasis mb-1 leading-none">1 <span
                class="text-tiny text-low-emphasis">/ {{ plan.limits?.team_members || 1 }}</span></div>
            <v-progress-linear :model-value="(1 / (plan.limits?.team_members || 1)) * 100" height="3" rounded
              color="error"></v-progress-linear>
          </v-card>
        </v-col>
      </v-row>

      <!-- Skills Checklist -->
      <v-card class="mt-4 pa-4 rounded-lg border-thin">
        <h3 class="text-tiny font-weight-black text-medium-emphasis mb-3 text-uppercase">Plan Features & Entitlements
        </h3>
        <v-row dense v-if="plan.features?.length">
          <v-col v-for="(feature, i) in plan.features" :key="i" cols="6" sm="4" md="3">
            <div class="d-flex align-center py-1">
              <v-icon color="primary" size="10" class="mr-1">mdi-circle-medium</v-icon>
              <span class="text-tiny text-medium-emphasis font-weight-medium text-truncate">{{ feature }}</span>
            </div>
          </v-col>
        </v-row>
        <div v-else class="text-tiny text-low-emphasis">Advanced skills & feature list loading...</div>
      </v-card>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import apiClient from '@/api'

const loading = ref(true)
const plan = ref({})
const stats = ref({})
const portalLoading = ref(false)

const openBillingPortal = async () => {
  portalLoading.value = true
  try {
    const res = await apiClient.get('/billing/portal')
    if (res.data.success) {
      window.location.href = res.data.url
    }
  } catch (e) {
    console.error('Failed to open billing portal', e)
    // Fallback or error notification could be added here
    alert('Could not redirect to billing portal. ' + (e.response?.data?.message || ''))
  } finally {
    portalLoading.value = false
  }
}

const fetchData = async () => {
  try {
    const response = await apiClient.get('/dashboard/stats')
    stats.value = response.data.data

    // Find current plan details
    const plansRes = await apiClient.get('/plans')
    const currentPlanName = (response.data.user?.plan || 'Free Trial').toLowerCase().trim()

    const allPlans = plansRes.data.data || []
    plan.value = allPlans.find(p => p.name.toLowerCase().trim() === currentPlanName) || allPlans[0] || {}

    // Add precise AI cost tracking
    const planPrice = parseFloat(plan.value.price) || 0
    const aiLimit = planPrice > 0 ? (planPrice * 0.40) : 1.00 // $1.00 for trial/free

    stats.value.ai_cost = {
      current: stats.value.ai_usage?.current_monetary || (stats.value.ai_usage?.current * 0.005) || 0, // Fallback mapping if backend only gives count
      limit: aiLimit
    }
  } catch (err) {
    console.error('Failed to fetch plan stats', err)
  } finally {
    loading.value = false
  }
}

onMounted(fetchData)
</script>

<style scoped>
.text-tiny {
  font-size: 0.75rem !important;
  letter-spacing: 0.02em;
}

.bg-card {
  background: rgba(255, 255, 255, 0.02) !important;
}

.shadow-lg {
  box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5) !important;
}

.border-subtle {
  border-bottom: 1px solid rgba(255, 255, 255, 0.05);
}

.usage-stat {
  position: relative;
}

:deep(.v-progress-linear__background) {
  opacity: 0.05 !important;
}

.usage-card {
  transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
  cursor: pointer;
}

.usage-card:hover {
  background: rgba(217, 70, 239, 0.05) !important;
  border-color: rgba(217, 70, 239, 0.3) !important;
  transform: translateY(-2px);
}
</style>
