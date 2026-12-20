<template>
  <v-container fluid class="fill-height bg-background justify-center">
    <v-card width="100%" max-width="450" class="pa-8 rounded-xl" elevation="12" border="white opacity-10">
      <div class="text-center mb-8 d-flex align-center justify-center">
        <v-img src="/images/logo.png" width="56" height="56" contain class="mr-2" style="max-width: 56px"></v-img>
        <h1 class="text-h4 font-weight-black text-white mb-0">
          Social<span class="text-primary">Bhumis</span>
        </h1>
      </div>

      <v-form @submit.prevent="handleLogin" v-model="valid">
        <v-text-field
          v-model="email"
          label="Email Address"
          type="email"
          variant="outlined"
          color="primary"
          prepend-inner-icon="mdi-email-outline"
          :rules="[v => !!v || 'Email is required']"
          required
          class="mb-4"
        ></v-text-field>

        <v-text-field
          v-model="password"
          label="Password"
          type="password"
          variant="outlined"
          color="primary"
          prepend-inner-icon="mdi-lock-outline"
          :rules="[v => !!v || 'Password is required']"
          required
          class="mb-2"
        ></v-text-field>

        <div class="d-flex justify-space-between align-center mb-4">
          <v-checkbox
            v-model="remember"
            label="Remember me for 30 days"
            color="primary"
            hide-details
            density="compact"
            class="ma-0 pa-0"
          ></v-checkbox>
          
          <v-btn variant="text" size="small" color="primary" class="font-weight-bold px-0">
            Forgot Password?
          </v-btn>
        </div>

        <div class="d-flex justify-center ga-3 mb-6">
           <v-btn
            href="/auth/google"
            color="#DB4437"
            variant="outlined"
            prepend-icon="mdi-google"
            width="48%"
            style="border-color: #DB4437;"
          >
            Google
          </v-btn>
           <v-btn
            href="/auth/facebook"
            color="#1877F2"
            variant="outlined"
            prepend-icon="mdi-facebook"
            width="48%"
            style="border-color: #1877F2;"
          >
            Facebook
          </v-btn>
        </div>

        <div class="d-flex align-center justify-space-between mb-4">
             <v-divider></v-divider>
             <span class="mx-3 text-caption text-grey">OR</span>
             <v-divider></v-divider>
        </div>

        <v-alert v-if="authStore.error" type="error" variant="tonal" class="mb-4">
          {{ authStore.error }}
        </v-alert>

        <v-btn
          type="submit"
          color="primary"
          size="large"
          block
          rounded="pill"
          :loading="authStore.loading"
          class="font-weight-bold"
        >
          Login
        </v-btn>
      </v-form>

      <div class="text-center mt-8 text-white opacity-60">
        Don't have an account? 
        <v-btn variant="text" color="primary" class="font-weight-bold" to="/register">
          Sign Up
        </v-btn>
      </div>
    </v-card>
  </v-container>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'

const router = useRouter()
const authStore = useAuthStore()

const email = ref('')
const password = ref('')
const remember = ref(false)
const valid = ref(false)

const handleLogin = async () => {
  if (!email.value || !password.value) return
  
  const success = await authStore.login(email.value, password.value, remember.value)
  if (success) {
    if (authStore.isAdmin) {
      router.push('/admin')
    } else {
      router.push('/dashboard')
    }
  }
}
</script>
