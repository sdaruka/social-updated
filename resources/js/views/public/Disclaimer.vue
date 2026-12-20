<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">Legal <span class="text-primary">Disclaimer</span></h1>
          <p class="text-subtitle-1 text-grey mb-10">Last updated: February 01, 2026</p>
          
          <div class="legal-content text-body-1 text-grey-lighten-1">
            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">1. General Disclaimer</h2>
              <p>The information provided by Social Bhumis ("we," "us," or "our") on social.bhumis.in (the "Site") is for general informational purposes only. All information on the Site is provided in good faith, however we make no representation or warranty of any kind, express or implied, regarding the accuracy, adequacy, validity, reliability, availability, or completeness of any information on the Site.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">2. Earnings Disclaimer</h2>
              <p>Any earnings or income statements or examples shown through our service are only estimates of what might be possible now or in the future. There can be no assurance as to any particular financial outcome based on the use of our website. You agree that we are not responsible for your earnings, the success or failure of your personal or business decisions, the increase or decrease of your finances or income level, or any other result of any kind that you may have as a result of information presented to you through our website.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">3. External Links Disclaimer</h2>
              <p>The Site may contain (or you may be sent through the Site) links to other websites or content belonging to or originating from third parties or links to websites and features in banners or other advertising. Such external links are not investigated, monitored, or checked for accuracy, adequacy, validity, reliability, availability, or completeness by us.</p>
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
