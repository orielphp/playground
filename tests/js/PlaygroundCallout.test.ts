import { mount } from '@vue/test-utils';
import { expect, it } from 'vitest';
import PlaygroundCallout from '@/components/PlaygroundCallout.vue';

it('draws markup in its body prop as text, never as markup', () => {
    const body =
        'A prop is data: <img src=x onerror="alert(1)"> arrives as these characters.';
    const callout = mount(PlaygroundCallout, { props: { tone: 'note', body } });

    // The positive control: the characters are drawn, so the absent img measures parsing.
    expect(callout.text()).toBe(body);
    expect(callout.find('img').exists()).toBe(false);
});
