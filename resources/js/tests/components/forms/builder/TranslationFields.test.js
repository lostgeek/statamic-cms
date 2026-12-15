import { mount } from '@vue/test-utils';
import { expect, test, vi } from 'vitest';
import { reactive, ref } from 'vue';
import TranslationFields from '@/components/forms/builder/TranslationFields.vue';
import { withLocalization, withSiteLocalizations } from '@/composables/forms/localizations';

const context = {};
vi.mock('@/pages/forms/Builder.vue', () => ({ injectBuilderContext: () => context }));

globalThis.__ = (key) => key;

const fields = [
    { key: 'display', label: 'Label', placeholder: 'Section' },
    { key: 'instructions', label: 'Help Text', type: 'textarea' },
];

const sites = [{ handle: 'fr', name: 'French' }, { handle: 'de', name: 'German' }];

function mountFields(item, site = 'fr') {
    const dirty = vi.fn();
    const translationSite = ref(site);

    Object.assign(context, { dirty, localizableSites: sites, translationSite });

    return { wrapper: mount(TranslationFields, { props: { item, fields } }), dirty, translationSite };
}

test('it shows the translations of the selected site', async () => {
    const item = reactive({
        display: 'Contact',
        localizations: { fr: { display: 'Coordonnées' }, de: { display: 'Kontakt' } },
    });

    const { wrapper, translationSite } = mountFields(item);

    expect(wrapper.find('input').element.value).toBe('Coordonnées');
    expect(wrapper.find('textarea').element.value).toBe('');

    translationSite.value = 'de';
    await wrapper.vm.$nextTick();

    expect(wrapper.find('input').element.value).toBe('Kontakt');
});

test('it uses the default value as the placeholder', () => {
    const { wrapper } = mountFields(reactive({ display: 'Contact' }));

    expect(wrapper.find('input').attributes('placeholder')).toBe('Contact');
});

test('it falls back to the given placeholder', () => {
    const { wrapper } = mountFields(reactive({}));

    expect(wrapper.find('input').attributes('placeholder')).toBe('Section');
});

test('it writes a translation to the selected site', async () => {
    const item = reactive({ display: 'Contact', localizations: { de: { display: 'Kontakt' } } });

    const { wrapper, dirty } = mountFields(item);

    await wrapper.find('input').setValue('Coordonnées');

    expect(item.localizations).toEqual({ de: { display: 'Kontakt' }, fr: { display: 'Coordonnées' } });
    expect(item.display).toBe('Contact');
    expect(dirty).toHaveBeenCalled();
});

test('it removes a translation once it is cleared', async () => {
    const item = reactive({ display: 'Contact', localizations: { fr: { display: 'Coordonnées' } } });

    const { wrapper } = mountFields(item);

    await wrapper.find('input').setValue('');

    expect(item.localizations).toBeNull();
});

test('blank values are left out of the localizations of a site', () => {
    expect(withSiteLocalizations({ de: { display: 'Kontakt' } }, 'fr', {
        display: 'Coordonnées',
        instructions: '',
        placeholder: null,
        options: [],
        other: {},
    })).toEqual({ de: { display: 'Kontakt' }, fr: { display: 'Coordonnées' } });
});

test('a site without any values is removed', () => {
    expect(withSiteLocalizations({ de: { display: 'Kontakt' }, fr: { display: 'Nom' } }, 'fr', {})).toEqual({ de: { display: 'Kontakt' } });
    expect(withSiteLocalizations({ fr: { display: 'Nom' } }, 'fr', {})).toBeNull();
    expect(withLocalization(null, 'fr', 'display', '')).toBeNull();
});

test('a single key is set without touching the others', () => {
    expect(withLocalization({ fr: { display: 'Nom' } }, 'fr', 'instructions', 'Aide'))
        .toEqual({ fr: { display: 'Nom', instructions: 'Aide' } });
});
