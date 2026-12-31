import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
  plugins: [laravel({ input: ['resources/css/app.css', 'resources/js/main.tsx'], refresh: true }), react(), tailwindcss()],
  resolve: { alias: { '@': new URL('./resources/js', import.meta.url).pathname } },
  worker: { format: 'es' },
  build: { chunkSizeWarningLimit: 1200 },
});
