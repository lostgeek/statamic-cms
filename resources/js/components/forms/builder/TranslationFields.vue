<script setup lang="ts">
import { Field, Input, Textarea } from '@ui';
import { injectBuilderContext } from '@/pages/forms/Builder.vue';
import { withLocalization } from '@/composables/forms/localizations';
import TranslationSiteSelector from './TranslationSiteSelector.vue';

const props = defineProps<{
    item: Record<string, any>,
    fields: Array<{ key: string, label: string, type?: 'input' | 'textarea', placeholder?: string }>,
}>();

const { dirty, translationSite } = injectBuilderContext();

const value = (key: string) => props.item.localizations?.[translationSite.value]?.[key] ?? '';

const update = (key: string, value: string) => {
    props.item.localizations = withLocalization(props.item.localizations, translationSite.value, key, value);
    dirty();
};
</script>

<template>
    <div class="space-y-6" data-translation-fields>
        <TranslationSiteSelector />

        <Field v-for="field in fields" :key="`${translationSite}-${field.key}`" :label="field.label">
            <Textarea
                v-if="field.type === 'textarea'"
                :model-value="value(field.key)"
                :placeholder="item[field.key] || field.placeholder"
                :rows="2"
                resize="vertical"
                @update:model-value="update(field.key, $event)"
            />
            <Input
                v-else
                :model-value="value(field.key)"
                :placeholder="item[field.key] || field.placeholder"
                @update:model-value="update(field.key, $event)"
            />
        </Field>
    </div>
</template>
