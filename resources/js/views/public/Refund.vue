<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">Refund <span class="text-primary">Policy</span></h1>
          <p class="text-subtitle-1 text-grey mb-10">Last updated: February 01, 2026</p>
          
          <div class="legal-content text-body-1 text-grey-lighten-1">
            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">1. General Policy</h2>
              <p>Digital services and subscriptions purchased on Social Bhumis are generally non-refundable. However, refunds may be granted under specific conditions outlined below.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">2. Eligible Refunds</h2>
              <ul class="pl-6 mb-4">
                <li>If you were charged incorrectly due to a system error.</li>
                <li>If you purchased a subscription but could not access the service due to verified technical issues caused by us.</li>
                <li>If your transaction was duplicated, resulting in multiple payments.</li>
              </ul>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">3. Non-Refundable Cases</h2>
              <ul class="pl-6 mb-4">
                <li>Change of mind after purchase.</li>
                <li>Failure to use or access the service for reasons not related to platform error.</li>
                <li>Subscriptions that have been used significantly (posting, scheduling, analytics usage, etc.).</li>
              </ul>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">4. Dispute Window</h2>
              <p>Refund requests must be submitted within 7 days of the original payment date. Requests after this period may not be accepted.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">5. How to Request a Refund</h2>
              <p>To request a refund, contact our support team with your payment details, invoice number, and reason for refund: <a href="mailto:support@social.bhumis.in" class="text-primary text-decoration-none">support@social.bhumis.in</a></p>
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
