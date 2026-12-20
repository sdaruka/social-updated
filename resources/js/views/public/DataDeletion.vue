<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">Data Deletion <span class="text-primary">Policy</span></h1>
          <p class="text-subtitle-1 text-grey mb-10">Last updated: February 01, 2026</p>
          
          <div class="legal-content text-body-1 text-grey-lighten-1">
            <section class="mb-10">
              <p>At Bhumis Social, we take your privacy seriously. If you wish to delete your data from our platform, you can do so by following the instructions below.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">Option 1: Delete via Account Settings</h2>
              <ol class="pl-6 mb-4">
                <li>Log in to your account.</li>
                <li>Go to <strong>Settings > Profile</strong>.</li>
                <li>Scroll to the bottom and click on <strong>Delete Account</strong>.</li>
                <li>Confirm your choice. This will permanently remove your account and all associated data.</li>
              </ol>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">Option 2: Request Data Deletion</h2>
              <p>If you are unable to access your account, you can request data deletion by contacting our support team:</p>
              <ul class="pl-6 mb-4">
                <li><strong>Email:</strong> <a href="mailto:support@bhumis.in" class="text-primary text-decoration-none">support@bhumis.in</a></li>
                <li><strong>Subject:</strong> Data Deletion Request</li>
              </ul>
              <p>Please include your registered email address in the request. We will process your request within 30 days.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">Facebook Data Deletion</h2>
              <p>If you logged in via Facebook, you can remove our app and delete your data via Facebook settings:</p>
              <ol class="pl-6 mb-4">
                <li>Go to your Facebook Account's <strong>Settings & Privacy > Settings</strong>.</li>
                <li>Look for <strong>Apps and Websites</strong>.</li>
                <li>Find <strong>Bhumis Social</strong> in the list.</li>
                <li>Click <strong>Remove</strong>.</li>
                <li>Select the option to delete all posts, photos, and videos posted by the app.</li>
                <li>Click <strong>Remove</strong> again to confirm.</li>
              </ol>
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
