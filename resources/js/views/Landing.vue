<template>
  <div class="landing-content">
    <!-- Hero Section -->
    <section class="hero-wrapper d-flex align-center">
      <div class="bg-glow"></div>
      <v-container>
        <v-row align="center">
          <v-col cols="12" lg="7" class="text-left py-12">
            <v-chip color="primary" variant="tonal" class="mb-4 font-weight-bold px-4" size="large">
              <v-icon start icon="mdi-shield-check" size="18"></v-icon>
              100% Official API Compliance
            </v-chip>
            <h1 class="text-h1 font-weight-black text-white lh-tight mb-6 mt-2">
              Dominate Your <br>
              <span class="text-gradient">Social Growth</span>
            </h1>
            <p class="text-h5 text-grey-lighten-1 mb-10 max-width-600 font-weight-medium">
              The ultimate platform for professional creators. Pure automation, deep analytics, and AI-powered insights—all via official platform channels.
            </p>
            <div class="d-flex flex-wrap gap-6 align-center">
              <v-btn color="primary" size="x-large" rounded="pill" class="header-btn px-10 font-weight-black elevation-20" to="/register">
                Start Free Trial
                <v-icon end icon="mdi-arrow-right"></v-icon>
              </v-btn>
              <v-btn variant="text" color="white" size="x-large" class="font-weight-bold ml-md-4">
                <v-icon start icon="mdi-play-circle-outline" class="mr-2"></v-icon>
                Watch Demo
              </v-btn>
            </div>
            
            <div class="mt-16 platforms-strip">
              <v-icon v-for="platform in platforms" 
                      :key="platform.name" 
                      :icon="platform.icon" 
                      class="mr-8 platform-icon"
                      color="grey-darken-1"
                      :title="platform.name"
              ></v-icon>
            </div>
          </v-col>
          
          <v-col cols="12" lg="5" class="hidden-md-and-down">
            <div class="hero-image-container">
              <div class="hero-dashboard-image-wrapper">
                <v-img src="/images/hero-dashboard.png" 
                       class="hero-dashboard-image elevation-24"
                       cover
                       rounded="xl"
                >
                  <template v-slot:placeholder>
                    <div class="d-flex align-center justify-center fill-height glass-load">
                      <v-progress-circular indeterminate color="primary"></v-progress-circular>
                    </div>
                  </template>
                </v-img>
                <div class="image-glow"></div>
              </div>
              <div class="floating-widget glass-card">
                 <v-icon icon="mdi-trending-up" color="success" class="mr-2"></v-icon>
                 <span class="font-weight-bold">+24% Reach</span>
              </div>
            </div>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- Features Section -->
    <section id="features" class="py-16 bg-surface-darken">
      <v-container>
        <div class="text-center mb-16">
          <h2 class="text-h3 font-weight-black text-white mb-4">Built for the <span class="text-primary">Modern Creator</span></h2>
          <p class="text-h6 text-grey mx-auto max-width-600">Powerful tools designed to scale your presence across all major platforms without compromise.</p>
        </div>
        
        <v-row>
          <v-col v-for="(feature, i) in features" :key="i" cols="12" md="4">
            <v-hover v-slot="{ isHovering, props }">
              <v-card v-bind="props" 
                      class="pa-8 h-100 glass-feature transition-swing" 
                      :elevation="isHovering ? 24 : 2"
                      rounded="xl">
                <v-avatar :color="feature.color" size="64" class="mb-6 elevation-8 hero-feature-icon">
                  <v-icon :icon="feature.icon" color="white" size="32"></v-icon>
                </v-avatar>
                <h3 class="text-h5 font-weight-bold text-white mb-4">{{ feature.title }}</h3>
                <p class="text-body-1 text-grey-lighten-1">{{ feature.desc }}</p>
              </v-card>
            </v-hover>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- Pricing Section -->
    <section id="pricing" class="py-16">
      <v-container>
        <div class="text-center mb-16">
          <h2 class="text-h3 font-weight-black text-white mb-4">Simple, Transparent <span class="text-primary">Pricing</span></h2>
          <p class="text-h6 text-grey mx-auto max-width-600">Choose the plan that fits your growth ambitions.</p>
        </div>

        <v-row justify="center">
          <v-col v-for="plan in plans" :key="plan.id" cols="12" lg="3" md="6">
            <v-card :class="['pa-8 h-100 glass-card pricing-card', { 'border-primary': plan.slug === 'pro' }]" 
                    rounded="xl"
                    :elevation="plan.slug === 'pro' ? 24 : 2">
              <div v-if="plan.slug === 'pro'" class="popular-badge">Most Popular</div>
              <h3 class="text-h6 text-grey text-uppercase font-weight-bold mb-2">{{ plan.name }}</h3>
              <div class="d-flex align-end mb-6">
                <span class="text-h3 font-weight-black text-white">{{ plan.formatted_price }}</span>
                <span class="text-grey mb-2 ml-1">/{{ plan.duration_in_days >= 365 ? 'yr' : 'mo' }}</span>
              </div>
              
              <v-list class="bg-transparent pa-0 mb-8 pb-4 border-b border-white border-opacity-10">
                <v-list-item class="pa-0 min-height-32" v-for="(feature, idx) in plan.features" :key="idx">
                  <template v-slot:prepend>
                    <v-icon icon="mdi-check-circle" color="primary" class="mr-2" size="20"></v-icon>
                  </template>
                  <v-list-item-title class="text-grey-lighten-1 text-body-2">{{ feature }}</v-list-item-title>
                </v-list-item>
              </v-list>

              <v-btn :variant="plan.slug === 'pro' ? 'flat' : 'outlined'" 
                     :color="plan.slug === 'pro' ? 'primary' : 'white'" 
                     block rounded="pill" size="large" 
                     class="font-weight-black"
                     :to="plan.slug === 'business' ? '/pages/contact' : '/register'">
                {{ plan.slug === 'business' ? 'Contact Sales' : 'Get Started' }}
              </v-btn>
            </v-card>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- FAQ Section -->
    <section id="faq" class="py-16 bg-surface-darken border-t border-white border-opacity-5">
      <v-container>
        <div class="text-center mb-16">
          <h2 class="text-h3 font-weight-black text-white mb-4">Frequently Asked <span class="text-primary">Questions</span></h2>
        </div>
        
        <v-row justify="center">
          <v-col cols="12" md="8">
            <v-expansion-panels variant="accordion" class="glass-panels">
              <v-expansion-panel v-for="(item, i) in faqs" :key="i"
                                 class="bg-transparent border-b border-white border-opacity-10 py-2">
                <v-expansion-panel-title class="text-white font-weight-bold">
                  {{ item.q }}
                </v-expansion-panel-title>
                <v-expansion-panel-text class="text-grey-lighten-1">
                  {{ item.a }}
                </v-expansion-panel-text>
              </v-expansion-panel>
            </v-expansion-panels>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- About Section -->
    <section id="about" class="py-16">
      <v-container>
        <v-row align="center">
          <v-col cols="12" md="6">
            <h2 class="text-h3 font-weight-black text-white mb-6">Our <span class="text-primary">Mission</span></h2>
            <p class="text-h6 text-grey-lighten-1 mb-6">
              At SocialBhumis, we believe that managing social media shouldn't be a chore. Our mission is to provide creators and businesses with the most powerful, easy-to-use tools to grow their online presence.
            </p>
            <p class="text-body-1 text-grey mb-8">
              Founded in 2024, we've helped thousands of users automate their workflow, gain deeper insights, and reach millions of people across all major social platforms.
            </p>
          </v-col>
          <v-col cols="12" md="6">
            <div class="glass-card pa-8 d-flex align-center justify-center">
              <v-icon icon="mdi-rocket-launch" color="primary" size="120" class="opacity-20"></v-icon>
            </div>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- Integrations Section -->
    <section id="integrations" class="py-16 bg-surface-darken border-t border-white border-opacity-5">
      <v-container>
        <div class="text-center mb-16">
          <h2 class="text-h3 font-weight-black text-white mb-4">Official <span class="text-primary">Integrations</span></h2>
          <p class="text-h6 text-grey mx-auto max-width-600">Connect your favorite tools and platforms seamlessly.</p>
        </div>
        <v-row class="text-center">
          <v-col v-for="p in platforms" :key="p.name" cols="6" md="3" lg="2" class="mb-8">
            <div class="platform-card d-flex flex-column align-center">
              <v-chip v-if="p.badge" size="x-small" color="primary" variant="tonal" class="mb-3 font-weight-bold badge-chip px-2">
                <v-icon start icon="mdi-check-decagram" size="12" class="mr-1"></v-icon>
                {{ p.badge }}
              </v-chip>
              <v-icon :icon="p.icon" size="48" class="mb-2 platform-logo opacity-50"></v-icon>
              <div class="text-caption text-grey font-weight-bold">{{ p.name }}</div>
            </div>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- Changelog Section -->
    <section id="changelog" class="py-16">
      <v-container>
        <div class="text-center mb-16">
          <h2 class="text-h3 font-weight-black text-white mb-4">What's <span class="text-primary">New</span></h2>
        </div>
        <v-row justify="center">
          <v-col cols="12" md="8">
            <v-card class="glass-card pa-6 mb-4">
              <div class="d-flex align-center mb-4">
                <v-chip color="primary" size="small" class="mr-4">v2.0.0</v-chip>
                <span class="text-grey text-caption">February 2026</span>
              </div>
              <h4 class="text-h6 text-white mb-2">Complete Platform Refresh</h4>
              <p class="text-body-2 text-grey">Migrated to a full SPA architecture for faster performance and better mobile experience.</p>
            </v-card>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- API Section -->
    <section id="api" class="py-16 bg-surface-darken">
      <v-container>
        <v-row align="center">
          <v-col cols="12" md="6">
            <h2 class="text-h3 font-weight-black text-white mb-6">Built for <span class="text-primary">Developers</span></h2>
            <p class="text-h6 text-grey-lighten-1 mb-8">
              Extend SocialBhumis with our robust API. Automate your internal workflows or build custom integrations.
            </p>
            <v-btn variant="outlined" color="primary" rounded="pill" size="large">Documentation Coming Soon</v-btn>
          </v-col>
          <v-col cols="12" md="6">
            <pre class="glass-card pa-6 text-caption text-primary overflow-hidden">
{
  "status": "success",
  "data": {
    "message": "Integrated via SocialBhumis API",
    "version": "v1.0"
  }
}
            </pre>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- Contact Section -->
    <section id="contact" class="py-16 bg-surface-darken border-t border-white border-opacity-5">
      <v-container>
        <div class="text-center mb-16">
          <h2 class="text-h2 font-weight-black text-white mb-4">Get in <span class="text-primary">Touch</span></h2>
          <p class="text-h6 text-grey mx-auto max-width-600">Have questions? We'd love to hear from you.</p>
        </div>
        
        <v-row justify="center">
          <v-col cols="12" md="5" class="mb-6 mb-md-0">
            <v-card class="glass-card pa-8 rounded-xl text-center h-100 d-flex flex-column align-center justify-center">
              <v-icon icon="mdi-map-marker" color="primary" size="48" class="mb-4"></v-icon>
              <h3 class="text-h5 font-weight-bold text-white mb-2">Visit Us</h3>
              <p class="text-body-2 text-grey-lighten-1 mb-6">
                WZ 1164, RANIBAGH<br>
                New Delhi, Delhi, India - 110034
              </p>
              <v-btn variant="outlined" color="primary" rounded="pill" href="mailto:support@bhumis.in" class="px-6">
                support@bhumis.in
              </v-btn>
            </v-card>
          </v-col>
          
          <v-col cols="12" md="5">
            <v-card class="glass-card pa-8 rounded-xl text-center h-100 d-flex flex-column align-center justify-center">
              <v-icon icon="mdi-forum" color="primary" size="48" class="mb-4"></v-icon>
              <h3 class="text-h5 font-weight-bold text-white mb-2">Live Chat</h3>
              <p class="text-body-2 text-grey-lighten-1 mb-6">
                Chat with our team in real-time.
              </p>
              <v-btn color="primary" rounded="pill" size="large" class="px-10 font-weight-bold elevation-10">
                Chat Now
              </v-btn>
            </v-card>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- CTA Section -->
    <section class="py-16 cta-section text-center position-relative">
      <div class="cta-glow"></div>
      <v-container>
        <v-card color="transparent" flat rounded="xl" class="cta-card pa-12">
          <h2 class="text-h2 font-weight-black text-white mb-6">Ready to Scale?</h2>
          <p class="text-h5 text-grey-lighten-1 mb-10 mx-auto max-width-600">Join thousands of creators who manage their workflow with SocialBhumis.</p>
          <v-btn color="primary" size="x-large" rounded="pill" class="px-12 font-weight-black elevation-20" to="/register">
            Create My Account
          </v-btn>
        </v-card>
      </v-container>
    </section>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import axios from 'axios';

