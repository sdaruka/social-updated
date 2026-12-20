<template>
  <v-container fluid class="pa-0">
    <!-- Header with Background Glow -->
    <div class="account-header pa-2 pb-2 position-relative overflow-hidden">
      <div class="glow-overlay"></div>
      <v-container class="py-1">
        <h1 class="text-subtitle-2 font-weight-black text-white mb-0">ACCOUNT <span class="text-primary">HUB</span></h1>
        <p class="text-tiny text-white opacity-40">Manage subscription, security, and profile.</p>
      </v-container>
    </div>

    <!-- Tabbed Interface -->
    <v-container class="mt-n2 pa-2">
      <v-card class="rounded-lg elevation-20 bg-surface border-thin" border="white opacity-10">
        <v-tabs
          v-model="activeTab"
          color="primary"
          align-tabs="start"
          density="compact"
          class="px-2 border-b border-white border-opacity-5"
          height="32"
        >
          <v-tab value="plans" class="text-tiny px-3">MY PLAN</v-tab>
          <v-tab value="transactions" class="text-tiny px-3">BILLING</v-tab>
          <v-tab value="profile" class="text-tiny px-3">PROFILE</v-tab>
          <v-tab value="security" class="text-tiny px-3">SECURITY</v-tab>
          <v-tab value="settings" class="text-tiny px-3">SETTINGS</v-tab>
        </v-tabs>

        <v-window v-model="activeTab" class="pa-3 pa-md-4">
          <!-- Plans Tab -->
          <v-window-item value="plans">
            <MyPlanDetails />
            
            <div class="mt-8 pt-8 border-t border-white border-opacity-5">
              <div class="text-center mb-4">
                <h3 class="text-subtitle-2 font-weight-black text-white text-uppercase">Compare &
                    <span class="text-primary">UPGRADE</span></h3>
                <p class="text-tiny text-white opacity-40">Choose a higher tier for more power.</p>
              </div>
              <PricingView compact />
            </div>
          </v-window-item>

          <!-- Transactions Tab -->
          <v-window-item value="transactions">
            <div v-if="loadingInvoices" class="py-12 text-center text-tiny opacity-40">
               <v-progress-circular indeterminate size="24" color="primary" class="mb-2"></v-progress-circular>
               <div>Synchronizing ledger...</div>
            </div>
            
            <div v-else-if="invoices.length === 0" class="text-center py-12 opacity-40">
                <v-icon size="48" class="mb-2">mdi-receipt-text-outline</v-icon>
                <div class="text-tiny font-weight-black text-uppercase">Transaction History</div>
                <p class="text-tiny">No purchases found in your records.</p>
            </div>

            <div v-else class="billing-table">
               <div class="d-flex text-tiny font-weight-black text-white opacity-40 border-b border-white border-opacity-5 pb-2 mb-2 px-2 text-uppercase">
                  <div style="width: 20%">Date</div>
                  <div style="width: 30%">Invoice #</div>
                  <div style="width: 20%">Amount</div>
                  <div style="width: 15%" class="text-right">Status</div>
                  <div style="width: 15%" class="text-right pr-2">Action</div>
               </div>
               
               <div v-for="inv in invoices" :key="inv.id" class="inv-row d-flex align-center py-2 px-2 border-b border-white border-opacity-5 text-tiny">
                  <div style="width: 20%" class="text-white opacity-60">{{ formatDate(inv.created_at) }}</div>
                  <div style="width: 30%" class="text-white font-weight-bold">{{ inv.invoice_number }}</div>
                  <div style="width: 20%" class="text-white font-weight-black">{{ inv.formatted_amount }}</div>
                  <div style="width: 15%" class="text-right">
                     <v-chip :color="getStatusColor(inv.status)" size="x-small" variant="flat" class="text-tiny font-weight-black height-16">{{ inv.status.toUpperCase() }}</v-chip>
                  </div>
                  <div style="width: 15%" class="text-right">
                      <v-btn icon="mdi-download" size="x-small" variant="text" color="primary" @click="downloadInvoice(inv.id)"></v-btn>
                  </div>
               </div>
            </div>
          </v-window-item>

          <!-- Profile Tab -->
          <v-window-item value="profile">
             <UserProfile />
          </v-window-item>

          <!-- Security Tab -->
          <v-window-item value="security">
             <SecuritySettings />
          </v-window-item>

          <!-- General Settings Tab -->
          <v-window-item value="settings">
             <GeneralSettings />
          </v-window-item>
        </v-window>
      </v-card>
    </v-container>
    
    <InvoiceModal 
      v-model:show="showInvoiceModal" 
      :invoice-id="selectedInvoiceId" 
    />
  </v-container>
</template>

<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import PricingView from '@/views/user/Pricing.vue'
import MyPlanDetails from '@/components/Account/MyPlanDetails.vue'
import UserProfile from '@/components/Account/UserProfile.vue'
import SecuritySettings from '@/components/Account/SecuritySettings.vue'
import GeneralSettings from '@/components/Account/GeneralSettings.vue'
import InvoiceModal from '@/components/Account/InvoiceModal.vue'
import apiClient from '@/api'

const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()
const activeTab = ref(route.query.tab || 'plans')
const loadingInvoices = ref(false)
const invoices = ref([])
const emailNotifs = ref(true)
const showInvoiceModal = ref(false)
const selectedInvoiceId = ref(null)

const fetchInvoices = async () => {
    if (invoices.value.length > 0) return
    loadingInvoices.value = true
    try {
        const res = await apiClient.get('/invoices')
        invoices.value = res.data.data
    } catch (e) {
        console.error('Failed to load invoices', e)
    } finally {
        loadingInvoices.value = false
    }
}

const getStatusColor = (status) => {
    const s = status.toLowerCase()
    if (s === 'paid' || s === 'completed') return 'success'
    if (s === 'pending') return 'warning'
    return 'error'
}

const formatDate = (dateStr) => {
    if (!dateStr) return '-'
    const d = new Date(dateStr)
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
}

const downloadInvoice = (id) => {
    selectedInvoiceId.value = id
    showInvoiceModal.value = true
}

watch(activeTab, (newVal) => {
    router.replace({ query: { ...route.query, tab: newVal } })
    if (newVal === 'transactions') fetchInvoices()
})

onMounted(() => {
    if (activeTab.value === 'transactions') fetchInvoices()
})

watch(() => route.query.tab, (newTab) => {
  if (newTab) {
    activeTab.value = newTab
  }
})
</script>

<style scoped>
.account-header {
  background: linear-gradient(135deg, rgba(224, 0, 108, 0.1) 0%, rgba(15, 12, 18, 1) 100%);
}

.glow-overlay {
  position: absolute;
  top: -50%;
  right: -20%;
  width: 60%;
  height: 200%;
  background: radial-gradient(circle at center, rgba(224, 0, 108, 0.1) 0%, transparent 70%);
  transform: rotate(-15deg);
  pointer-events: none;
}

.bg-surface {
  background: rgba(255, 255, 255, 0.02) !important;
  backdrop-filter: blur(20px);
}

.border-subtle {
    border: 4px solid rgba(255,255,255,0.05);
}

.inv-row {
    transition: background 0.2s ease;
}

.inv-row:hover {
    background: rgba(255, 255, 255, 0.03);
}

.height-16 {
    height: 16px !important;
    font-size: 8px !important;
}

.text-tiny {
    font-size: 10px !important;
    letter-spacing: 0.2px;
}
</style>
