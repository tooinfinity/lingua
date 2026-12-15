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

const TAG_TOKEN =
  /<(\/?)([a-zA-Z][a-zA-Z0-9_-]*)\s*>|<(\/?)([a-zA-Z][a-zA-Z0-9_-]*)\s+[^>]*>/g;

/**
 * Split a translated string into text and named-component segments, recognising
 * i18next-style `<tag>...</tag>` spans. Markup without a matching closing tag is
 * left as literal text.
 *
 * Uses a stack instead of a single regular expression so that nested spans of
 * the same tag name (e.g. `<strong>Outer <strong>inner</strong> text</strong>`)
 * are matched correctly — the inner tag closes before the outer one because it
 * sits on top of the stack.
 */
function parseSegments(message: string): Segment[] {
  const segments: Segment[] = [];
  // Stack of open tags awaiting their close. `openStart` is the index of `<`,
  // `openEnd` is the index right after the opening `>`.
  const stack: Array<{ tag: string; openStart: number; openEnd: number }> = [];

  let lastIndex = 0;

  for (const match of message.matchAll(TAG_TOKEN)) {
    const full = match[0];
    const start = match.index;
    const isClose = match[1] === '/' || match[3] === '/';
    const tag = match[2] || match[4];

    if (!isClose) {
      // Opening tag: any text before it at depth 0 is literal text.
      if (stack.length === 0 && lastIndex < start) {
        segments.push({ type: 'text', content: message.slice(lastIndex, start) });
      }
      stack.push({ tag, openStart: start, openEnd: start + full.length });
    } else {
      // Closing tag: only matches if it closes the most recent open tag of the
      // same name (proper LIFO nesting). Same-name nesting works because the
      // inner tag is on top of the stack. Mismatched close tags are ignored and
      // become part of the enclosing component's raw text content.
      let openIdx = -1;
      for (let i = stack.length - 1; i >= 0; i--) {
        if (stack[i].tag === tag) {
          openIdx = i;
          break;
        }
      }
      if (openIdx !== -1 && openIdx === stack.length - 1) {
        const completed = stack.pop()!;
        const content = message.slice(completed.openEnd, start);
        const component: Segment = { type: 'component', tag, content };

        if (stack.length === 0) {
          segments.push(component);
        }
        // When inside another component, the parent's content is captured as
        // raw text between its open and close, so this component's markup is
        // already included and will be re-parsed recursively.
      }
    }

    lastIndex = start + full.length;
  }

  // Remaining text at depth 0 is literal. Unclosed tags and everything from the
  // first unclosed tag onward are emitted as literal text.
  if (stack.length > 0) {
    segments.push({ type: 'text', content: message.slice(stack[0].openStart) });
  } else if (lastIndex < message.length) {
    segments.push({ type: 'text', content: message.slice(lastIndex) });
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