const plans = ref([]);
const route = useRoute();

const faqs = [
  { q: 'Which social platforms do you support?', a: 'We currently support Facebook Pages, Instagram (Business & Personal), TikTok Accounts, and YouTube Channels. LinkedIn and Pinterest support is natively integrated.' },
  { q: 'Is my account data safe?', a: 'We use Official APIs exclusively (Meta Graph, TikTok SDK, YouTube Data API). We never store your passwords, and connections are token-based and encrypted.' },
  { q: 'Can I schedule posts for later?', a: 'Absolutely. Use our interactive Calendar to plan and schedule Posts, Reels, and Stories. Our system publishes them automatically at the set time.' },
  { q: 'What is Simulated Live Streaming?', a: 'This unique feature allows you to upload a pre-recorded video and broadcast it as if it were happening Live, maximizing audience reach and engagement.' },
  { q: 'Do you offer a free trial?', a: 'Yes! We offer a 14-day free trial on our Pro plan so you can experience the full power of SocialBhumis before committing.' },
  { q: 'Can I cancel my subscription?', a: 'You can cancel your subscription at any time from your account settings. You will continue to have access until the end of your billing period.' },
  { q: 'Which payment methods do you accept?', a: 'We accept all major credit cards, PayPal, and UPI for Indian customers.' },
  { q: 'Do you offer custom plans for agencies?', a: 'Yes, we have custom Enterprise plans for agencies managing multiple brands. Contact our sales team for a custom quote.' },
  { q: 'Is there a limit to how many posts I can schedule?', a: 'The number of scheduled posts depends on your plan. Our Pro and Business plans offer unlimited scheduling to keep your social presence active 24/7.' }
];

