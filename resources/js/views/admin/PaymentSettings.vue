<template>
    <v-container fluid>
        <v-row>
            <v-col cols="12">
                <v-card class="mb-4">
                    <v-card-title>Payment Gateways</v-card-title>
                    <v-card-text>Manage your payment providers and API keys.</v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-row v-if="loading">
             <v-col cols="12" class="text-center">
                 <v-progress-circular indeterminate color="primary"></v-progress-circular>
             </v-col>
        </v-row>

        <v-row v-else>
            <v-col cols="12" md="6" v-for="(gateway, provider) in gateways" :key="provider">
                <v-card class="h-100" :border="gateway.is_active" :color="gateway.is_active ? 'surface' : 'background'" elevation="0">
                    <v-card-item>
                        <template v-slot:prepend>
                            <v-icon :color="gateway.is_active ? 'success' : 'grey'" size="large">
                                {{ getIcon(provider) }}
                            </v-icon>
                        </template>
                        <v-card-title class="text-capitalize">
                            {{ provider }}
                        </v-card-title>
                        <template v-slot:append>
                            <v-switch
                                v-model="gateway.is_active"
                                color="success"
                                hide-details
                                density="compact"
                            ></v-switch>
                        </template>
                    </v-card-item>
                    
                    <v-divider></v-divider>

                    <v-card-text>
                        <v-form>
                            <v-select
                                v-model="gateway.mode"
                                label="Mode"
                                :items="['sandbox', 'live']"
                                variant="outlined"
                                density="compact"
                                class="mb-2"
                            ></v-select>

                            <v-text-field
                                v-model="gateway.key"
                                label="Public Key / Merchant ID"
                                variant="outlined"
                                density="compact"
                                type="password"
                                autocomplete="new-password"
                            ></v-text-field>

                            <v-text-field
                                v-model="gateway.secret"
                                label="Secret Key / Salt"
                                variant="outlined"
                                density="compact"
                                type="password"
                                autocomplete="new-password"
                                placeholder="********"
                            ></v-text-field>
                        </v-form>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-row>
            <v-col cols="12" class="d-flex justify-end">
                <v-btn color="primary" size="large" @click="saveSettings" :loading="saving">
                    Save Changes
                </v-btn>
            </v-col>
        </v-row>
        
        <v-snackbar v-model="snackbar" :color="snackbarColor">
            {{ snackbarText }}
            <template v-slot:actions>
                <v-btn variant="text" @click="snackbar = false">Close</v-btn>
            </template>
        </v-snackbar>
    </v-container>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import apiClient from '@/api';

const loading = ref(true);
const saving = ref(false);
const gateways = ref({});
const snackbar = ref(false);
const snackbarText = ref('');
const snackbarColor = ref('success');

const getIcon = (provider) => {
    const icons = {
        stripe: 'mdi-credit-card',
        razorpay: 'mdi-currency-inr',
        paypal: 'mdi-paypal',
        phonepe: 'mdi-cellphone',
        paytm: 'mdi-wallet'
    };
    return icons[provider] || 'mdi-cash';
};

const fetchSettings = async () => {
    try {
        const res = await apiClient.get('/admin/payment-settings'); 
        if (res.data) {
             // Mapping array to object for easier v-model binding if needed, or just iterate array
             // The controller returns 'gateways' as array or keyed array?
             // Previous code: $gateways[$provider] = ...
             // So it's an associative array (Object in JSON).
             gateways.value = res.data.gateways;
        }
    } catch (e) {
        console.error(e);
        const msg = e.response?.data?.message || e.message || 'Failed to load settings';
        showSnackbar(msg, 'error');
    } finally {
        loading.value = false;
    }
};

const saveSettings = async () => {
    saving.value = true;
    try {
        await apiClient.put('/admin/payment-settings', { gateways: gateways.value });
        showSnackbar('Settings saved successfully');
    } catch (e) {
        showSnackbar('Failed to save settings', 'error');
    } finally {
        saving.value = false;
    }
};

const showSnackbar = (text, color = 'success') => {
    snackbarText.value = text;
    snackbarColor.value = color;
    snackbar.value = true;
};

onMounted(() => {
    fetchSettings();
});
</script>
