<script setup lang="ts">
import { computed } from 'vue';
import {
    formatDateTimeWib,
    formatDateWib,
    formatTimeWib,
} from '@/composables/useFormatters';

const props = withDefaults(
    defineProps<{
        value: string;
        format?: 'time' | 'date' | 'datetime';
    }>(),
    {
        format: 'datetime',
    },
);

const formatted = computed(() => {
    if (props.format === 'time') {
        return formatTimeWib(props.value);
    }

    if (props.format === 'date') {
        return formatDateWib(props.value);
    }

    return formatDateTimeWib(props.value);
});
</script>

<template>
    <time :datetime="value" class="tabular-nums">{{ formatted }}</time>
</template>
