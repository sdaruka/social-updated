<template>
  <v-app>
    <!-- Navigation Drawer (Sidebar) -->
    <v-navigation-drawer
      v-model="drawer"
      :rail="rail"
      :permanent="!mobile"
      color="background"
      border="white opacity-10"
      width="280"
    >
      <div class="pa-4 d-flex align-center justify-space-between">
        <div class="d-flex align-center cursor-pointer" @click="rail = !rail">
             <v-img src="/images/logo.png" width="32" height="32" contain class="mr-2" style="max-width: 32px"></v-img>
             <span v-if="!rail" class="text-h6 font-weight-black text-white">
               Social<span style="color: #e0006c">Bhumis</span>
             </span>
        </div>
        <v-btn v-if="!rail" icon="mdi-chevron-left" variant="text" size="small" @click.stop="rail = true"></v-btn>
      </div>

      <v-divider class="mx-4 opacity-10"></v-divider>

      <v-list density="compact" class="px-2 mt-2 sidebar-list">
        <!-- Dashboard Section -->
        <v-list-subheader v-if="!rail" class="text-uppercase font-weight-black px-4 mb-1 nav-subheader">Workspace</v-list-subheader>
        
        <v-tooltip :disabled="!rail" text="Dashboard" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/dashboard"
                prepend-icon="mdi-view-grid"
                title="Dashboard"
                rounded="lg"
                class="nav-item"
                color="primary"
                ></v-list-item>
            </div>
          </template>
        </v-tooltip>

        <v-tooltip :disabled="!rail" text="Social Accounts" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/social-accounts"
                prepend-icon="mdi-share-variant"
                title="Social Accounts"
                rounded="lg"
                class="nav-item"
                color="primary"
                ></v-list-item>
            </div>
          </template>
        </v-tooltip>

        <!-- Content Section -->
        <v-list-subheader v-if="!rail" class="text-uppercase font-weight-black px-4 mt-3 mb-1 nav-subheader">Content</v-list-subheader>
         <v-tooltip :disabled="!rail" text="All Posts" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/posts"
                prepend-icon="mdi-format-list-bulleted"
                title="All Posts"
                rounded="lg"
                class="nav-item"
                color="primary"
                ></v-list-item>
            </div>
          </template>
        </v-tooltip>

         <v-tooltip :disabled="!rail" text="Create Post" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/posts/create"
                prepend-icon="mdi-square-edit-outline"
                title="Create Post"
                rounded="lg"
                class="nav-item"
                color="primary"
                ></v-list-item>
            </div>
          </template>
        </v-tooltip>

         <v-tooltip :disabled="!rail" text="Schedule Post" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/calendar"
                prepend-icon="mdi-calendar-month"
                title="Schedule Post"
                rounded="lg"
                class="nav-item"
                color="primary"
                ></v-list-item>
            </div>
          </template>
        </v-tooltip>
        
         <v-tooltip :disabled="!rail" text="Media Library" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/media"
                prepend-icon="mdi-image-multiple"
                title="Media Library"
                rounded="lg"
                class="nav-item"
                color="primary"
                ></v-list-item>
            </div>
          </template>
        </v-tooltip>

        <!-- Engagement Section -->
        <v-list-subheader v-if="!rail" class="text-uppercase font-weight-black px-4 mt-3 mb-1 nav-subheader">Engagement</v-list-subheader>
         <v-tooltip :disabled="!rail" text="Go Live" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/live"
                prepend-icon="mdi-broadcast"
                title="Go Live"
                rounded="lg"
                class="nav-item"
                color="red"
                ></v-list-item>
            </div>
          </template>
        </v-tooltip>

         <v-tooltip :disabled="!rail" text="Inbox" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/inbox"
                prepend-icon="mdi-comment-text-multiple-outline"
                title="Inbox"
                rounded="lg"
                class="nav-item"
                color="primary"
                >
                <template v-slot:append v-if="!rail">
                    <v-chip size="x-small" color="error" class="font-weight-bold px-1" style="height: 14px; font-size: 8px">New</v-chip>
                </template>
                </v-list-item>
            </div>
          </template>
        </v-tooltip>

         <v-tooltip :disabled="!rail" text="Messages" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/messages"
                prepend-icon="mdi-message-text-outline"
                title="Messages"
                rounded="lg"
                class="nav-item"
                color="primary"
                ></v-list-item>
            </div>
          </template>
        </v-tooltip>

        <!-- Growth Section -->
        <v-list-subheader v-if="!rail" class="text-uppercase font-weight-black px-4 mt-3 mb-1 nav-subheader">Growth</v-list-subheader>
         <v-tooltip :disabled="!rail" text="AI Assistant" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/ai"
                prepend-icon="mdi-robot-outline"
                title="AI Assistant"
                rounded="lg"
                class="nav-item"
                color="primary"
                >
                <template v-slot:append v-if="!rail">
                    <v-icon size="14" color="amber" class="ml-1">mdi-star</v-icon>
                </template>
                </v-list-item>
            </div>
          </template>
        </v-tooltip>

         <v-tooltip :disabled="!rail" text="Analytics" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/analytics"
                prepend-icon="mdi-chart-bar"
                title="Analytics"
                rounded="lg"
                class="nav-item"
                color="primary"
                ></v-list-item>
            </div>
          </template>
        </v-tooltip>

        <!-- Account Section -->
         <v-tooltip :disabled="!rail" text="Account Hub" location="end" origin="start center">
          <template v-slot:activator="{ props }">
            <div v-bind="props" class="w-100">
                <v-list-item
                to="/account"
                prepend-icon="mdi-account-cog-outline"
                title="Account Hub"
                rounded="lg"
                class="nav-item mt-4 shadow-subtle"
                color="primary"
                >
                <template v-slot:append v-if="!rail">
                  <v-icon size="small" class="opacity-30">mdi-chevron-right</v-icon>
                </template>
                </v-list-item>
            </div>
          </template>
        </v-tooltip>

        <!-- System Section (Admin Only) -->
        <template v-if="authStore.isAdmin">
          <v-list-subheader v-if="!rail" class="text-uppercase font-weight-black px-4 mt-3 mb-1 nav-subheader">System</v-list-subheader>
           <v-tooltip :disabled="!rail" text="Admin Panel" location="end" origin="start center">
            <template v-slot:activator="{ props }">
              <div v-bind="props" class="w-100">
                  <v-list-item
                    to="/admin"
                    prepend-icon="mdi-shield-crown-outline"
                    title="Admin Panel"
                    rounded="lg"
                    class="nav-item"
                    color="primary"
                  ></v-list-item>
              </div>
            </template>
          </v-tooltip>
        </template>
      </v-list>

      <template v-slot:append>
        <div class="pa-4">
          <v-card border="white opacity-10" class="pa-3 bg-white-subtle rounded-lg" v-if="!rail">
            <div class="d-flex align-center">
              <v-avatar size="36" color="primary" class="mr-2">
                <span class="text-white font-weight-bold">{{ authStore.user?.name?.charAt(0) }}</span>
              </v-avatar>
              <div class="overflow-hidden">
                <div class="text-caption font-weight-bold text-white text-truncate">{{ authStore.user?.name }}</div>
                <div class="text-caption text-white opacity-50">{{ authStore.user?.role }}</div>
              </div>
            </div>
          </v-card>
          <div v-else class="d-flex justify-center">
               <v-avatar size="36" color="primary" class="cursor-pointer">
                <span class="text-white font-weight-bold">{{ authStore.user?.name?.charAt(0) }}</span>
              </v-avatar>
          </div>
        </div>
      </template>
    </v-navigation-drawer>

    <!-- Top App Bar -->
    <v-app-bar flat color="background" border="white opacity-10" height="70">
      <v-app-bar-nav-icon color="white" @click="mobile ? drawer = !drawer : rail = !rail"></v-app-bar-nav-icon>
      
      <v-app-bar-title class="text-h6 font-weight-bold text-white pl-2">
        {{ $route.meta.title || 'Dashboard' }}
      </v-app-bar-title>

      <v-spacer class="d-none d-md-flex"></v-spacer>

      <!-- Global Search -->
      <v-autocomplete
        v-model="searchModel"
        :items="searchResults"
        v-model:search="searchQuery"
        placeholder="Search posts, media, accounts..."
        prepend-inner-icon="mdi-magnify"
        variant="solo-filled"
        density="compact"
        hide-details
        rounded="lg"
        flat
        clearable
        class="mx-4 search-bar"
        :style="{ maxWidth: mobile ? '200px' : '400px' }"
        item-title="title"
        item-value="link"
        return-object
        @update:model-value="onSearchResultSelect"
        :loading="searching"
        no-filter
        bg-color="background"
        theme="dark"
      >
        <template v-slot:item="{ props, item }">
          <v-list-item v-bind="props" :title="item.raw.title" :subtitle="item.raw.subtitle">
             <template v-slot:prepend>
                <v-icon size="small" :color="getTypeColor(item.raw.type)" class="mr-2">{{ getTypeIcon(item.raw.type) }}</v-icon>
             </template>
          </v-list-item>
        </template>
      </v-autocomplete>

      <v-spacer></v-spacer>

      <v-btn icon class="mr-2">
        <v-icon color="white opacity-60">mdi-bell-outline</v-icon>
      </v-btn>

      <v-btn
        color="primary"
        variant="flat"
        rounded="pill"
        prepend-icon="mdi-plus"
        class="mr-4 px-6 font-weight-bold"
        to="/posts/create"
      >
        Create Post
      </v-btn>

      <v-menu offset-y>
        <template v-slot:activator="{ props }">
          <v-btn icon v-bind="props" class="mr-2">
            <v-avatar size="36" color="primary">
              <span class="text-white font-weight-bold">{{ authStore.user?.name?.charAt(0) }}</span>
            </v-avatar>
          </v-btn>
        </template>
        <v-list density="comfortable" width="220" class="rounded-lg mt-2">
          <v-list-item title="My Profile" subtitle="Account & ID" prepend-icon="mdi-account-circle-outline" to="/account?tab=profile"></v-list-item>
          <v-list-item title="Billing & Plans" subtitle="Invoices & Quota" prepend-icon="mdi-credit-card-outline" to="/account?tab=plans"></v-list-item>
          <v-list-item title="Account Settings" subtitle="Security & Privacy" prepend-icon="mdi-cog-outline" to="/account?tab=settings"></v-list-item>
          <v-list-item v-if="authStore.isAdmin" title="Admin Panel" prepend-icon="mdi-shield-crown-outline" to="/admin" color="primary"></v-list-item>
          <v-divider class="my-2"></v-divider>
          <v-list-item
            title="Sign Out"
            prepend-icon="mdi-logout"
            color="error"
            @click="handleLogout"
          ></v-list-item>
        </v-list>
      </v-menu>
    </v-app-bar>

    <!-- Main Content Area -->
    <v-main class="bg-background">
      <!-- Admin View Mode Alert -->
      <v-alert
        v-if="authStore.isAdmin && !isImpersonating"
        color="secondary"
        variant="tonal"
        density="compact"
        class="ma-4 mb-0 rounded-lg font-weight-bold border-thin"
        icon="mdi-shield-account"
        closable
      >
        <div class="d-flex align-center justify-space-between w-100">
            <span>You are viewing the User Dashboard with <strong>Admin Privileges</strong>.</span>
            <v-btn
                to="/admin"
                size="small"
                color="secondary"
                variant="flat"
                class="ml-4 font-weight-bold"
                prepend-icon="mdi-view-dashboard"
            >
                Admin Dashboard
            </v-btn>
        </div>
      </v-alert>

      <!-- Impersonation Alert -->
      <v-alert
        v-if="isImpersonating"
        type="warning"
        variant="elevated"
        density="compact"
        class="ma-4 mb-0 rounded-lg text-center font-weight-bold"
        style="z-index: 100;"
      >
        <div class="d-flex align-center justify-center">
            <v-icon icon="mdi-account-switch" class="mr-2"></v-icon>
            <span>You are currently viewing the dashboard for <strong>{{ authStore.user?.name }}</strong></span>
            <v-btn
                size="small"
                color="black"
                variant="flat"
                class="ml-4 font-weight-bold"
                prepend-icon="mdi-arrow-left"
                @click="stopImpersonating"
            >
                Return to Admin
            </v-btn>
        </div>
      </v-alert>
      <v-container fluid class="pa-6">
        <router-view></router-view>
      </v-container>
    </v-main>
  </v-app>
