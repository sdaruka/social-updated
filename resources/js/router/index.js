import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import DashboardLayout from '@/components/DashboardLayout.vue'

const routes = [
    // Public Routes
    {
        path: '/',
        component: () => import('@/layouts/LandingLayout.vue'),
        children: [
            {
                path: '',
                redirect: { name: 'landing' }
            },
            {
                path: 'landing',
                name: 'landing',
                component: () => import('@/views/Landing.vue'),
                meta: { guest: true }
            },
            {
                path: 'pages/about',
                name: 'about',
                component: () => import('@/views/public/About.vue')
            },
            {
                path: 'pages/contact',
                name: 'contact',
                component: () => import('@/views/public/Contact.vue')
            },
            {
                path: 'legal/privacy-policy',
                name: 'privacy',
                component: () => import('@/views/public/Privacy.vue')
            },
            {
                path: 'legal/terms',
                name: 'terms',
                component: () => import('@/views/public/Terms.vue')
            },
            {
                path: 'legal/refund',
                name: 'refund',
                component: () => import('@/views/public/Refund.vue')
            },
            {
                path: 'legal/cookie',
                name: 'cookie',
                component: () => import('@/views/public/Cookie.vue')
            },
            {
                path: 'legal/aup',
                name: 'aup',
                component: () => import('@/views/public/Aup.vue')
            },
            {
                path: 'legal/dpa',
                name: 'dpa',
                component: () => import('@/views/public/Dpa.vue')
            },
            {
                path: 'legal/disclaimer',
                name: 'disclaimer',
                component: () => import('@/views/public/Disclaimer.vue')
            },
            {
                path: 'legal/data-deletion',
                name: 'data-deletion',
                component: () => import('@/views/public/DataDeletion.vue')
            },
            {
                path: 'legal/shipping',
                name: 'shipping',
                component: () => import('@/views/public/Shipping.vue')
            }
        ]
    },

    {
        path: '/login',
        name: 'login',
        component: () => import('@/views/Login.vue'),
        meta: { guest: true }
    },
    {
        path: '/register',
        name: 'register',
        component: () => import('@/views/Register.vue'),
        meta: { guest: true }
    },
    // User Dashboard Routes
    {
        path: '/',
        component: DashboardLayout,
        meta: { auth: true },
        children: [
            {
                path: '',
                redirect: { name: 'dashboard' }
            },
            {
                path: 'dashboard',
                name: 'dashboard',
                component: () => import('@/views/Dashboard.vue'),
                meta: { title: 'Overview' }
            },
            {
                path: 'social-accounts',
                name: 'social-accounts',
                component: () => import('@/views/SocialAccounts.vue'),
                meta: { title: 'Social Accounts' }
            },
            {
                path: 'messages',
                name: 'messages',
                component: () => import('@/views/Messages.vue'),
                meta: { title: 'Messages' }
            },
            {
                path: 'live',
                name: 'live',
                component: () => import('@/views/LiveStudio.vue'),
                meta: { title: 'Live Studio' }
            },
            {
                path: 'media',
                name: 'media',
                component: () => import('@/views/MediaLibrary.vue'),
                meta: { title: 'Media Library' }
            },
            {
                path: 'posts',
                name: 'posts',
                component: () => import('@/views/PostsList.vue'),
                meta: { title: 'My Posts' }
            },
            {
                path: 'posts/create',
                name: 'create-post',
                component: () => import('@/views/CreatePost.vue'),
                meta: { title: 'Create Post' }
            },
            {
                path: 'posts/:id/edit',
                name: 'edit-post',
                component: () => import('@/views/CreatePost.vue'),
                meta: { title: 'Edit Post' }
            },
            {
                path: 'ai',
                name: 'ai',
                component: () => import('@/views/AIAssistant.vue'),
                meta: { title: 'AI Assistant' }
            },
            {
                path: 'analytics',
                name: 'analytics',
                component: () => import('@/views/Analytics.vue'),
                meta: { title: 'Analytics' }
            },
            {
                path: 'account',
                name: 'account',
                component: () => import('@/views/AccountHub.vue'),
                meta: { title: 'Account Hub' }
            },
            {
                path: 'profile',
                redirect: to => ({ path: '/account', query: { tab: 'profile' } })
            },
            {
                path: 'pricing',
                redirect: to => ({ path: '/account', query: { tab: 'plans' } })
            },
            {
                path: 'checkout/:plan',
                name: 'user.checkout',
                component: () => import('@/views/user/Checkout.vue'),
                meta: { title: 'Checkout' }
            },
            {
                path: 'calendar',
                name: 'calendar',
                component: () => import('@/views/ScheduleCalendar.vue'),
                meta: { title: 'Calendar' }
            },
            {
                path: 'inbox',
                name: 'inbox',
                component: () => import('@/views/Inbox.vue'),
                meta: { title: 'Inbox' }
            },

            {
                path: 'transactions',
                redirect: to => ({ path: '/account', query: { tab: 'transactions' } })
            },
            {
                path: 'settings',
                redirect: to => ({ path: '/account', query: { tab: 'settings' } })
            }
        ]
    },
    // Admin Routes
    {
        path: '/admin',
        component: () => import('@/layouts/AdminLayout.vue'),
        meta: { auth: true, requiresAdmin: true },
        children: [
            {
                path: '',
                name: 'admin',
                redirect: { name: 'admin.dashboard' }
            },
            {
                path: 'dashboard',
                name: 'admin.dashboard',
                component: () => import('@/views/admin/Dashboard.vue'),
                meta: { title: 'Dashboard' }
            },
            {
                path: 'users',
                name: 'admin.users',
                component: () => import('@/views/admin/Users.vue'),
                meta: { title: 'Manage Users' }
            },
            {
                path: 'plans',
                name: 'admin.plans',
                component: () => import('@/views/admin/Plans.vue'),
                meta: { title: 'Manage Plans' }
            },
            {
                path: 'roles',
                name: 'admin.roles',
                component: () => import('@/views/admin/Roles.vue'),
                meta: { title: 'Manage Roles' }
            },
            {
                path: 'ai',
                name: 'admin.ai',
                component: () => import('@/views/admin/AiSettings.vue'),
                meta: { title: 'AI Settings' }
            },
            {
                path: 'social-apps',
                name: 'admin.social-apps',
                component: () => import('@/views/admin/SocialApps.vue'),
                meta: { title: 'Social Apps' }
            },
            {
                path: 'logs',
                name: 'admin.logs',
                component: () => import('@/views/admin/SystemLogs.vue'),
                meta: { title: 'System Logs' }
            },
            {
                path: 'payment-settings',
                name: 'admin.payment-settings',
                component: () => import('@/views/admin/PaymentSettings.vue'),
                meta: { title: 'Payment Settings' }
            },
            {
                path: 'payment-settings',
                name: 'admin.payment-settings',
                component: () => import('@/views/admin/PaymentSettings.vue'),
                meta: { title: 'Payment Settings' }
            },
            {
                path: 'orders',
                name: 'admin.orders',
                component: () => import('@/views/admin/Orders.vue'),
                meta: { title: 'Revenue & Orders' }
            },
            {
                path: 'posts',
                name: 'admin.posts',
                component: () => import('@/views/admin/Posts.vue'),
                meta: { title: 'Manage Posts' }
            },
            // Local fallback inside Admin area
            {
                path: ':pathMatch(.*)*',
                redirect: { name: 'admin.dashboard' }
            }
        ]
    },
    // Global Fallback
    {
        path: '/:pathMatch(.*)*',
        redirect: '/'
    }
]

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior(to, from, savedPosition) {
        if (to.hash) {
            return {
                el: to.hash,
                behavior: 'smooth',
            }
        }
        if (savedPosition) {
            return savedPosition
        }
        return { top: 0 }
    },
})