const platforms = [
  { name: 'Facebook', icon: 'mdi-facebook', badge: 'Meta Verified' },
  { name: 'Instagram', icon: 'mdi-instagram', badge: 'Meta Verified' },
  { name: 'TikTok', icon: 'mdi-music-note', badge: 'Official SDK' },
  { name: 'YouTube', icon: 'mdi-youtube', badge: 'Official API' },
  { name: 'LinkedIn', icon: 'mdi-linkedin', badge: 'Official API' },
  { name: 'Pinterest', icon: 'mdi-pinterest', badge: 'Official API' },
  { name: 'X', icon: 'mdi-twitter', badge: 'Official API' }
];

const features = [
  { 
    title: 'Verified Security', 
    icon: 'mdi-lock-check-outline', 
    color: 'primary',
    desc: 'We never ask for your passwords. Connections are handled via official OAuth protocols directly with the platforms.'
  },
  { 
    title: 'Zero Shadowban Risk', 
    icon: 'mdi-shield-account-outline', 
    color: 'secondary',
    desc: '100% compliant with Facebook, Instagram, and TikTok policies. Your accounts are safe with our official integration.'
  },
  { 
    title: 'Direct API Speed', 
    icon: 'mdi-lightning-bolt-outline', 
    color: 'info',
    desc: 'Instant publishing and real-time analytics. No middlemen, no delays. Just pure, direct platform connection.'
  },
  { 
    title: 'AI Multimedia Suite', 
    icon: 'mdi-movie-plus-outline', 
    color: 'success',
    desc: 'Generate viral UGC-style images & videos. Includes deep vision-based product analysis and iterative AI refinements.'
  },
  { 
    title: 'Advanced Analytics', 
    icon: 'mdi-chart-timeline-variant', 
    color: 'warning',
    desc: 'Deep dive into your performance with unified stats across all platforms in one dashboard.'
  },
  { 
    title: 'Official Compliance', 
    icon: 'mdi-shield-check-outline', 
    color: 'primary',
    desc: 'Integrate directly with official APIs for TikTok, Meta, and YouTube. Your accounts are always safe.'
  }
];

