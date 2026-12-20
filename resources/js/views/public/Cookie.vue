<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">Cookie <span class="text-primary">Policy</span></h1>
          <p class="text-subtitle-1 text-grey mb-10">Last updated: February 01, 2026</p>
          
          <div class="legal-content text-body-1 text-grey-lighten-1">
            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">1. What Are Cookies?</h2>
              <p>Cookies are small text files stored on your device when you visit a website. They help enhance your experience by remembering preferences, login sessions, and improving site performance.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">2. How We Use Cookies</h2>
              <p>Social Bhumis uses cookies for the following purposes:</p>
              <ul class="pl-6 mb-4">
                <li><strong>Essential Cookies:</strong> Required for core site functionality, such as login and account authentication.</li>
                <li><strong>Analytics Cookies:</strong> Used to track usage and improve overall performance.</li>
                <li><strong>Preference Cookies:</strong> Store interface and language preferences.</li>
                <li><strong>Third-Party Cookies:</strong> Used by integrated platforms such as Google, Meta, TikTok, or other social networks for authentication or analytics.</li>
              </ul>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">3. Managing Cookies</h2>
              <p>You may disable cookies in your browser settings; however, doing so may impact your ability to use certain features of the platform, including login, scheduling, and analytics access.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">4. Third-Party Cookies</h2>
              <p>Some cookies are placed by third parties when you log in using platforms such as Google, Facebook, Instagram, TikTok, or YouTube. These providers have their own cookie and privacy policies.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">5. Contact Us</h2>
              <p>If you have questions about our cookie practices, contact us at: <a href="mailto:support@social.bhumis.in" class="text-primary text-decoration-none">support@social.bhumis.in</a></p>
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