</template>

<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { useDisplay } from 'vuetify'
import apiClient from '@/api'

const { mobile } = useDisplay()
const router = useRouter()
const authStore = useAuthStore()
const drawer = ref(!mobile.value)
const rail = ref(false) // State for minified sidebar
const isImpersonating = ref(false)

// Global Search Logic
const searchModel = ref(null)
const searchQuery = ref('')
const searchResults = ref([])
const searching = ref(false)

const getTypeColor = (type) => {
    switch(type) {
        case 'Post': return 'primary'
        case 'Media': return 'info'
        case 'Account': return 'success'
        default: return 'grey'
    }
}

const getTypeIcon = (type) => {
    switch(type) {
        case 'Post': return 'mdi-post'
        case 'Media': return 'mdi-image'
        case 'Account': return 'mdi-share-variant'
        default: return 'mdi-magnify'
    }
}

const onSearchResultSelect = (item) => {
    if (item && item.link) {
        router.push(item.link)
        searchQuery.value = ''
        searchResults.value = []
    }
}

let searchTimeout = null
watch(searchQuery, (val) => {
    if (!val || val.length < 2) {
        searchResults.value = []
        return
    }
    
    if (searchTimeout) clearTimeout(searchTimeout)
    searchTimeout = setTimeout(async () => {
        searching.value = true
        try {
            const res = await apiClient.get('/search', { params: { q: val } })
            searchResults.value = res.data.results
        } catch (e) {
            console.error('Search failed', e)
        } finally {
            searching.value = false
        }
    }, 300)
})

