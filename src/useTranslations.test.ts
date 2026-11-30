import { describe, expect, it } from 'vitest';
import { applyReplacements } from './useTranslations';

describe('applyReplacements (literal-safe placeholder interpolation)', () => {
  it('replaces a basic :name placeholder', () => {
    expect(applyReplacements('Hello :name', { name: 'Jane' })).toBe('Hello Jane');
  });

  it('replaces multiple occurrences of the same placeholder', () => {
    expect(applyReplacements(':name and :name', { name: 'Jane' })).toBe(
      'Jane and Jane'
    );
  });

  it('replaces multiple different placeholders', () => {
    expect(
      applyReplacements(':greeting, :name!', { greeting: 'Hi', name: 'Jane' })
    ).toBe('Hi, Jane!');
  });

  it('leaves the string unchanged when replacements is undefined', () => {
    expect(applyReplacements('Hello :name')).toBe('Hello :name');
  });

  it('leaves the string unchanged when replacements is empty', () => {
    expect(applyReplacements('Hello :name', {})).toBe('Hello :name');
  });

  it('leaves missing placeholders (not present in the string) unchanged', () => {
    expect(applyReplacements('Hello :name', { missing: 'x' })).toBe('Hello :name');
  });

  it('stringifies numeric replacement values consistently', () => {
    expect(applyReplacements('count: :n', { n: 5 })).toBe('count: 5');
    expect(applyReplacements('count: :n', { n: 0 })).toBe('count: 0');
    expect(applyReplacements('price: :p', { p: 9.99 })).toBe('price: 9.99');
    expect(applyReplacements('neg: :n', { n: -3 })).toBe('neg: -3');
  });

  it('treats placeholder keys with regex metacharacters literally', () => {
    const key = 'na.me';
    expect(applyReplacements('hi :na.me', { [key]: 'Jane' })).toBe('hi Jane');
  });

  it('treats placeholder keys containing dots literally', () => {
    expect(applyReplacements('v: :ver.sion', { 'ver.sion': '1.3.0' })).toBe(
      'v: 1.3.0'
    );
  });

  it('treats placeholder keys containing regex operators literally', () => {
    expect(applyReplacements('x: :a*b', { 'a*b': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :a+b', { 'a+b': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :a?b', { 'a?b': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :[abc]', { '[abc]': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :(group)', { '(group)': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :{n}', { '{n}': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :|', { '|': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :^', { '^': 'z' })).toBe('x: z');
    expect(applyReplacements('x: :$', { '$': 'z' })).toBe('x: z');
  });

  it('inserts replacement values containing $ literally (no replacement-token interpretation)', () => {
    expect(applyReplacements('v: :val', { val: '$&' })).toBe('v: $&');
    expect(applyReplacements('v: :val', { val: "$'" })).toBe("v: $'");
    expect(applyReplacements('v: :val', { val: '$`' })).toBe("v: $`");
    expect(applyReplacements('v: :val', { val: '$$' })).toBe('v: $$');
    expect(applyReplacements('v: :val', { val: '$1' })).toBe('v: $1');
    expect(applyReplacements('v: :val', { val: '$_' })).toBe('v: $_');
  });

  it('inserts replacement values containing backslashes literally', () => {
    expect(applyReplacements('p: :path', { path: 'C:\\Users\\x' })).toBe(
      'p: C:\\Users\\x'
    );
    expect(applyReplacements('re: :re', { re: '\\d+' })).toBe('re: \\d+');
  });

  it('inserts replacement values containing dollar signs and backslashes together literally', () => {
    expect(applyReplacements('v: :val', { val: '$1\\$2' })).toBe('v: $1\\$2');
  });

  it('does not interpret replacement tokens even when the placeholder appears multiple times', () => {
    expect(applyReplacements(':val :val', { val: '$&' })).toBe('$& $&');
  });
});
