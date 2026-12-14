import { defineConfig } from 'vite';
import { resolve } from 'path';

export default defineConfig({
  build: {
    lib: {
      entry: resolve(__dirname, 'src/ui/index.ts'),
      name: 'LinguaReactUi',
      fileName: 'ui',
      formats: ['es'],
    },
    rollupOptions: {
      external: [
        'react',
        'react/jsx-runtime',
        '@inertiajs/react',
        // Real (non-peer) dependencies of this package: left external so
        // they resolve from this package's own node_modules install at
        // runtime, rather than being bundled a second time into ui.js.
        '@radix-ui/react-select',
        'lucide-react',
      ],
      output: {
        globals: {
          react: 'React',
          'react/jsx-runtime': 'ReactJSXRuntime',
          '@inertiajs/react': 'InertiaReact',
          '@radix-ui/react-select': 'RadixSelect',
          'lucide-react': 'LucideReact',
        },
      },
    },
    sourcemap: true,
    // The root bundle (`vite.config.ts`) already cleaned and wrote
    // `dist/lingua-react.js`; keep it and only add `dist/ui.js`.
    emptyOutDir: false,
  },
});
