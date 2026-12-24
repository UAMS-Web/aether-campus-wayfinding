import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vite'

// Builds the campus map block's front end (UAMS-Web/aether-campus-wayfinding#11) into
// resources/dist/frontend, which the provider publishes to public/vendor/aether-campus-wayfinding/frontend.
// The block's view links the file names written here, so they carry no hash. The output is
// committed, because a Composer install does not run npm.

// MapLibre starts its worker from `maplibre-gl-worker.mjs` beside the bundle, which the bundle does
// not include. Its source map is not shipped, so the comment pointing at it is dropped.
const worker = fileURLToPath(new URL('./node_modules/maplibre-gl/dist/maplibre-gl-worker.mjs', import.meta.url))

export default defineConfig({
    build: {
        // MapLibre alone is about a megabyte; the block loads it only on pages that carry a map.
        chunkSizeWarningLimit: 1200,
        outDir: 'resources/dist/frontend',
        emptyOutDir: true,
        rolldownOptions: {
            input: 'resources/js/campus-map.js',
            output: {
                entryFileNames: 'campus-map.js',
                assetFileNames: 'campus-map[extname]',
                codeSplitting: false,
            },
        },
    },
    plugins: [
        {
            name: 'maplibre-worker',
            generateBundle() {
                const source = readFileSync(worker, 'utf8').replace(/\n\/\/# sourceMappingURL=\S+\s*$/, '\n')
                this.emitFile({ type: 'asset', fileName: 'maplibre-gl-worker.mjs', source })
            },
        },
    ],
})
