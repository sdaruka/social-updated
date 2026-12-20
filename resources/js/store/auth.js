import { defineStore } from 'pinia'
import axios from 'axios'
import apiClient from '@/api'

export const useAuthStore = defineStore('auth', {
    state: () => {
        let initialUser = null
        try {
            const raw = localStorage.getItem('user') || sessionStorage.getItem('user')
            initialUser = raw ? JSON.parse(raw) : null
        } catch {
            initialUser = null
        }

        return {
            user: initialUser,
            token: localStorage.getItem('token') || sessionStorage.getItem('token') || null,
            loading: false,
            error: null,
        }
    },
    getters: {
        isAuthenticated: (state) => !!state.token,
        isAdmin: (state) => {
            const role = state.user?.role?.toLowerCase();
            return role === 'admin' || role === 'super admin';
        },
    },
    actions: {
        async login(email, password, remember = false) {
            this.loading = true
            this.error = null
            try {
                await axios.get('/sanctum/csrf-cookie')
                const response = await apiClient.post('/auth/login', {
                    email,
                    password,
                    device_name: 'web'
                })

                const { token, user } = response.data

                this.token = token
                this.user = user

                // Persist based on 'remember' choice
                if (remember) {
                    localStorage.setItem('token', token)
                    localStorage.setItem('user', JSON.stringify(user))
                } else {
                    sessionStorage.setItem('token', token)
                    sessionStorage.setItem('user', JSON.stringify(user))
                    // Clear any old local storage to prevent conflicts
                    localStorage.removeItem('token')
                    localStorage.removeItem('user')
                }

                this.setAuthHeader(token)
                return true
            } catch (err) {
                this.error = err.response?.data?.message || 'Login failed'
                return false
            } finally {
                this.loading = false
            }
        },
        async logout() {
            try {
                await apiClient.post('/auth/logout')
            } catch (err) {
                console.error('Logout failed', err)
            } finally {
                this.token = null
                this.user = null
                localStorage.removeItem('token')
                localStorage.removeItem('user')
                sessionStorage.removeItem('token')
                sessionStorage.removeItem('user')
                delete axios.defaults.headers.common['Authorization']
            }
        },
        async fetchUser() {
            try {
                const response = await apiClient.get('/auth/me')
                this.user = response.data.user

                // Save to the storage that has the token
                if (localStorage.getItem('token')) {
                    localStorage.setItem('user', JSON.stringify(this.user))
                } else if (sessionStorage.getItem('token')) {
                    sessionStorage.setItem('user', JSON.stringify(this.user))
                }
            } catch (err) {
                this.logout()
            }
        },
        async initializeAuth() {
            const localToken = localStorage.getItem('token')
            const localUser = localStorage.getItem('user')
            const sessionToken = sessionStorage.getItem('token')
            const sessionUser = sessionStorage.getItem('user')

            const token = localToken || sessionToken
            const user = localUser || sessionUser

            if (token && user) {
                try {
                    this.token = token
                    this.user = JSON.parse(user)
                    // DATA DEBUG

                    this.setAuthHeader(token)
                    await this.fetchUser() // Wait for fresh user data from server
                } catch (e) {
                    console.error("Auth initialization failed:", e)
                    this.token = null
                    this.user = null
                    localStorage.removeItem('token')
                    localStorage.removeItem('user')
                    sessionStorage.removeItem('token')
                    sessionStorage.removeItem('user')
                }
            } else {
                // No token/user found
            }
        },
        setAuthHeader(token) {
            if (token) {
                axios.defaults.headers.common['Authorization'] = `Bearer ${token}`
            } else {
                delete axios.defaults.headers.common['Authorization']
            }
        }
    }
})
