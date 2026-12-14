import { cloneElement, isValidElement, Children, type ReactElement, type ReactNode } from 'react';
import { useTranslations } from './useTranslations';

export interface TransProps {
  /** Translation key resolved through `__()`. */
  i18nKey: string;
  /** Component placeholders keyed by the tag name appearing in the translation string. */
  components: Record<string, ReactElement>;
  /** Optional `:placeholder` replacements passed to `__()`. */
  replacements?: Record<string, string | number>;
}

type Segment =
  | { type: 'text'; content: string }
  | { type: 'component'; tag: string; content: string };

const COMPONENT_TAG = /<([a-zA-Z][a-zA-Z0-9_-]*)>([\s\S]*?)<\/\1>/g;

/**
 * Split a translated string into text and named-component segments, recognising
 * i18next-style `<tag>...</tag>` spans. Markup without a matching closing tag is
 * left as literal text.
 */
function parseSegments(message: string): Segment[] {
  const parts = message.split(COMPONENT_TAG);
  const segments: Segment[] = [];

  for (let i = 0; i < parts.length; i++) {
    if (i % 3 === 0) {
      if (parts[i] !== '') segments.push({ type: 'text', content: parts[i] });
    } else if (i % 3 === 1) {
      segments.push({
        type: 'component',
        tag: parts[i],
        content: parts[i + 1] ?? '',
      });
    }
  }

  return segments;
}

/**
 * Inject translated children into a placeholder element while preserving its
 * entire component tree. Radix `Slot`/shadcn/ui `asChild` wrappers forward
 * props to their single element child, so the translated text must reach the
 * innermost element — but every wrapper above it must stay in the tree so its
 * styling, props, and event handlers still apply.
 *
 * Walks single-element children recursively, replacing each level's children
 * with the injected result. When an element has zero or multiple element
 * children, the translated children are injected directly at that level.
 */
function injectChildren(element: ReactElement, children: ReactNode): ReactElement {
  const childElements = Children.toArray(element.props.children).filter(isValidElement);

  if (childElements.length === 1) {
    const child = childElements[0];
    return cloneElement(element, undefined, injectChildren(child, children));
  }

  return cloneElement(element, undefined, children);
}

/**
 * Render segments into React nodes. Component segments clone their registered
 * element and inject the recursively rendered inner text into the element
 * tree, so nested `<tag>` spans nest components and wrapper components (such
 * as `asChild` buttons) are preserved. Missing components render their inner
 * content without a wrapper, still processing any nested placeholders.
 */
function renderSegments(
  segments: Segment[],
  components: Record<string, ReactElement>,
): ReactNode {
  return segments.map((segment, index) => {
    if (segment.type === 'text') return segment.content;

    const element = components[segment.tag];
    const children = renderSegments(parseSegments(segment.content), components);

    if (!element) return children;

    return cloneElement(injectChildren(element, children), {
      key: `trans-${index}`,
    });
  });
}

/**
 * Rich translation component. Renders a Laravel translation string as React
 * nodes, replacing `<tag>...</tag>` spans with registered React elements and
 * injecting the translated inner text as their children. No
 * `dangerouslySetInnerHTML` is used.
 *
 * @example
 * ```tsx
 * import { Trans } from '@tooinfinity/lingua-react';
 *
 * // lang/en/messages.php: 'terms.accept' => 'I accept the <terms>terms and conditions</terms>.'
 * <Trans
 *   i18nKey="terms.accept"
 *   components={{
 *     terms: <a href="/terms" />,
 *     strong: <strong />,
 *   }}
 * />
 * ```
 *
 * Missing keys follow the existing `__()` fallback (the key is rendered as
 * text). Component placeholders are deterministic: repeated tags clone a fresh
 * element for each occurrence, and the inner text is injected as `children`
 * via `React.cloneElement`.
 */
export function Trans({ i18nKey, components, replacements }: TransProps) {
  const { __ } = useTranslations();
  const message = __(i18nKey, replacements);
  const segments = parseSegments(message);

  return (
    <>
      {renderSegments(segments, components)}
    </>
  );
}
