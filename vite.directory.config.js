import { defineConfig } from 'vite'

// Builds the place directory's script and stylesheet (UAMS-Web/aether-campus-wayfinding#7) into
// resources/dist/frontend beside the campus map's, which the provider publishes. It runs after
// vite.frontend.config.js, which empties that directory, so it keeps what is there. The view links
// these names, so they carry no hash. The output is committed, because a Composer install does not
// run npm.
export default defineConfig({
    build: {
        outDir: 'resources/dist/frontend',
        emptyOutDir: false,
        rolldownOptions: {
            input: 'resources/js/campus-directory.js',
            output: {
                entryFileNames: 'campus-directory.js',
                assetFileNames: 'campus-directory[extname]',
                codeSplitting: false,
            },
        },
    },
})
