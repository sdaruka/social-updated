<template>
  <div class="security-settings">
    <v-card class="bg-transparent border-0 pa-0">
      <v-card-title class="px-0 pt-0 pb-4">
        <h3 class="text-h6 font-weight-bold text-white">Security & Login</h3>
        <p class="text-caption text-grey-darken-1">Manage your password and security preferences.</p>
      </v-card-title>

      <!-- Change Password Section -->
      <v-form @submit.prevent="changePassword" ref="formRef">
        <h4 class="text-subtitle-2 font-weight-bold text-white mb-3">Change Password</h4>
        <v-row dense>
          <v-col cols="12">
            <v-text-field
              label="Current Password"
              v-model="passwordForm.current_password"
              variant="outlined"
              density="compact"
              type="password"
              class="text-tiny"
              color="primary"
              :error-messages="errors.current_password"
            ></v-text-field>
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              label="New Password"
              v-model="passwordForm.password"
              variant="outlined"
              density="compact"
              type="password"
              class="text-tiny"
              color="primary"
              :error-messages="errors.password"
              hint="Min 8 characters"
            ></v-text-field>
          </v-col>
          <v-col cols="12" md="6">
            <v-text-field
              label="Confirm New Password"
              v-model="passwordForm.password_confirmation"
              variant="outlined"
              density="compact"
              type="password"
              class="text-tiny"
              color="primary"
            ></v-text-field>
          </v-col>
        </v-row>

        <div class="d-flex justify-end mt-4">
          <v-btn
            color="primary"
            type="submit"
            :loading="loading"
            class="font-weight-bold px-6 text-tiny"
            rounded="pill"
            size="small"
          >
            Update Password
          </v-btn>
        </div>
      </v-form>

      <v-divider class="my-6 border-white border-opacity-10"></v-divider>

      <!-- 2FA Section (Placeholder) -->
      <!-- 2FA Section (Placeholder) -->
      <div>
        <div class="d-flex justify-space-between align-center mb-2">
            <div>
                 <h4 class="text-subtitle-2 font-weight-bold text-white">Two-Factor Authentication</h4>
                 <p class="text-caption text-grey">Add an extra layer of security to your account.</p>
            </div>
            <div class="d-flex align-center">
                 <v-chip size="x-small" color="warning" variant="flat" class="font-weight-bold mr-3">COMING SOON</v-chip>
                 <v-switch color="primary" hide-details density="compact" disabled></v-switch>
            </div>
        </div>
      </div>
      
       <v-divider class="my-6 border-white border-opacity-10"></v-divider>

       <!-- Session Control -->
       <div>
            <h4 class="text-subtitle-2 font-weight-bold text-white mb-2">Active Sessions</h4>
            <p class="text-caption text-grey mb-4">Log out of all other devices if you suspect unauthorized access.</p>
             <v-btn variant="outlined" color="error" size="small" class="text-tiny font-weight-bold" prepend-icon="mdi-logout-variant" @click="logoutOthers" :loading="loadingLogout">
                Log Out All Other Devices
            </v-btn>
       </div>

    </v-card>

    <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000" location="top">
      {{ snackbar.text }}
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, reactive } from 'vue'
import apiClient from '@/api'

const loading = ref(false)
const formRef = ref(null)

const passwordForm = reactive({
  current_password: '',
  password: '',
  password_confirmation: ''
})

const errors = reactive({
    current_password: [],
    password: []
})

const snackbar = reactive({
  show: false,
  text: '',
  color: 'success'
})

const loadingLogout = ref(false)

const logoutOthers = async () => {
    if (!confirm('Are you sure you want to log out of all other devices?')) return
    
    loadingLogout.value = true
    try {
        const res = await apiClient.post('/auth/logout-others')
        if (res.data.success) {
            showSnackbar('Logged out of all other sessions.', 'success')
        }
    } catch (e) {
        showSnackbar('Failed to log out others.', 'error')
    } finally {
        loadingLogout.value = false
    }
}

const changePassword = async () => {
  loading.value = true
  errors.current_password = []
  errors.password = []
  
  try {
    const res = await apiClient.put('/auth/password', passwordForm)
    if (res.data.success) {
      showSnackbar('Password updated successfully!', 'success')
      // Reset form
      passwordForm.current_password = ''
      passwordForm.password = ''
      passwordForm.password_confirmation = ''
    }
  } catch (e) {
    if (e.response && e.response.status === 422) {
        const errs = e.response.data.errors
        if (errs.current_password) errors.current_password = errs.current_password
        if (errs.password) errors.password = errs.password
        showSnackbar('Please fix the errors below.', 'error')
    } else {
        showSnackbar('Failed to update password.', 'error')
    }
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
