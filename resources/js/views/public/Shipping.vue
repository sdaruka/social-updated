<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">Shipping <span class="text-primary">Policy</span></h1>
          <p class="text-subtitle-1 text-grey mb-10">Last updated: February 01, 2026</p>
          
          <div class="legal-content text-body-1 text-grey-lighten-1">
            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">1. Digital Delivery</h2>
              <p>Social Bhumis is a Software-as-a-Service (SaaS) platform. We do not sell physical products, and therefore, no physical shipping is involved.</p>
              <p><strong>Immediate Access:</strong> Upon successful payment, your subscription plan is activated immediately. You will receive a confirmation email with your invoice and order details at the email address provided during registration.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">2. Delivery Timelines</h2>
              <p>Services are delivered instantly. In rare cases of technical delays, plan upgrades may take up to 15 minutes to reflect in your dashboard. If you do not see your plan updated within an hour, please contact our support team.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">3. Contact Us</h2>
              <p>If you face any issues with accessing your purchased plan, please email us at <a href="mailto:support@social.bhumis.in" class="text-primary text-decoration-none">support@social.bhumis.in</a>.</p>
            </section>
          </div>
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

.legal-content p {
  line-height: 1.8;
  margin-bottom: 1.5rem;
}
</style>
