import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(() => ({
  plugins: [
    react(),
    laravel({
      input: [
        'resources/js/rentals/app.tsx',
        'resources/js/dance/portal.tsx',
        'resources/css/dance-site.css',
        'resources/css/dance-portal.css',
        'resources/css/app.css',
        'resources/css/marketplace.css',
        'resources/css/subscriptions-pilot-customer.css',
        'resources/js/marketplace-wallet.js',
        'resources/js/marketplace-videos.js',
        'resources/js/marketplace-plus-films.js',
        'resources/js/marketplace-plus-feature.js',
        'resources/js/marketplace-plus-earnings.js',
        'resources/css/marketplace-booth-kit.css',
        'resources/js/marketplace-booth-kit.js',
        'resources/js/marketplace-feed.js',
        'resources/js/marketplace-mobile-menu.js',
        'resources/js/marketplace-notice-counts.js',
        'resources/js/marketplace-maker-guide.js',
        'resources/js/marketplace-map.js',
        'resources/js/marketplace-pickup-scan.js',
        'resources/js/marketplace-pickup-clock.js',
        'resources/js/marketplace-shop-again.js',
        'resources/js/marketplace-welcome.js',
        'resources/js/marketplace-account.js',
        'resources/js/marketplace-install.js',
        'resources/js/website-shop-pay.js',
        'resources/js/marketplace-management.js',
        'resources/js/marketplace-listing-photos.js',
        'resources/js/marketplace-story-draft.js',
        'resources/js/marketplace-organizer-desk.js',
        'resources/js/marketplace-buyer-orders.js',
        'resources/js/marketplace-review-draft.js',
        'resources/js/app.js',
        'resources/js/stockists/locator.js',
        'resources/js/stockists/admin.js',
        'resources/js/wholesale-label-admin.js',
        'resources/js/wholesale-label-bootstrap.js',
        'resources/js/subscriptions-pilot.js',
        'resources/js/subscriptions-pilot-customer.js',
        'resources/js/enterprise/voice-jobs-entry.js',
        'resources/js/workspace-settings.js',
        'resources/js/workspace-draft.js',
        'resources/js/team/app.js',
        'resources/js/team/show-text.js',
        'resources/js/tenant-payment-setup.js',
        'resources/css/evergrove-site.css',
        'resources/js/evergrove-site.js',
        'resources/css/evergrove-booking.css',
        'resources/js/evergrove-booking.js',
        'resources/js/highlevel/fleet.js',
        'resources/js/field-service/fleet-map.js',
        'resources/js/trajectory/app.js',
        'resources/js/trajectory/cash-forecast.jsx',
        'resources/js/admin/master-data-grid.tsx',
        'resources/js/marketing/customers-grid.tsx',
        'resources/js/field-service/jobs-grid.tsx',
        'resources/js/shopify/dashboard.tsx',
        'resources/js/shopify/wholesale-messaging.tsx',
        'resources/js/shopify/birthday-email-composer.tsx',
      ],
      refresh: true,
    }),
    tailwindcss(),
  ],

  // Keep Vite dev server predictable for Laravel + Safari
  server: {
    host: 'localhost',
    port: 5173,
    strictPort: true,
    origin: 'http://localhost:5173',
    cors: true,
    hmr: {
      host: 'localhost',
      port: 5173,
    },
    watch: {
      // don’t let compiled blade views trigger endless rebuild loops
      ignored: [
        '**/storage/**',
        '**/bootstrap/cache/**',
        '**/public/build/**',
      ],
    },
  },

  // Make sure prod build matches what Laravel expects
  build: {
    manifest: 'manifest.json',
    outDir: 'public/build',
    emptyOutDir: true,
  },
}));
