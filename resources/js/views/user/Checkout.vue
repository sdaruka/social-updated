<template>
    <v-container fluid>
        <v-row justify="center">
            <v-col cols="12" md="8">
                <h1 class="text-h4 font-weight-bold mb-6">Checkout</h1>

                <v-card v-if="loading" class="pa-8 text-center">
                    <v-progress-circular indeterminate color="primary"></v-progress-circular>
                </v-card>

                <div v-else-if="plan">
                    <v-row>
                        <!-- Order Summary -->
                        <v-col cols="12" md="7">
                            <v-card class="mb-4 rounded-lg" border flat>
                                <v-card-title>Order Summary</v-card-title>
                                <v-card-text>
                                    <div class="d-flex justify-space-between align-center mb-2">
                                        <div class="text-subtitle-1 font-weight-bold">{{ plan.name }} Plan</div>
                                        <div class="text-h6">{{ formatPrice(plan.price) }}</div>
                                    </div>
                                    <v-divider class="my-3"></v-divider>
                                    <div class="d-flex justify-space-between text-body-2">
                                        <span class="text-medium-emphasis">Billing Cycle</span>
                                        <span>{{ plan.duration_in_days == 365 ? 'Yearly' : 'Monthly' }}</span>
                                    </div>
                                </v-card-text>
                            </v-card>

                            <v-card class="rounded-lg" border flat>
                                <v-card-title>Payment Method</v-card-title>
                                <v-card-text>
                                    <div class="payment-methods">
                                        <v-card v-for="gateway in gateways" :key="gateway.provider"
                                            :class="['payment-card', { 'selected': selectedGateway === gateway.provider }]"
                                            @click="selectedGateway = gateway.provider" variant="outlined" hover>
                                            <div class="d-flex align-center pa-3">
                                                <div class="payment-icon mr-3">
                                                    <!-- Razorpay Icon -->
                                                    <svg v-if="gateway.provider === 'razorpay'" width="40" height="40"
                                                        viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
                                                        <rect width="40" height="40" rx="8" fill="#3395FF" />
                                                        <path d="M28 10L12 26L16 30L32 14z" fill="white" />
                                                        <path d="M12 18L8 22L12 26L16 22z" fill="white" opacity="0.7" />
                                                    </svg>

                                                    <!-- PayPal Icon -->
                                                    <svg v-else-if="gateway.provider === 'paypal'" width="40"
                                                        height="40" viewBox="0 0 40 40"
                                                        xmlns="http://www.w3.org/2000/svg">
                                                        <rect width="40" height="40" rx="8" fill="#0070BA" />
                                                        <path
                                                            d="M18 12c2.5 0 4.5 2 4.5 4.5s-2 4.5-4.5 4.5h-2l-1 6h-3l3-15h3z"
                                                            fill="white" />
                                                        <path
                                                            d="M22 16c2.5 0 4.5 2 4.5 4.5s-2 4.5-4.5 4.5h-2l-1 6h-3l3-15h3z"
                                                            fill="#00A0FF" opacity="0.7" />
                                                    </svg>

                                                    <!-- PhonePe Icon -->
                                                    <svg v-else-if="gateway.provider === 'phonepe'" width="40"
                                                        height="40" viewBox="0 0 40 40"
                                                        xmlns="http://www.w3.org/2000/svg">
                                                        <rect width="40" height="40" rx="8" fill="#5f259f" />
                                                        <path
                                                            d="M20 10c-5.5 0-10 4.5-10 10s4.5 10 10 10 10-4.5 10-10-4.5-10-10-10zm0 18c-4.4 0-8-3.6-8-8s3.6-8 8-8 8 3.6 8 8-3.6 8-8 8z"
                                                            fill="white" />
                                                    </svg>

                                                    <!-- Paytm Icon -->
                                                    <svg v-else-if="gateway.provider === 'paytm'" width="40" height="40"
                                                        viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
                                                        <rect width="40" height="40" rx="8" fill="#00baf2" />
                                                        <path d="M15 15h10v10H15z" fill="white" />
                                                    </svg>

                                                    <!-- Stripe/Default Icon -->
                                                    <svg v-else width="40" height="40" viewBox="0 0 40 40"
                                                        xmlns="http://www.w3.org/2000/svg">
                                                        <rect width="40" height="40" rx="8" fill="#635BFF" />
                                                        <path
                                                            d="M25 19.5c0-2.3-1.2-3.6-3.4-3.6-2.3 0-3.8 1.5-3.8 3.8 0 3.2 4.5 2.7 4.5 4.1 0 .6-.5.9-1.2.9-1 0-2.4-.4-3.5-1l-.6 2.7c1.1.5 2.8.8 4 .8 2.6 0 4-1.2 4-4 0-3.3-4.5-2.6-4.5-4.1 0-.5.4-.7 1.1-.7.8 0 2 .3 2.9.7l.6-2.6z"
                                                            fill="white" />
                                                    </svg>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="font-weight-bold text-capitalize">{{ gateway.provider }}
                                                    </div>
                                                    <div class="text-caption text-medium-emphasis">
                                                        {{ gateway.provider === 'razorpay' ? 'For Indian customers' :
                                                            gateway.provider === 'paypal' ? 'International payments' :
                                                        'Credit & Debit cards' }}
                                                    </div>
                                                </div>
                                                <v-chip v-if="gateway.mode === 'sandbox'" size="small" color="warning"
                                                    label>TEST</v-chip>
                                                <v-icon v-if="selectedGateway === gateway.provider"
                                                    color="primary">mdi-check-circle</v-icon>
                                            </div>
                                        </v-card>
                                    </div>

                                    <v-alert v-if="error" type="error" variant="tonal" class="mt-4" closable
                                        @click:close="error = null">
                                        {{ error }}
                                    </v-alert>
                                </v-card-text>
                                <v-card-actions class="pa-4">
                                    <v-btn block color="primary" size="large" :loading="processing"
                                        @click="processPayment" :disabled="!selectedGateway">
                                        Pay {{ formatPrice(plan.price) }}
                                    </v-btn>
                                </v-card-actions>
                            </v-card>
                        </v-col>

                        <!-- Reliability -->
                        <v-col cols="12" md="5">
                            <v-card color="surface-variant" variant="flat" class="rounded-lg">
                                <v-card-text>
                                    <div class="d-flex align-start mb-4">
                                        <v-icon color="success" class="mr-3">mdi-shield-check</v-icon>
                                        <div>
                                            <div class="font-weight-bold">Secure Payment</div>
                                            <div class="text-caption">All transactions are encrypted and secured.</div>
                                        </div>
                                    </div>
                                    <div class="d-flex align-start">
                                        <v-icon color="primary" class="mr-3">mdi-check-decagram</v-icon>
                                        <div>
                                            <div class="font-weight-bold">Instant Activation</div>
                                            <div class="text-caption">Your features will be available immediately after
                                                payment.</div>
                                        </div>
                                    </div>
                                </v-card-text>
                            </v-card>
                        </v-col>
                    </v-row>
                </div>

                <v-alert v-else type="error">Plan not found</v-alert>
            </v-col>
        </v-row>
    </v-container>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import apiClient from '@/api';

