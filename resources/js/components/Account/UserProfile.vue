<template>
  <div class="user-profile">
    <v-card class="bg-transparent border-0 pa-0">
      <v-card-title class="px-0 pt-0 pb-4">
        <h3 class="text-h6 font-weight-bold text-white">Profile Details</h3>
        <p class="text-caption text-grey-darken-1">Manage your personal information and address.</p>
      </v-card-title>

      <v-form @submit.prevent="saveProfile" :disabled="loading">
        <!-- Personal Info -->
        <v-row dense>
          <v-col cols="12" md="6">
            <v-text-field
              label="Full Name"
              v-model="form.name"
              variant="outlined"
              density="compact"
              class="text-tiny"
              color="primary"
            ></v-text-field>
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              label="Email Address"
              v-model="form.email"
              variant="outlined"
              density="compact"
              disabled
              class="text-tiny"
            ></v-text-field>
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              label="Phone Number"
              v-model="form.phone"
              variant="outlined"
              density="compact"
              class="text-tiny"
              color="primary"
              placeholder="+1 (555) 000-0000"
            ></v-text-field>
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              label="Company Name"
              v-model="form.company"
              variant="outlined"
              density="compact"
              class="text-tiny"
              color="primary"
            ></v-text-field>
          </v-col>
        </v-row>

        <v-divider class="my-6 border-white border-opacity-10"></v-divider>

        <!-- Address Info -->
        <div class="d-flex justify-space-between align-center mb-4">
           <div>
             <h3 class="text-subtitle-2 font-weight-bold text-white">Address</h3>
           </div>
           <v-btn
             size="small"
             variant="text"
             color="primary"
             prepend-icon="mdi-crosshairs-gps"
             @click="detectLocation"
             :loading="locating"
             class="text-tiny font-weight-bold"
           >
             Auto-Detect Location
           </v-btn>
        </div>

        <v-row dense>
          <v-col cols="12">
            <v-text-field
              label="Address Line 1"
              v-model="form.address_line1"
              variant="outlined"
              density="compact"
              class="text-tiny"
              color="primary"
            ></v-text-field>
          </v-col>
           <v-col cols="12">
            <v-text-field
              label="Address Line 2"
              v-model="form.address_line2"
              variant="outlined"
              density="compact"
              class="text-tiny"
              color="primary"
            ></v-text-field>
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              label="City"
              v-model="form.city"
              variant="outlined"
              density="compact"
              class="text-tiny"
              color="primary"
            ></v-text-field>
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              label="State / Region"
              v-model="form.state"
              variant="outlined"
              density="compact"
              class="text-tiny"
              color="primary"
            ></v-text-field>
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              label="Zip / Postal Code"
              v-model="form.postal_code"
              variant="outlined"
              density="compact"
              class="text-tiny"
              color="primary"
            ></v-text-field>
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              label="Country"
              v-model="form.country"
              variant="outlined"
              density="compact"
              class="text-tiny"
              color="primary"
            ></v-text-field>
          </v-col>
        </v-row>

        <div class="d-flex justify-end mt-6">
          <v-btn
            color="primary"
            type="submit"
            :loading="loading"
            prepend-icon="mdi-content-save"
            class="font-weight-bold px-6"
            rounded="pill"
          >
            Save Changes
          </v-btn>
        </div>
      </v-form>
    </v-card>

    <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000" location="top">
      {{ snackbar.text }}
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { useAuthStore } from '@/store/auth'
import apiClient from '@/api'

const authStore = useAuthStore()
const loading = ref(false)
const locating = ref(false)

const form = reactive({
  name: '',
  email: '',
  phone: '',
  company: '',
  address_line1: '',
  address_line2: '',
  city: '',
  state: '',
  postal_code: '',
  country: ''
})

const snackbar = reactive({
  show: false,
  text: '',
  color: 'success'
})

onMounted(() => {
  const user = authStore.user
  if (user) {
    form.name = user.name || ''
    form.email = user.email || ''
    form.phone = user.phone || ''
    form.company = user.company || ''
    form.address_line1 = user.address_line1 || ''
    form.address_line2 = user.address_line2 || ''
    form.city = user.city || ''
    form.state = user.state || ''
    form.postal_code = user.postal_code || ''
    form.country = user.country || ''
  }
})

const detectLocation = async () => {
  locating.value = true
  
  if (!navigator.geolocation) {
     // Fallback if browser doesn't support it
     return fallbackToIpLocation()
  }

  navigator.geolocation.getCurrentPosition(
    async (position) => {
      try {
        const { latitude, longitude } = position.coords
        // Use OpenStreetMap Nominatim (Free, no key required)
        const response = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${latitude}&lon=${longitude}`)
        const data = await response.json()
        
        if (data && data.address) {
           const addr = data.address
           
           form.address_line1 = addr.road || addr.pedestrian || addr.suburb || ''
           form.address_line2 = addr.neighbourhood || addr.residential || ''
           form.city = addr.city || addr.town || addr.village || addr.county || ''
           form.state = addr.state || ''
           form.postal_code = addr.postcode || ''
           form.country = addr.country || ''
           
           showSnackbar('Precision location detected! 🎯', 'success')
        } else {
           fallbackToIpLocation()
        }
      } catch (e) {
        console.error('Reverse geocoding failed', e)
        fallbackToIpLocation()
      } finally {
        locating.value = false
      }
    },
    (error) => {
      console.warn('Geolocation permission denied or failed', error)
      fallbackToIpLocation()
    },
    { enableHighAccuracy: true, timeout: 5000, maximumAge: 0 }
  )
}

const fallbackToIpLocation = async () => {
  try {
    const res = await apiClient.get('/user/location')
    if (res.data.success) {
      const data = res.data.data
      if (data.city) form.city = data.city
      if (data.region) form.state = data.region
      if (data.country) form.country = data.country
      if (data.zip) form.postal_code = data.zip
      
      showSnackbar('Location detected via IP (Approximate).', 'info')
    }
  } catch (e) {
    console.error(e)
    showSnackbar('Could not detect location automatically.', 'error')
  } finally {
    locating.value = false
  }
}

const saveProfile = async () => {
  loading.value = true
  try {
    const res = await apiClient.put('/user/profile', form)
    if (res.data.success) {
      // Update auth store with new user data
      authStore.user = res.data.data
      showSnackbar('Profile updated successfully!', 'success')
    }
  } catch (e) {
    console.error(e)
    showSnackbar('Failed to update profile.', 'error')
  } finally {
    loading.value = false
  }
}

const showSnackbar = (text, color) => {
  snackbar.text = text
  snackbar.color = color
  snackbar.show = true
}
</script>

<style scoped>
.text-tiny {
  font-size: 13px !important;
}
</style>
