<script setup lang="ts">
import { ToggleGroup, ToggleItem } from '@ui';
import { injectBuilderContext } from '@/pages/forms/Builder.vue';

const { localizableSites, translationSite } = injectBuilderContext();
</script>

<template>
    <ToggleGroup v-if="localizableSites.length > 1" v-model="translationSite" size="xs" required>
        <ToggleItem v-for="site in localizableSites" :key="site.handle" :value="site.handle" :label="__(site.name)" />
    </ToggleGroup>
    <p v-else class="text-[13px] text-gray-600 dark:text-gray-400">{{ __(localizableSites[0].name) }}</p>
</template>
