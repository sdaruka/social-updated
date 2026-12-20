<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">About <span class="text-primary">SocialBhumis</span></h1>
          <p class="text-h5 text-grey-lighten-1 mb-10">
            Founded in 2026, SocialBhumis was born with a single mission: to provide creators and businesses with professional-grade social media tools that are 100% compliant and secure.
          </p>
          
          <v-divider class="mb-10 opacity-10"></v-divider>
          
          <div class="section mb-12">
            <h2 class="text-h4 font-weight-bold mb-4">Our Vision</h2>
            <p class="text-body-1 text-grey mb-6">
              In an era of rapid social algorithm changes and platform restrictions, we believe accessibility shouldn't come at the cost of security. We provide the "Official Advantage"—using only verified SDKs and APIs to ensure your growth is sustainable and safe.
            </p>
          </div>

          <v-row class="mb-12">
            <v-col cols="12" md="4">
               <v-card class="pa-6 h-100 glass-card" border="primary opacity-20">
                 <v-icon icon="mdi-shield-crown" color="primary" size="40" class="mb-4"></v-icon>
                 <h3 class="text-h6 font-weight-bold mb-2">Secure by Design</h3>
                 <p class="text-body-2 text-grey">We never store passwords. OAuth tokens only.</p>
               </v-card>
            </v-col>
            <v-col cols="12" md="4">
               <v-card class="pa-6 h-100 glass-card" border="secondary opacity-20">
                 <v-icon icon="mdi-lightning-bolt" color="secondary" size="40" class="mb-4"></v-icon>
                 <h3 class="text-h6 font-weight-bold mb-2">n8n Powered</h3>
                 <p class="text-body-2 text-grey">Scalable automation for complex workflows.</p>
               </v-card>
            </v-col>
            <v-col cols="12" md="4">
               <v-card class="pa-6 h-100 glass-card" border="info opacity-20">
                 <v-icon icon="mdi-heart-pulse" color="info" size="40" class="mb-4"></v-icon>
                 <h3 class="text-h6 font-weight-bold mb-2">Creator First</h3>
                 <p class="text-body-2 text-grey">Built for those who live and breathe social.</p>
               </v-card>
            </v-col>
          </v-row>
        </v-col>
      </v-row>
    </v-container>
  </div>
</template>

<style scoped>
.public-page {
  animation: fadeIn 0.8s ease-out;
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

.glass-card {
  background: rgba(255, 255, 255, 0.03);
  backdrop-filter: blur(12px);
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 16px;
}
</style>
