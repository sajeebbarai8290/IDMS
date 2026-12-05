import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  build: {
    rollupOptions: {
      output: {
        manualChunks(id) {
          if (!id.includes('node_modules')) {
            return;
          }
          if (id.includes('/ol/') || id.includes('\\ol\\') || id.includes('/leaflet/') || id.includes('\\leaflet\\') || id.includes('/shpjs/') || id.includes('\\shpjs\\')) {
            return 'vendor-gis';
          }
          if (id.includes('/react/') || id.includes('\\react\\') || id.includes('/react-dom/') || id.includes('\\react-dom\\') || id.includes('/react-router-dom/') || id.includes('\\react-router-dom\\')) {
            return 'vendor-react';
          }
          if (id.includes('/bootstrap/') || id.includes('\\bootstrap\\') || id.includes('/@popperjs/') || id.includes('\\@popperjs\\')) {
            return 'vendor-bootstrap';
          }
          if (id.includes('/@tanstack/') || id.includes('\\@tanstack\\') || id.includes('/axios/') || id.includes('\\axios\\')) {
            return 'vendor-data';
          }
        },
      },
    },
  },
});
