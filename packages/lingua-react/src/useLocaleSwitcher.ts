import { router, usePage } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import type { LinguaProps, LocaleMetadata } from './types';

/**
 * Hook return type for useLocaleSwitcher.
 */
export interface UseLocaleSwitcherReturn {
  /** Current locale. */
  locale: string;
  /** List of supported locales. */
  locales: string[];
  /** Display metadata for every supported locale from the shared payload. */
  localeMetadata: Record<string, LocaleMetadata>;
  /** Text direction ('ltr' or 'rtl') for the current locale. */
  direction: 'ltr' | 'rtl';
  /** Whether the current locale is RTL. */
  isRtl: boolean;
  /**
   * Switch to a different locale by posting to the shared
   * `localeSwitchEndpoint`. A no-op when `next` already matches the current
   * locale, so repeated selection of the active option never issues a visit.
   */
  setLocale: (next: string) => void;
  /** True for the duration of the Inertia visit started by `setLocale`. */
  isSwitching: boolean;
}

/**
 * Headless React hook for building a locale switcher UI on top of Laravel
 * Lingua's shared Inertia payload. Unlike `useTranslations()`, this hook has
 * no translation-lookup responsibilities — it only exposes the data and the
 * action a locale-switching control needs, so any UI (shadcn, DaisyUI,
 * Radix, a plain `<select>`) can be built around it without this package
 * taking a dependency on a specific component library.
 *
 * @example
 * ```tsx
 * function LocaleSelect() {
 *   const { locale, locales, localeMetadata, setLocale, isSwitching } = useLocaleSwitcher();
 *
 *   return (
 *     <select
 *       value={locale}
 *       disabled={isSwitching}
 *       onChange={(e) => setLocale(e.target.value)}
 *     >
 *       {locales.map((code) => (
 *         <option key={code} value={code}>
 *           {localeMetadata[code]?.displayName ?? code}
 *         </option>
 *       ))}
 *     </select>
 *   );
 * }
 * ```
 */
export function useLocaleSwitcher(): UseLocaleSwitcherReturn {
  const { props } = usePage<{ lingua?: LinguaProps; [key: string]: unknown }>();
  const lingua = props.lingua;

  const locale = lingua?.locale ?? 'en';
  const locales = lingua?.locales ?? ['en'];
  const localeMetadata = lingua?.localeMetadata ?? {};
  const direction = lingua?.direction ?? 'ltr';
  const isRtl = lingua?.isRtl ?? false;
  const localeSwitchEndpoint = lingua?.localeSwitchEndpoint ?? '/locale';

  // Tracks only the visit started by this hook instance's own `setLocale`
  // call, not Inertia's global navigation state.
  const [isSwitching, setIsSwitching] = useState(false);

  const setLocale = useCallback(
    (next: string): void => {
      if (next === locale) return;

      setIsSwitching(true);

      router.post(
        localeSwitchEndpoint,
        { locale: next },
        {
          preserveScroll: true,
          onFinish: () => setIsSwitching(false),
        }
      );
    },
    [locale, localeSwitchEndpoint]
  );

  return {
    locale,
    locales,
    localeMetadata,
    direction,
    isRtl,
    setLocale,
    isSwitching,
  };
}
