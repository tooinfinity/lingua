/**
 * Standalone, framework-independent translation utilities.
 *
 * This entry point intentionally imports neither React nor Inertia, so
 * importing `createTranslator` or `applyReplacements` from
 * `@tooinfinity/lingua-react/translator` adds no React dependency to the
 * consumer's module graph. Use it in ordinary modules, tests, and SSR-safe
 * code where React hooks are unavailable.
 *
 * The root entry (`@tooinfinity/lingua-react`) re-exports these as well, but
 * its module graph also includes `useTranslations()`, which statically imports
 * React and `@inertiajs/react`.
 */

export { applyReplacements, createTranslator } from './createTranslator';
export type { CreateTranslatorOptions, Translator } from './createTranslator';
