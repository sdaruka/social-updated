<template>
  <v-app>
    <!-- Navigation Drawer (Sidebar) -->
    <v-navigation-drawer
      v-model="drawer"
      app
      color="grey-darken-4"
      theme="dark"
      width="260"
    >
      <!-- Brand -->
      <div class="d-flex align-center pa-4 mb-2">
        <v-img src="/images/logo.png" width="32" height="32" contain class="mr-2" style="max-width: 32px"></v-img>
        <span class="text-h6 font-weight-bold mr-2 text-white">Social<span style="color: #e0006c">Bhumis</span></span>
        <v-chip color="error" size="x-small" label>ADMIN</v-chip>
      </div>

      <v-list nav density="compact">
        <v-list-subheader class="text-uppercase text-caption font-weight-bold text-grey">System</v-list-subheader>
        
        <v-list-item to="/admin/dashboard" prepend-icon="mdi-view-dashboard" title="Dashboard" color="primary"></v-list-item>
        <v-list-item to="/admin/users" prepend-icon="mdi-account-group" title="Users" color="primary"></v-list-item>
        <v-list-item to="/admin/orders" prepend-icon="mdi-currency-usd" title="Orders" color="primary"></v-list-item>
        <v-list-item to="/admin/posts" prepend-icon="mdi-post" title="Posts" color="primary"></v-list-item>
        <v-list-item to="/admin/plans" prepend-icon="mdi-badge-account-horizontal" title="Plans" color="primary"></v-list-item>
        <v-list-item to="/admin/roles" prepend-icon="mdi-shield-lock" title="Roles" color="primary"></v-list-item>

        <v-list-subheader class="text-uppercase text-caption font-weight-bold text-grey mt-4">Maintenance</v-list-subheader>
        
        <v-list-item to="/admin/social-apps" prepend-icon="mdi-cog" title="Social Apps" color="primary"></v-list-item>
        <v-list-item to="/admin/ai" prepend-icon="mdi-robot" title="AI Settings" color="primary"></v-list-item>
        <v-list-item to="/admin/logs" prepend-icon="mdi-pulse" title="Logs" color="primary"></v-list-item>
        <v-list-item to="/admin/payment-settings" prepend-icon="mdi-credit-card-settings" title="Payments" color="primary"></v-list-item>

        <v-divider class="my-4"></v-divider>
        
        <v-list-item to="/dashboard" prepend-icon="mdi-arrow-left-circle" title="User Dashboard"></v-list-item>
      </v-list>
    </v-navigation-drawer>

    <!-- App Bar (Header) -->
    <v-app-bar app elevation="0" border="bottom" color="surface">
      <v-app-bar-nav-icon @click="drawer = !drawer" class="d-md-none"></v-app-bar-nav-icon>
      
      <v-toolbar-title class="text-subtitle-1 font-weight-bold d-none d-sm-flex">
        {{ pageTitle }}
      </v-toolbar-title>

      <v-spacer></v-spacer>

      <!-- Global Search -->
      <v-autocomplete
        v-model="searchModel"
        :items="searchResults"
        v-model:search="searchQuery"
        placeholder="Search Users, Orders, Posts..."
        prepend-inner-icon="mdi-magnify"
        variant="solo-filled"
        density="compact"
        hide-details
        rounded="lg"
        flat
        clearable
        class="mx-4"
        style="max-width: 400px;"
        item-title="title"
        item-value="link"
        return-object
        @update:model-value="onSearchResultSelect"
        :loading="searching"
        no-filter
      >
        <template v-slot:item="{ props, item }">
          <v-list-item v-bind="props" :title="item.raw.title" :subtitle="item.raw.subtitle">
             <template v-slot:prepend>
                <v-chip size="x-small" :color="getTypeColor(item.raw.type)" class="mr-2">{{ item.raw.type }}</v-chip>
             </template>
          </v-list-item>
        </template>
      </v-autocomplete>

      <v-spacer class="d-none d-sm-flex"></v-spacer>

      <!-- User Menu -->
      <v-menu offset-y>
        <template v-slot:activator="{ props }">
          <v-btn icon v-bind="props">
            <v-avatar color="primary" size="32">
              <span class="text-white font-weight-bold text-caption">A</span>
            </v-avatar>
          </v-btn>
        </template>
        <v-list min-width="200" elevation="2">
          <v-list-item title="Admin Profile" subtitle="Manage your account" to="/profile" prepend-icon="mdi-account">
          </v-list-item>
          <v-divider></v-divider>
          <v-list-item title="Logout" prepend-icon="mdi-logout" color="error" @click="logout"></v-list-item>
        </v-list>
      </v-menu>
    </v-app-bar>

    <!-- Main Content -->
    <v-main class="bg-grey-lighten-4">
      <v-container fluid class="pa-6 fill-height align-start">
        <router-view v-slot="{ Component }">
          <v-fade-transition mode="out-in">
            <component :is="Component" />
          </v-fade-transition>
        </router-view>
      </v-container>
    </v-main>
  </v-app>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useDisplay } from 'vuetify';
import apiClient from '@/api';

const drawer = ref(true);
const route = useRoute();
const { mobile } = useDisplay();

// Auto-collapse on mobile
if (mobile.value) {
  drawer.value = false;
}

const pageTitle = computed(() => route.meta.title || 'Admin Panel');
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

// Global Search Logic
const searchModel = ref(null);
const searchQuery = ref('');
const searchResults = ref([]);
const searching = ref(false);
const router = useRouter(); // Import useRouter

const getTypeColor = (type) => {
    switch(type) {
        case 'User': return 'primary';
        case 'Order': return 'success';
        case 'Post': return 'info';
        default: return 'grey';
    }
};

const onSearchResultSelect = (item) => {
    if (item && item.link) {
        router.push(item.link);
        searchQuery.value = '';
        searchResults.value = [];
    }
};

let searchTimeout = null;
watch(searchQuery, (val) => {
    if (!val || val.length < 2) {
        searchResults.value = [];
        return;
    }
    
    if (searchTimeout) clearTimeout(searchTimeout);
    searchTimeout = setTimeout(async () => {
        searching.value = true;
        try {
            const res = await apiClient.get('/admin/search', { params: { q: val } });
            searchResults.value = res.data.results;
        } catch (e) {
            console.error('Search failed', e);
        } finally {
            searching.value = false;
        }
    }, 300);
});

const logout = () => {
    // Standard Laravel Logout with CSRF
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '/logout';
    
    const token = document.createElement('input');
    token.type = 'hidden';
    token.name = '_token';
    token.value = csrfToken;
    
    form.appendChild(token);
    document.body.appendChild(form);
    form.submit();
};
</script>

<style scoped>
.v-list-item--active {
  background-color: rgba(var(--v-theme-primary), 0.1);
}
</style>
