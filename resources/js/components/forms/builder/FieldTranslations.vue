<script setup lang="ts">
import { Icon, PublishContainer, PublishFields, PublishFieldsProvider } from '@ui';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import { injectBuilderContext } from '@/pages/forms/Builder.vue';
import debounce from '@/util/debounce';
import TranslationSiteSelector from './TranslationSiteSelector.vue';

const props = defineProps<{
    field: Record<string, any>,
    active: boolean,
}>();

const emit = defineEmits<{
    updated: [field: Record<string, any>, site: string, values: Record<string, any>],
}>();

const { dirty, form, onBeforeSave, translationSite } = injectBuilderContext();

const loading = ref(true);
const blueprint = ref(null);
const values = ref(null);
const meta = ref(null);

let editing: { field: Record<string, any>, site: string } | null = null;
let skipNextUpdate = false;
let pendingUpdate: { field: Record<string, any>, site: string, values: Record<string, any> } | null = null;
let updateCount = 0;
const latestUpdates = new Map<string, number>();
const updatesInFlight = new Set<Promise<void>>();

const clone = (value) => JSON.parse(JSON.stringify(value ?? null));

// The default site's values are what a site falls back to, so they're shown as placeholders.
const withPlaceholders = (blueprint, config) => {
    blueprint.tabs[0].sections[0].fields.forEach((field) => {
        field.localizable = true;

        if (typeof config[field.handle] === 'string') field.placeholder = config[field.handle];
    });

    return blueprint;
};

const load = () => {
    flushUpdates();

    const field = props.field;
    const site = translationSite.value;

    editing = null;
    loading.value = true;

    axios
        .post(cp_url(`forms/${form.handle}/builder/fields/edit`), {
            type: field.fieldtype,
            localizations: true,
            values: field.config.localizations?.[site] ?? {},
        })
        .then((response) => {
            if (props.field !== field || translationSite.value !== site) return;

            blueprint.value = withPlaceholders(response.data.blueprint, field.config);
            meta.value = response.data.meta;
            skipNextUpdate = true;
            values.value = response.data.values;
            editing = { field, site };
            loading.value = false;
        })
        .catch((e) => Statamic.$toast.error(e.response?.data?.message || __('Something went wrong')));
};

const sendPendingUpdate = () => {
    if (!pendingUpdate) return;

    const { field, site, values: payload } = pendingUpdate;
    const key = `${field._id}.${site}`;
    const id = ++updateCount;
    pendingUpdate = null;
    latestUpdates.set(key, id);

    const request = axios
        .post(cp_url(`forms/${form.handle}/builder/fields/update`), {
            type: field.fieldtype,
            localizations: true,
            values: payload,
        })
        .then((response) => {
            if (latestUpdates.get(key) !== id) return;

            emit('updated', field, site, response.data.values);
        })
        .catch(() => {})
        .finally(() => updatesInFlight.delete(request));

    updatesInFlight.add(request);
};

const update = debounce(sendPendingUpdate, 500);

const flushUpdates = () => {
    update.cancel();
    sendPendingUpdate();
};

const flush = async () => {
    flushUpdates();
    await Promise.allSettled([...updatesInFlight]);
};

watch(values, () => {
    if (skipNextUpdate) {
        skipNextUpdate = false;
        return;
    }

    if (!editing) return;

    dirty();

    pendingUpdate = { ...editing, values: clone(values.value) };
    update();
}, { deep: true });

watch([() => props.field, translationSite, () => props.active], () => {
    if (props.active) load();
});

let removeBeforeSave = null;

onMounted(() => {
    removeBeforeSave = onBeforeSave(flush);

    if (props.active) load();
});

onBeforeUnmount(() => {
    removeBeforeSave?.();
    flushUpdates();

    if (updatesInFlight.size === 0) return;

    const settled = Promise.allSettled([...updatesInFlight]);
    const removeUntilSettled = onBeforeSave(() => settled);
    settled.then(() => removeUntilSettled());
});
</script>

<template>
    <div class="space-y-6" data-field-translations>
        <TranslationSiteSelector />

        <div v-if="loading" class="flex justify-center py-6">
            <Icon name="loading" />
        </div>

        <PublishContainer
            v-else
            :key="`${field._id}-${translationSite}`"
            :blueprint
            :meta
            v-model="values"
            :track-dirty-state="false"
        >
            <PublishFieldsProvider :fields="blueprint.tabs[0].sections[0].fields">
                <PublishFields />
            </PublishFieldsProvider>
        </PublishContainer>
    </div>
</template>