onMounted(async () => {
  try {
    const params = {};
    if (route.query.currency) {
      params.currency = route.query.currency;
    }
    
    const res = await axios.get('/api/v1/plans', { params });
    if (res.data.success) {
      plans.value = res.data.data;
    }
  } catch (e) {
    console.error('Failed to load plans:', e);
  }
});
</script>

<style scoped>
.landing-page {
  background-color: #0d0012;
  min-height: 100vh;
  position: relative;
  overflow-x: hidden;
  color: white;
}

.glass-nav {
  background: rgba(13, 0, 18, 0.7) !important;
  backdrop-filter: blur(10px);
  border-bottom: 1px solid rgba(255, 255, 255, 0.05) !important;
}

.hero-wrapper {
  min-height: 100vh;
  padding-top: 80px;
  position: relative;
}

.bg-glow {
  position: absolute;
  top: 10%;
  right: -5%;
  width: 700px;
  height: 700px;
  background: radial-gradient(circle, rgba(224, 0, 108, 0.2) 0%, transparent 60%);
  border-radius: 50%;
  pointer-events: none;
  filter: blur(80px);
}

.text-gradient {
  background: linear-gradient(90deg, #ff0080, #7928ca);
  -webkit-background-clip: text;
  background-clip: text;
  -webkit-text-fill-color: transparent;
  display: inline-block;
}

.max-width-600 {
  max-width: 600px;
}

.platform-icon {
  font-size: 32px;
  opacity: 0.5;
  transition: all 0.3s;
}
.platform-icon:hover {
  opacity: 1;
  color: #ff0080 !important;
}

.hero-image-container {
  position: relative;
  padding: 40px;
}

.hero-dashboard-image-wrapper {
  position: relative;
  z-index: 1;
  border-radius: 20px;
  overflow: visible;
  animation: float 6s ease-in-out infinite;
}

.hero-dashboard-image {
  border: 1px solid rgba(255, 255, 255, 0.1);
  box-shadow: 0 40px 100px rgba(0,0,0,0.8);
}

.image-glow {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  width: 120%;
  height: 120%;
  background: radial-gradient(circle, rgba(255, 0, 128, 0.2) 0%, transparent 70%);
  z-index: -1;
  pointer-events: none;
}

.glass-load {
  background: rgba(13, 0, 18, 0.5);
  backdrop-filter: blur(10px);
}


@keyframes float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-20px); }
}

