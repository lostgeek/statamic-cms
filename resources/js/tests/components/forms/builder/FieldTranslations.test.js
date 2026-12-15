import { mount, flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import { nextTick, reactive, ref } from 'vue';
import axios from 'axios';
import FieldTranslations from '@/components/forms/builder/FieldTranslations.vue';

vi.mock('axios');
vi.mock('@ui', async (importOriginal) => {
    const passthrough = { template: '<div><slot /></div>' };
    return { ...(await importOriginal()), PublishContainer: passthrough, PublishFieldsProvider: passthrough, PublishFields: passthrough };
});
vi.mock('@/util/debounce', () => ({ default: (fn) => Object.assign(fn, { cancel: () => {} }) }));

const context = {};
vi.mock('@/pages/forms/Builder.vue', () => ({ injectBuilderContext: () => context }));

globalThis.__ = (key) => key;
globalThis.cp_url = (url) => url;
globalThis.Statamic = { $toast: { error: vi.fn() } };

let wrapper;
let beforeSave;

const blueprint = () => ({
    tabs: [{ sections: [{ fields: [{ handle: 'display', type: 'text' }, { handle: 'options', type: 'array' }] }] }],
});

beforeEach(() => {
    beforeSave = [];

    axios.post.mockImplementation((url, payload) => Promise.resolve(url.endsWith('/edit')
        ? { data: { blueprint: blueprint(), values: { display: null, options: null, ...payload.values }, meta: {} } }
        : { data: { values: Object.fromEntries(Object.entries(payload.values).filter(([, value]) => value)) } }));
});

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    vi.clearAllMocks();
});

function setup(field, { active = true, site = 'fr' } = {}) {
    const translationSite = ref(site);
    const dirty = vi.fn();

    Object.assign(context, {
        dirty,
        form: { handle: 'contact' },
        localizableSites: [{ handle: 'fr', name: 'French' }, { handle: 'de', name: 'German' }],
        onBeforeSave: (callback) => {
            beforeSave.push(callback);
            return () => beforeSave.splice(beforeSave.indexOf(callback), 1);
        },
        translationSite,
    });

    wrapper = mount(FieldTranslations, { props: { field, active } });

    return { dirty, translationSite };
}

const field = (config = {}) => reactive({
    _id: 'field-id',
    fieldtype: 'dropdown',
    config: { type: 'dropdown', display: 'Color', ...config },
});

test('it loads the localizations of the selected site', async () => {
    setup(field({ localizations: { fr: { display: 'Couleur' }, de: { display: 'Farbe' } } }));
    await flushPromises();

    expect(axios.post).toHaveBeenCalledExactlyOnceWith('forms/contact/builder/fields/edit', {
        type: 'dropdown',
        localizations: true,
        values: { display: 'Couleur' },
    });
});

test('it does not load until it is active', async () => {
    setup(field(), { active: false });
    await flushPromises();

    expect(axios.post).not.toHaveBeenCalled();

    await wrapper.setProps({ active: true });
    await flushPromises();

    expect(axios.post).toHaveBeenCalledTimes(1);
});

test('it loads again when the site changes', async () => {
    const { translationSite } = setup(field({ localizations: { de: { display: 'Farbe' } } }));
    await flushPromises();

    translationSite.value = 'de';
    await flushPromises();

    expect(axios.post).toHaveBeenLastCalledWith('forms/contact/builder/fields/edit', {
        type: 'dropdown',
        localizations: true,
        values: { display: 'Farbe' },
    });
});

test('it uses the default values as placeholders', async () => {
    setup(field());
    await flushPromises();

    const fields = wrapper.vm.blueprint.tabs[0].sections[0].fields;

    expect(fields[0].placeholder).toBe('Color');
    expect(fields[1].placeholder).toBeUndefined();
});

test('it emits the processed values of the site when they change', async () => {
    const target = field();
    const { dirty } = setup(target);
    await flushPromises();

    expect(dirty).not.toHaveBeenCalled();

    wrapper.vm.values.display = 'Couleur';
    await nextTick();
    await flushPromises();

    expect(dirty).toHaveBeenCalled();
    expect(axios.post).toHaveBeenLastCalledWith('forms/contact/builder/fields/update', {
        type: 'dropdown',
        localizations: true,
        values: { display: 'Couleur', options: null },
    });
    expect(wrapper.emitted('updated')).toEqual([[target, 'fr', { display: 'Couleur' }]]);
});

test('it waits for updates before the form is saved', async () => {
    setup(field());
    await flushPromises();

    let resolveUpdate;
    axios.post.mockImplementation(() => new Promise((resolve) => (resolveUpdate = resolve)));

    wrapper.vm.values.display = 'Couleur';
    await nextTick();

    let flushed = false;
    const flushing = Promise.all(beforeSave.map((callback) => callback())).then(() => (flushed = true));

    await flushPromises();
    expect(flushed).toBe(false);

    resolveUpdate({ data: { values: { display: 'Couleur' } } });
    await flushing;

    expect(wrapper.emitted('updated')).toHaveLength(1);
});
