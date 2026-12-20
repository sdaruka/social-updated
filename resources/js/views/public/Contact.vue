<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">Get in <span class="text-primary">Touch</span></h1>
          <p class="text-h5 text-grey-lighten-1 mb-10">
            Have questions? Our team is here to help you scale your social presence.
          </p>
          
          <v-row>
            <v-col cols="12" md="7">
              <v-card class="pa-8 glass-card">
                <v-form @submit.prevent="submitContact">
                  <v-text-field label="Full Name" variant="outlined" class="mb-4" color="primary"></v-text-field>
                  <v-text-field label="Email Address" variant="outlined" class="mb-4" color="primary"></v-text-field>
                  <v-select label="Topic" :items="['Sales', 'Support', 'Press', 'Other']" variant="outlined" class="mb-4" color="primary"></v-select>
                  <v-textarea label="Message" variant="outlined" class="mb-6" rows="5" color="primary"></v-textarea>
                  <v-btn color="primary" block size="x-large" rounded="pill" class="font-weight-black">
                    Send Message
                  </v-btn>
                </v-form>
              </v-card>
            </v-col>
            
            <v-col cols="12" md="5" class="pl-md-10 mt-8 mt-md-0">
               <div class="mb-10">
                 <h3 class="text-h5 font-weight-bold mb-4">Direct Communication</h3>
                 <div class="d-flex align-center mb-4">
                   <v-avatar color="primary-lighten-1" size="48" class="mr-4">
                     <v-icon icon="mdi-email" color="primary"></v-icon>
                   </v-avatar>
                   <div>
                     <div class="text-caption text-grey">Support Email</div>
                     <div class="text-body-1 font-weight-bold">hello@socialbhumis.com</div>
                   </div>
                 </div>
                 <div class="d-flex align-center">
                   <v-avatar color="secondary-lighten-1" size="48" class="mr-4">
                     <v-icon icon="mdi-message-text" color="secondary"></v-icon>
                   </v-avatar>
                   <div>
                     <div class="text-caption text-grey">Live Chat</div>
                     <div class="text-body-1 font-weight-bold">Mon - Fri, 9am - 6pm</div>
                   </div>
                 </div>
               </div>
               
               <v-card class="pa-6 glass-card border-dashed">
                 <h4 class="text-subtitle-1 font-weight-bold mb-2 text-white">Office Location</h4>
                 <p class="text-body-2 text-grey">Digital Nomad Hub,<br>Bangalore, KA 560001</p>
               </v-card>
            </v-col>
          </v-row>
        </v-col>
      </v-row>
    </v-container>
  </div>
</template>

<script setup>
const submitContact = () => {
  // Logic to send contact form
  alert('Thank you! We will get back to you soon.');
};
</script>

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

.border-dashed {
  border: 1px dashed rgba(255, 255, 255, 0.2);
}
</style>
