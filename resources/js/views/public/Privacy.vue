<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">Privacy <span class="text-primary">Policy</span></h1>
          <p class="text-subtitle-1 text-grey mb-10">Last updated: February 01, 2026</p>
          
          <div class="legal-content text-body-1 text-grey-lighten-1">
            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">1. Introduction</h2>
              <p>Welcome to Social Bhumis (“we”, “us”, “our”). We respect your privacy and are committed to protecting your personal data. This Privacy Policy outlines how we collect, use, and safeguard your information when you access our website, mobile applications, or connect third-party social media accounts, including TikTok, YouTube, Facebook, Instagram, X (Twitter), and LinkedIn.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">2. Data We Collect</h2>
              <p>We may collect, use, store, and process the following categories of personal data:</p>
              <ul class="pl-6 mb-4">
                <li><strong>Identity Data:</strong> first name, last name, display name, username, or similar identifiers.</li>
                <li><strong>Contact Data:</strong> email address, phone number, billing address, business details.</li>
                <li><strong>Authentication & Account Data:</strong> OAuth tokens, platform user IDs, page/channel IDs, permissions granted during authentication.</li>
                <li><strong>Social Platform Data:</strong> analytics, media metadata, insights, scheduled content details, and other information required for publishing and analytics.</li>
                <li><strong>Technical Data:</strong> IP address, browser type, device information, time zone, operating system, and cookies.</li>
                <li><strong>Usage Data:</strong> interaction logs, activity metrics, and behavior patterns.</li>
              </ul>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">3. How We Use Your Data</h2>
              <p>We use your data solely for lawful purposes, including:</p>
              <ul class="pl-6 mb-4">
                <li>To authenticate your account and enable secure login.</li>
                <li>To connect and manage your third-party social media accounts.</li>
                <li>To provide features such as post scheduling, analytics, publishing, and account management.</li>
                <li>To perform our contract with you, including subscription processing.</li>
                <li>To improve platform functionality, security, and performance.</li>
              </ul>
              <p>We do not sell your personal data to third parties.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">4. Data Security</h2>
              <p>We implement strong security measures to protect your personal data, including encrypted token storage, secure communication protocols (HTTPS/TLS), restricted access controls, and regular audits.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">5. Google User Data & YouTube API Services</h2>
              <p>Our application uses YouTube API Services to provide media management, video scheduling, and analytics features. By connecting your Google or YouTube account, you agree to the Google Privacy Policy and YouTube Terms of Service.</p>
              <p><strong>Data We Access:</strong></p>
              <ul class="pl-6 mb-4">
                <li>Channel analytics such as subscriber count, view count, and video statistics.</li>
                <li>Video files uploaded by you for scheduling and publishing.</li>
                <li>Authentication tokens required to maintain the connection.</li>
              </ul>
              <p>We do not share, sell, or transfer your Google user data to third parties for advertising or any purpose unrelated to the core functions of our platform.</p>
              <p><strong>Revoking Access:</strong> You may revoke our access at any time via your Google Security Settings page. Once revoked, all stored tokens are permanently deleted.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">6. TikTok API Data</h2>
              <p>If you connect your TikTok account, we may access permitted data including profile information, analytics insights, content metadata, and data required for scheduling or publishing content.</p>
              <p>We strictly comply with TikTok Developer Terms. We do not use TikTok data for advertising, resale, machine learning training, or any unrelated purposes. You may revoke access anytime through your TikTok account settings.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">7. Facebook & Instagram API Data</h2>
              <p>For Facebook and Instagram integrations, we access only the permissions you explicitly grant, such as page insights, publishing permissions, media libraries, and basic profile details.</p>
              <p>We follow Meta Platform Terms strictly and do not share data with third parties except as needed to operate core features of Social Bhumis. You can revoke access via your Meta Business Integrations dashboard.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">8. Other Platforms</h2>
              <p>For additional platforms (LinkedIn, X/Twitter), we may access analytics, profile information, publishing permissions, and media data required for scheduling or account management. Tokens and permissions are deleted immediately if you disconnect your accounts.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">9. Cookies & Retention</h2>
              <p>We use cookies to maintain sessions and analyze performance. We retain your information only for as long as necessary to provide our services. If you disconnect a platform, we immediately delete all associated tokens.</p>
            </section>

            <section class="mb-10" id="contact-legal">
              <h2 class="text-h4 font-weight-bold text-white mb-4">10. Contact Us</h2>
              <p>If you have questions about this Privacy Policy or how we handle your data, please contact us at: <a href="mailto:support@social.bhumis.in" class="text-primary text-decoration-none">support@social.bhumis.in</a></p>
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

.legal-content ul li {
  margin-bottom: 0.8rem;
}
</style>