router.beforeEach((to, from, next) => {
    const authStore = useAuthStore()

    // 0. OAuth Token Capture (from URL hash after OAuth redirect)
    if (window.location.hash && window.location.hash.includes('token=')) {
        const hash = window.location.hash.substring(1)
        const params = new URLSearchParams(hash)
        const token = params.get('token')
        const userJson = params.get('user')

        if (token && userJson) {
            try {
                const user = JSON.parse(decodeURIComponent(userJson))

                // Save to localStorage
                localStorage.setItem('token', token)
                localStorage.setItem('user', JSON.stringify(user))

                // Update auth store
                authStore.token = token
                authStore.user = user
                authStore.setAuthHeader(token)

                // Clean URL hash
                window.history.replaceState(null, '', window.location.pathname + window.location.search)

                // Force navigation to clean route
                return next({ path: to.path, replace: true })
            } catch (e) {
                console.error('Failed to parse OAuth callback data:', e)
            }
        }
    }

    // 1. Root / Landing logic
    if (to.path === '/' || to.path === '/landing') {
        if (authStore.isAuthenticated) {
            // Logged in users go to their respective dashboards
            return next(authStore.isAdmin ? '/admin' : '/dashboard')
        }
        if (to.path === '/') return next('/landing')
        return next()
    }

    // 2. Auth Protection
    if (to.meta.auth && !authStore.isAuthenticated) {
        return next('/login')
    }

    // 3. Admin Protection
    if (to.matched.some(record => record.meta.requiresAdmin)) {
        if (!authStore.isAdmin) {
            return next('/dashboard')
        }
    }

    // 4. Guest Protection (don't show login to logged in users)
    if (to.meta.guest && authStore.isAuthenticated) {
        return next(authStore.isAdmin ? '/admin' : '/dashboard')
    }

    next()
})

export default router
