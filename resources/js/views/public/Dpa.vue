<template>
  <div class="public-page mt-16 pb-16">
    <v-container>
      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <h1 class="text-h2 font-weight-black mb-6">Data Processing <span class="text-primary">Agreement</span></h1>
          <p class="text-subtitle-1 text-grey mb-10">Last updated: February 01, 2026</p>
          
          <div class="legal-content text-body-1 text-grey-lighten-1">
            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">1. Scope and Applicability</h2>
              <p>This Data Processing Addendum ("DPA") applies to the processing of Personal Data by Social Bhumis on behalf of the Customer in the course of providing the Services.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">2. Roles of the Parties</h2>
              <p>The parties acknowledge and agree that with regard to the Processing of Personal Data, Customer is the Controller and Social Bhumis is the Processor.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">3. Data Processing</h2>
              <p>Social Bhumis shall process Personal Data only for the purposes of providing the Services and in accordance with Customer's documented instructions.</p>
            </section>

            <section class="mb-10">
              <h2 class="text-h4 font-weight-bold text-white mb-4">4. Security Measures</h2>
              <p>Social Bhumis shall implement appropriate technical and organizational measures to protect the Personal Data against unauthorized or unlawful processing and against accidental loss, destruction, damage, alteration, or disclosure.</p>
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