const route = useRoute();
const loading = ref(true);
const processing = ref(false);
const plan = ref(null);
const gateways = ref([]);
const selectedGateway = ref(null);
const error = ref(null);
const exchangeRate = ref(1);

// Load Razorpay Script
const loadRazorpay = () => {
    return new Promise((resolve) => {
        const script = document.createElement('script');
        script.src = 'https://checkout.razorpay.com/v1/checkout.js';
        script.onload = () => resolve(true);
        script.onerror = () => resolve(false);
        document.body.appendChild(script);
    });
};

const formatPrice = (price) => {
    // Basic formatting - could be enhanced with Intl.NumberFormat based on currency
    return '$' + parseFloat(price).toFixed(2);
};

const fetchCheckoutData = async () => {
    try {
        const res = await apiClient.get(`/checkout/${route.params.plan}`);
        if (res.data.success) {
            plan.value = res.data.plan;
            gateways.value = res.data.gateways;
            exchangeRate.value = res.data.exchange_rate;

            if (gateways.value.length > 0) {
                selectedGateway.value = gateways.value[0].provider;
            }
        }
    } catch (e) {
        error.value = 'Failed to load checkout details.';
    } finally {
        loading.value = false;
    }
};

const processPayment = async () => {
    processing.value = true;
    error.value = null;

    try {
        const res = await apiClient.post('/v1/checkout/process', {
            plan_id: plan.value.id,
            gateway: selectedGateway.value
        });

        if (res.data.success) {
            if (res.data.type === 'redirect') {
                window.location.href = res.data.url;
            } else if (res.data.type === 'razorpay') {
                await handleRazorpay(res.data);
            }
        } else {
            error.value = res.data.message || 'Payment initiation failed';
        }
    } catch (e) {
        error.value = e.response?.data?.message || 'An error occurred';
    } finally {
        processing.value = false;
    }
};

const handleRazorpay = async (data) => {
    const isLoaded = await loadRazorpay();
    if (!isLoaded) {
        error.value = 'Razorpay SDK failed to load';
        return;
    }

    const options = {
        key: data.key,
        amount: data.amount,
        currency: data.currency,
        name: data.name,
        description: data.description,
        order_id: data.order_id,
        handler: async function (response) {
            // Verify
            try {
                const verifyRes = await apiClient.post('/v1/checkout/verify/razorpay', {
                    razorpay_payment_id: response.razorpay_payment_id,
                    razorpay_order_id: response.razorpay_order_id,
                    razorpay_signature: response.razorpay_signature,
                    order_id: data.local_order_id
                });

                if (verifyRes.data.success || verifyRes.data.redirect_url) {
                    // Redirect to dashboard with success message
                    window.location.href = '/dashboard?payment=success';
                    // Or if using router: router.push({ name: 'dashboard', query: { payment: 'success' } });
                } else {
                    error.value = 'Verification failed';
                }
            } catch (e) {
                error.value = 'Verification Failed';
            }
        },
        prefill: data.prefill,
        theme: {
            color: "#3399cc"
        }
    };

    // We need to inject the local order ID into the verify call.
    // I need to update CheckoutController to return it.

    // For now, I'll instantiate the RZP instance
    const rzp1 = new window.Razorpay(options);
    rzp1.open();
};

onMounted(() => {
    fetchCheckoutData();
});
</script>

<style scoped>
.payment-methods {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.payment-card {
    cursor: pointer;
    transition: all 0.2s ease;
    border: 2px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.payment-card:hover {
    border-color: rgb(var(--v-theme-primary));
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.payment-card.selected {
    border-color: rgb(var(--v-theme-primary));
    background-color: rgba(var(--v-theme-primary), 0.05);
}

.payment-icon {
    flex-shrink: 0;
}
</style>
