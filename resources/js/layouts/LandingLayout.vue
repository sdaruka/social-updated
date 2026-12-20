<template>
  <v-app class="public-layout">
    <!-- Navigation -->
    <v-app-bar flat class="glass-nav px-md-12" height="80">
      <div class="font-weight-black text-h5 d-flex align-center cursor-pointer ml-4" @click="$router.push('/landing')">
        <v-img src="/images/logo.png" width="40" height="40" contain class="mr-2"></v-img>
        <div class="d-flex align-center">
          <span class="text-white">Social</span><span style="color: #e0006c">Bhumis</span>
        </div>
      </div>
      
      <v-spacer></v-spacer>
      
      <div class="hidden-sm-and-down mr-6">
        <v-btn variant="text" class="text-white hover-glow" to="/landing#features">Features</v-btn>
        <v-btn variant="text" class="text-white hover-glow" to="/landing#pricing">Pricing</v-btn>
        <v-btn variant="text" class="text-white hover-glow" to="/landing#about">About</v-btn>
      </div>

      <template v-if="authStore.isAuthenticated">
        <v-btn v-if="authStore.isAdmin" variant="flat" color="primary" class="rounded-pill mr-4 px-6 font-weight-bold elevation-10" to="/admin">Admin Panel</v-btn>
        <v-btn v-else variant="flat" color="primary" class="rounded-pill px-6 font-weight-bold elevation-10" to="/dashboard">Go to Dashboard</v-btn>
      </template>
      <template v-else>
        <v-btn variant="outlined" color="primary" class="rounded-pill mr-4 px-6 font-weight-bold" to="/login">Login</v-btn>
        <v-btn variant="flat" color="primary" class="rounded-pill px-6 font-weight-bold elevation-10" to="/register">Get Started</v-btn>
      </template>
    </v-app-bar>

    <v-main>
      <router-view></router-view>
    </v-main>

    <!-- Global Footer -->
    <footer class="footer py-16 border-t border-white border-opacity-10">
      <v-container>
        <v-row>
          <v-col cols="12" md="4" class="mb-8 mb-md-0">
             <div class="d-flex align-center mb-6">
               <v-img src="/images/logo.png" width="32" height="32" contain class="mr-2" style="max-width: 32px"></v-img>
               <span class="text-h5 font-weight-black text-white">Social<span style="color: #e0006c">Bhumis</span></span>
             </div>
             <p class="text-grey mb-6 pr-md-10">Management, Simplified. Growth, Automated. The complete suite for social media professionals.</p>
             <div class="d-flex">
               <v-btn v-for="s in ['facebook', 'twitter', 'instagram', 'linkedin', 'pinterest']" :key="s"
                      :icon="`mdi-${s}`" variant="text" color="grey" class="mr-2"></v-btn>
             </div>
          </v-col>
          
          <v-col cols="6" md="2">
            <h4 class="text-subtitle-1 font-weight-bold text-white mb-6">Product</h4>
            <div class="footer-links">
              <router-link v-for="l in ['Features', 'Pricing', 'Integrations', 'Changelog', 'API']" :key="l" 
                           :to="'/landing#'+l.toLowerCase()" 
                           class="footer-link d-block mb-3 text-grey text-body-2 hover-white text-decoration-none">
                {{ l }}
              </router-link>
            </div>
          </v-col>  

          <v-col cols="6" md="2">
            <h4 class="text-subtitle-1 font-weight-bold text-white mb-6">Company</h4>
            <div class="footer-links">
              <router-link v-for="l in ['About', 'Contact']" :key="l" 
                           :to="'/landing#'+l.toLowerCase()" 
                           class="footer-link d-block mb-3 text-grey text-body-2 hover-white text-decoration-none">
                {{ l }}
              </router-link>
            </div>
          </v-col>

          <v-col cols="12" md="3">
            <h4 class="text-subtitle-1 font-weight-bold text-white mb-6">Legal</h4>
            <v-row dense>
              <v-col cols="6">
                <router-link v-for="l in [['Privacy-Policy', 'privacy-policy'], ['Terms', 'terms'], ['Refund', 'refund'], ['Cookie', 'cookie']]" :key="l[1]" 
                             :to="'/legal/'+l[1]" 
                             class="footer-link d-block mb-3 text-grey text-body-2 hover-white text-decoration-none">
                  {{ l[0] }}
                </router-link>
              </v-col>
              <v-col cols="6">
                <router-link v-for="l in [['AUP', 'aup'], ['DPA', 'dpa'], ['Disclaimer', 'disclaimer'], ['Shipping', 'shipping']]" :key="l[1]" 
                             :to="'/legal/'+l[1]" 
                             class="footer-link d-block mb-3 text-grey text-body-2 hover-white text-decoration-none">
                  {{ l[0] }}
                </router-link>
              </v-col>
            </v-row>
          </v-col>
        </v-row>
        
        <v-divider class="my-8 border-white opacity-10"></v-divider>
        
        <div class="d-flex flex-wrap justify-space-between align-center text-caption text-grey">
          <span>&copy; 2026 SocialBhumis. All rights reserved.</span>
          <div class="d-flex gap-4">
             <span class="hover-white cursor-pointer mr-4">System Status</span>
             <span class="hover-white cursor-pointer">English (US)</span>
          </div>
        </div>
      </v-container>
    </footer>
  </v-app>
</template>

<script setup>
import { useAuthStore } from '@/store/auth';
const authStore = useAuthStore();
</script>

<style scoped>
.public-layout {
  background-color: #0d0012 !important;
  color: white !important;
}

.glass-nav {
  background: rgba(13, 0, 18, 0.7) !important;
  backdrop-filter: blur(10px);
  border-bottom: 1px solid rgba(255, 255, 255, 0.05) !important;
}

.footer {
  background-color: #0d0012;
}

.hover-glow:hover {
  text-shadow: 0 0 10px rgba(255,255,255,0.5);
}

.hover-white:hover {
  color: white !important;
  transition: color 0.3s;
}

.footer-link {
  transition: all 0.3s ease;
}

.footer-link:hover {
  transform: translateX(5px);
}

</style>
