import { defineConfig } from 'vite';
import { resolve } from 'path';

export default defineConfig({
  build: {
    lib: {
      entry: resolve(__dirname, 'src/translator.ts'),
      name: 'LinguaReactTranslator',
      fileName: 'translator',
      formats: ['es'],
    },
    rollupOptions: {
      external: ['react', 'react/jsx-runtime', '@inertiajs/react'],
      output: {
        globals: {
          react: 'React',
          'react/jsx-runtime': 'ReactJSXRuntime',
          '@inertiajs/react': 'InertiaReact',
        },
      },
    },
    sourcemap: true,
    // The root bundle (`vite.config.ts`) already cleaned and wrote
    // `dist/lingua-react.js`; keep it and only add `dist/translator.js`.
    emptyOutDir: false,
  },
});