// Close drawer on navigation on mobile
watch(() => router.currentRoute.value.fullPath, () => {
  if (mobile.value) {
    drawer.value = false
  }
})

const handleLogout = async () => {
  await authStore.logout()
  router.push('/login')
}

const stopImpersonating = () => {
    const adminToken = localStorage.getItem('original_admin_token');
    const adminUser = localStorage.getItem('original_admin_user');

    if (adminToken && adminUser) {
        localStorage.setItem('token', adminToken);
        localStorage.setItem('user', adminUser);
        
        localStorage.removeItem('original_admin_token');
        localStorage.removeItem('original_admin_user');

        window.location.href = '/admin/users';
    } else {
        // Fallback if state is lost
        handleLogout();
    }
}

onMounted(() => {
    if (localStorage.getItem('original_admin_token')) {
        isImpersonating.value = true;
    }
})
</script>

<style scoped>
.sidebar-list :deep(.v-list-item) {
  min-height: 38px !important;
  margin-bottom: 2px !important;
}

/* Custom Scrollbar for Sidebar */
:deep(.v-navigation-drawer__content::-webkit-scrollbar) {
  width: 4px;
}
:deep(.v-navigation-drawer__content::-webkit-scrollbar-track) {
  background: transparent;
}
:deep(.v-navigation-drawer__content::-webkit-scrollbar-thumb) {
  background: rgba(255, 255, 255, 0.2);
  border-radius: 2px;
}
:deep(.v-navigation-drawer__content) {
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.2) transparent;
}

.search-bar :deep(.v-field) {
  background: rgba(var(--v-theme-background-darken-1), 0.5) !important;
  border: 1px solid rgba(255, 255, 255, 0.1) !important;
}

.search-bar :deep(.v-field__input) {
    font-size: 14px !important;
}

.sidebar-list :deep(.v-list-item-title) {
  font-size: 0.85rem !important;
  font-weight: 500;
}

.sidebar-list :deep(.v-list-item__prepend > .v-icon) {
  font-size: 1.1rem !important;
  margin-inline-end: 16px !important;
}

.nav-subheader {
  font-size: 0.65rem !important;
  letter-spacing: 1.5px !important;
  color: rgba(255, 255, 255, 0.4) !important;
  min-height: auto !important;
  padding-top: 4px !important;
}

.nav-item :deep(.v-list-item__overlay) {
  opacity: 0;
}
.nav-item:hover :deep(.v-list-item__overlay) {
  opacity: 0.1;
}
.bg-white-subtle {
  background: rgba(255, 255, 255, 0.03) !important;
}
</style>