.glass-feature {
  background: rgba(255, 255, 255, 0.02);
  backdrop-filter: blur(4px);
  border: 1px solid rgba(255, 255, 255, 0.05);
  transition: all 0.4s cubic-bezier(0.165, 0.84, 0.44, 1);
}

.glass-feature:hover {
  background: rgba(255, 255, 255, 0.05);
  transform: translateY(-10px);
}

.hero-feature-icon {
  transition: transform 0.4s;
}
.glass-feature:hover .hero-feature-icon {
  transform: rotate(10deg) scale(1.1);
}

.popular-badge {
  position: absolute;
  top: -12px;
  left: 50%;
  transform: translateX(-50%);
  background: #ff0080;
  color: white;
  padding: 4px 16px;
  border-radius: 20px;
  font-size: 0.75rem;
  font-weight: bold;
  text-transform: uppercase;
  box-shadow: 0 4px 20px rgba(255, 0, 128, 0.4);
}

.pricing-card {
  transition: all 0.4s cubic-bezier(0.165, 0.84, 0.44, 1);
  position: relative;
  overflow: visible !important;
}

.pricing-card:hover {
  transform: translateY(-10px);
}

.border-primary {
  border: 1px solid rgba(255, 0, 128, 0.5) !important;
}

.glass-panels :deep(.v-expansion-panel-title) {
  padding: 20px !important;
}

.cta-section {
  overflow: hidden;
}

.cta-glow {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  width: 1000px;
  height: 600px;
  background: radial-gradient(circle, rgba(121, 40, 202, 0.1) 0%, transparent 60%);
  pointer-events: none;
}

.hover-glow:hover {
  text-shadow: 0 0 10px rgba(255,255,255,0.5);
}

.hover-white:hover {
  color: white !important;
  transition: color 0.3s;
}

.footer-list :deep(.v-list-item) {
   min-height: 32px;
}

@media (max-width: 960px) {
  .text-h1 { font-size: 3rem !important; }
}
</style>
