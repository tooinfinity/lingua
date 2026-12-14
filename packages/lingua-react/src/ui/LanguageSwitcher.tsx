import * as SelectPrimitive from '@radix-ui/react-select';
import { Check, ChevronDown, Globe } from 'lucide-react';
import { useLocaleSwitcher } from '../useLocaleSwitcher';

/**
 * Joins class names, skipping falsy values. Kept local and dependency-free
 * rather than pulling in `clsx`/`tailwind-merge` for one component.
 */
function cx(...classes: Array<string | false | undefined>): string {
  return classes.filter(Boolean).join(' ');
}

export interface LanguageSwitcherProps {
  /** Additional classes merged onto the trigger button. */
  className?: string;
  /** Dropdown alignment relative to the trigger. Defaults to 'end'. */
  align?: 'start' | 'center' | 'end';
  /**
   * Which `localeMetadata` field to render for each option. Defaults to
   * 'displayName' (e.g. "French"); 'nativeName' renders the locale's own
   * script (e.g. "Français").
   */
  labelBy?: 'displayName' | 'nativeName';
  /** Accessible label for the trigger. Defaults to 'Language'. */
  'aria-label'?: string;
}

/**
 * Ready-to-use locale switcher built on Radix's Select primitive, styled to
 * match shadcn/ui's default Select. This is the only module in the package
 * that imports `@radix-ui/react-select` and `lucide-react` — it lives behind
 * the `@tooinfinity/lingua-react/ui` subpath so consumers who only use
 * `useTranslations()` or `useLocaleSwitcher()` never bundle these.
 *
 * @example
 * ```tsx
 * import { LanguageSwitcher } from '@tooinfinity/lingua-react/ui';
 * import '@tooinfinity/lingua-react/ui/styles.css';
 *
 * <LanguageSwitcher />
 * ```
 */
export function LanguageSwitcher({
  className,
  align = 'end',
  labelBy = 'displayName',
  'aria-label': ariaLabel = 'Language',
}: LanguageSwitcherProps) {
  const { locale, locales, localeMetadata, setLocale, isSwitching } = useLocaleSwitcher();

  return (
    <SelectPrimitive.Root value={locale} onValueChange={setLocale} disabled={isSwitching}>
      <SelectPrimitive.Trigger
        aria-label={ariaLabel}
        className={cx(
          'lingua-select-trigger inline-flex h-9 min-w-[112px] items-center justify-between gap-2 rounded-md border border-input bg-background px-3 text-sm shadow-sm outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
          className
        )}
      >
        <Globe aria-hidden="true" className="size-4 shrink-0" />
        <SelectPrimitive.Value />
        <SelectPrimitive.Icon asChild>
          <ChevronDown className="size-4 shrink-0 opacity-50" />
        </SelectPrimitive.Icon>
      </SelectPrimitive.Trigger>

      <SelectPrimitive.Portal>
        <SelectPrimitive.Content
          align={align}
          position="popper"
          sideOffset={4}
          className="lingua-select-content z-50 overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md"
        >
          <SelectPrimitive.Viewport className="p-1">
            {locales.map((code) => (
              <SelectPrimitive.Item
                key={code}
                value={code}
                className="lingua-select-item relative flex cursor-default select-none items-center gap-2 rounded-sm py-1.5 pr-2 pl-8 text-sm outline-none data-[highlighted]:bg-accent data-[highlighted]:text-accent-foreground"
              >
                <span className="absolute left-2 flex size-3.5 items-center justify-center">
                  <SelectPrimitive.ItemIndicator>
                    <Check className="size-4" />
                  </SelectPrimitive.ItemIndicator>
                </span>
                <SelectPrimitive.ItemText>
                  {localeMetadata[code]?.[labelBy] ?? code}
                </SelectPrimitive.ItemText>
              </SelectPrimitive.Item>
            ))}
          </SelectPrimitive.Viewport>
        </SelectPrimitive.Content>
      </SelectPrimitive.Portal>
    </SelectPrimitive.Root>
  );
}
