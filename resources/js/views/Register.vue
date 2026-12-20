<template>
  <v-container fluid class="fill-height bg-background justify-center">
    <v-card width="100%" max-width="500" class="pa-8 rounded-xl" elevation="12" border="white opacity-10">
      <div class="text-center mb-8 d-flex align-center justify-center">
        <v-img src="/images/logo.png" width="56" height="56" contain class="mr-2" style="max-width: 56px"></v-img>
        <h1 class="text-h4 font-weight-black text-white mb-0">
          Social<span class="text-primary">Bhumis</span>
        </h1>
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

      <v-form @submit.prevent="handleRegister" v-model="valid">
        <v-text-field
          v-model="name"
          label="Full Name"
          variant="outlined"
          color="primary"
          prepend-inner-icon="mdi-account-outline"
          :rules="[v => !!v || 'Name is required']"
          required
          class="mb-4"
        ></v-text-field>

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
          :rules="[v => !!v || 'Password is required', v => v.length >= 8 || 'Min 8 characters']"
          required
          class="mb-4"
        ></v-text-field>

        <v-text-field
          v-model="passwordConfirmation"
          label="Confirm Password"
          type="password"
          variant="outlined"
          color="primary"
          prepend-inner-icon="mdi-lock-check-outline"
          :rules="[v => !!v || 'Please confirm your password', v => v === password || 'Passwords do not match']"
          required
          class="mb-6"
        ></v-text-field>

        <v-btn
          type="submit"
          color="primary"
          size="large"
          block
          rounded="pill"
          :loading="loading"
          class="font-weight-bold"
        >
          Create Account
        </v-btn>
      </v-form>

      <div class="text-center mt-8 text-white opacity-60">
        Already have an account? 
        <v-btn variant="text" color="primary" class="font-weight-bold" to="/login">
          Login
        </v-btn>
      </div>
    </v-card>
  </v-container>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import axios from 'axios'
import { useAuthStore } from '@/store/auth'

const router = useRouter()
const authStore = useAuthStore()

const name = ref('')
const email = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const valid = ref(false)
const loading = ref(false)

const handleRegister = async () => {
  loading.value = true
  try {
    const response = await axios.post('/api/v1/auth/register', {
      name: name.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value
    })
    
    if (response.data.success) {
      // Auto login after registration
      await authStore.login(email.value, password.value)
      router.push('/dashboard')
    }
  } catch (err) {
    console.error('Registration failed', err)
  } finally {
    loading.value = false
  }
}
</script>
