<template>
  <v-dialog v-model="internalShow" max-width="800px" persistent>
    <v-card class="invoice-container bg-white text-black pa-8 overflow-y-auto" style="height: 90vh;">
      <div v-if="loading" class="d-flex align-center justify-center fill-height">
        <v-progress-circular indeterminate color="primary"></v-progress-circular>
      </div>

      <div v-else-if="invoice" class="invoice-content">
        <!-- Header -->
        <div class="d-flex justify-space-between mb-8 border-b pb-6">
          <div>
            <h1 class="text-h4 font-weight-black text-primary mb-1">INVOICE</h1>
            <p class="text-grey-darken-1">#{{ invoice.invoice_number }}</p>
          </div>
          <div class="w-50 align-center justify-content-end d-flex gap-2">
            <img src="/images/logo.png" alt="Social Bhumis" style="height:7vw !important" class="mb-2" />
          
          <div class="text-right text-justify">
            <h4 class="text-h6 font-weight-bold mb-1">Social Bhumis</h4>
            <p class="text-caption text-grey-darken-1 mb-0">WZ 1164, RANIBAGH</p>
            <p class="text-caption text-grey-darken-1 mb-0">New Delhi, Delhi, India - 110034</p>
            <p class="text-caption text-grey-darken-1">support@socialbhumis.in</p>
          </div>
          </div>
        </div>

        <!-- Billing Info -->
        <v-row class="mb-8">
          <v-col cols="6">
            <h6 class="text-overline text-grey-darken-1 mb-2">Billed To</h6>
            <h5 class="text-h6 font-weight-bold mb-1">{{ invoice.user?.name }}</h5>
            <p class="text-body-2 text-grey-darken-1">{{ invoice.user?.email }}</p>
            <p v-if="invoice.user?.billing_address" class="text-caption text-grey-darken-1 mb-0 mt-1" style="white-space: pre-line;">{{ invoice.user.billing_address }}</p>
          </v-col>
          <v-col cols="6" class="text-right">
            <h6 class="text-overline text-grey-darken-1 mb-2">Date Issued</h6>
            <h5 class="text-h6 font-weight-bold mb-4">{{ formatDate(invoice.issued_at) }}</h5>
            
            <h6 class="text-overline text-grey-darken-1 mb-2">Status</h6>
            <v-chip color="success" size="small" variant="flat" class="text-uppercase font-weight-black">
              {{ invoice.status }}
            </v-chip>
          </v-col>
        </v-row>

        <!-- Table -->
        <table class="w-100 invoice-table mb-8">
          <thead>
            <tr class="bg-grey-lighten-4">
              <th class="text-left pa-4 text-overline">Description</th>
              <th class="text-right pa-4 text-overline">Amount</th>
            </tr>
          </thead>
          <tbody>
            <tr class="border-b">
              <td class="pa-4">
                <div class="font-weight-bold">{{ invoice.order?.plan?.name }} Plan Subscription</div>
                <div class="text-caption text-grey-darken-1">Payment via {{ capitalize(invoice.order?.gateway) }}</div>
                <div class="text-caption text-grey-darken-1 mt-1" style="font-family: monospace;" v-if="invoice.order?.gateway_transaction_id">
                  Transaction ID: {{ invoice.order?.gateway_transaction_id }}
                </div>
              </td>
              <td class="text-right pa-4 font-weight-bold">
                {{ invoice.formatted_amount }}
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr>
              <td class="text-right pa-4 font-weight-bold text-overline">Total</td>
              <td class="text-right pa-4 text-h5 font-weight-black text-primary">
                {{ invoice.formatted_amount }}
              </td>
            </tr>
          </tfoot>
        </table>

        <!-- Footer -->
        <div class="text-center pt-8 border-t mt-auto">
          <p class="text-body-2 text-grey-darken-1 mb-6">Thank you for your business!</p>
          <div class="d-flex justify-center gap-4 no-print">
            <v-btn variant="outlined" color="grey-darken-2" prepend-icon="mdi-printer" @click="printInvoice">
              Print / Save PDF
            </v-btn>
            <v-btn color="primary" @click="internalShow = false">
              Close
            </v-btn>
          </div>
        </div>
      </div>

      <div v-else class="text-center pa-12">
        <v-icon color="error" size="48">mdi-alert-circle</v-icon>
        <p class="mt-4">Failed to load invoice details.</p>
        <v-btn color="primary" class="mt-4" @click="internalShow = false">Back</v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, watch, computed } from 'vue'
import apiClient from '@/api'

const props = defineProps({
  show: Boolean,
  invoiceId: [Number, String]
})

const emit = defineEmits(['update:show'])

const internalShow = computed({
  get: () => props.show,
  set: (val) => emit('update:show', val)
})

const invoice = ref(null)
const loading = ref(false)

const fetchInvoice = async () => {
  if (!props.invoiceId) return
  loading.value = true
  try {
    const res = await apiClient.get(`/invoices/${props.invoiceId}`)
    invoice.value = res.data.data
  } catch (e) {
    console.error('Failed to load invoice', e)
  } finally {
    loading.value = false
  }
}

watch(() => props.show, (newVal) => {
  if (newVal) fetchInvoice()
})

const formatDate = (date) => {
  if (!date) return '-'
  return new Date(date).toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric'
  })
}

const capitalize = (str) => {
  if (!str) return ''
  return str.charAt(0).toUpperCase() + str.slice(1)
}

const printInvoice = () => {
  window.print()
}
</script>

<style scoped>
.invoice-container {
  font-family: 'Inter', sans-serif;
}

.invoice-table {
  border-collapse: collapse;
}

.invoice-table th, .invoice-table td {
  border-bottom: 1px solid #efefef;
}

.w-100 {
  width: 100%;
}

</style>

<style>
@media print {
  @page {
    size: A4;
    margin: 20mm;
  }
  
  /* Hide everything by default */
  body * {
    visibility: hidden;
  }
  
  /* Force hide specific global elements */
  .v-alert, 
  .v-alert *,
  .v-toolbar__content, 
  .v-toolbar__content *,
  .v-navigation-drawer,
  .v-navigation-drawer * {
    display: none !important;
  }

  /* Restore visibility for the modal content */
  .v-overlay__content, 
  .v-overlay__content * {
    visibility: visible !important;
  }
  
  /* Modal Positioning for Print */
  .v-overlay__content {
    position: absolute !important;
    left: 0 !important;
    top: 0 !important;
    width: 100% !important;
    max-width: 100% !important;
    height: auto !important;
    margin: 0 !important;
    padding: 0 !important;
    box-shadow: none !important;
    overflow: visible !important;
    background: white !important;
  }
  
  /* Ensure the image is visible and sized correctly */
  .invoice-container img {
    height: 80px !important;
    width: auto !important;
     max-width: 200px !important;
    object-fit: contain !important;
  }

  .invoice-container {
    padding: 0 !important;
    margin: 0 !important;
    box-shadow: none !important;
    border: none !important;
    height: auto !important;
    width: 100% !important;
  }

  .no-print,
  .v-overlay__scrim {
    display: none !important;
  }
}
</style>
