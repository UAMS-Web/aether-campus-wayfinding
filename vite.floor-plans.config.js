import { defineConfig } from 'vite'

// Builds the floor plan view's front end (UAMS-Web/aether-campus-wayfinding#14) into
// resources/dist/frontend, beside the campus map's build, which `npm run build` writes first and
// this must not empty. The view links the file names written here, so they carry no hash. The
// output is committed, because a Composer install does not run npm.
export default defineConfig({
    build: {
        outDir: 'resources/dist/frontend',
        emptyOutDir: false,
        rolldownOptions: {
            input: 'resources/js/floor-plans.js',
            output: {
                entryFileNames: 'floor-plans.js',
                assetFileNames: 'floor-plans[extname]',
                codeSplitting: false,
            },
        },
    },
})
