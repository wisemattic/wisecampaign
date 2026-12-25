import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import { wpReact } from '../shared/wpReact.js'

// https://vitejs.dev/config/
export default defineConfig({
    plugins: [react(), wpReact()],
    build: {
        manifest: true,
        rollupOptions: {
            input: 'src/main.jsx',
        },
    },
    server: {
        cors: true,
        strictPort: true,
        port: 5174,
        hmr: {
            host: 'localhost',
        },
    }
})
