<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">Acceptable Use <span class="text-primary">Policy</span></h1>
          <p class="text-subtitle-1 text-grey mb-10">Last updated: February 01, 2026</p>
          
          <div class="legal-content text-body-1 text-grey-lighten-1">
            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">1. Prohibited Content</h2>
              <p>You agree not to use Social Bhumis to post, upload, or share content that:</p>
              <ul class="pl-6 mb-4">
                <li>Is unlawful, harmful, threatening, abusive, harassing, tortious, defamatory, vulgar, obscene, libelous, invasive of another's privacy, hateful, or racially, ethnically, or otherwise objectionable.</li>
                <li>Infringes any patent, trademark, trade secret, copyright, or other proprietary rights of any party.</li>
                <li>Contains software viruses or any other computer code, files, or programs designed to interrupt, destroy, or limit the functionality of any computer software or hardware.</li>
              </ul>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">2. System Abuse</h2>
              <p>You may not:</p>
              <ul class="pl-6 mb-4">
                <li>Interfere with or disrupt the Service or servers or networks connected to the Service.</li>
                <li>Attempt to gain unauthorized access to the Service, other accounts, computer systems, or networks connected to the Service.</li>
                <li>Use the Service for any illegal or unauthorized purpose.</li>
              </ul>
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
