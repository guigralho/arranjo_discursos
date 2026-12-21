<script setup>
import { computed } from "vue";
import { CalendarIcon, PauseCircleIcon } from "@heroicons/vue/16/solid";
import { parseDate, startOfToday } from "@/composables/useDates";

/**
 * Why a speaker is out of the next offer: already designated for a coming date, or paused.
 */
const props = defineProps({
    nextDesignationAt: { type: String, default: null },
    pausedUntil: { type: String, default: null },
});

const shortDate = (value) => {
    const date = parseDate(value);
    return date ? `${String(date.getDate()).padStart(2, "0")}/${String(date.getMonth() + 1).padStart(2, "0")}` : "";
};

const isPaused = computed(() => {
    const until = parseDate(props.pausedUntil);
    return !!until && until >= startOfToday();
});
</script>

<template>
    <span v-if="nextDesignationAt || isPaused" class="inline-flex flex-wrap gap-1.5">
        <span
            v-if="nextDesignationAt"
            class="inline-flex items-center gap-1 rounded bg-stone-100 px-1.5 py-0.5 text-xs font-medium text-stone-700 ring-1 ring-inset ring-stone-200 dark:bg-stone-800 dark:text-stone-200 dark:ring-stone-700"
        >
            <CalendarIcon aria-hidden="true" class="h-3.5 w-3.5 text-stone-500 dark:text-stone-400" />
            Escalado <span class="tabular-nums">{{ shortDate(nextDesignationAt) }}</span>
        </span>
        <span
            v-if="isPaused"
            class="inline-flex items-center gap-1 rounded bg-stone-100 px-1.5 py-0.5 text-xs font-medium text-stone-700 ring-1 ring-inset ring-stone-200 dark:bg-stone-800 dark:text-stone-200 dark:ring-stone-700"
        >
            <PauseCircleIcon aria-hidden="true" class="h-3.5 w-3.5 text-stone-500 dark:text-stone-400" />
            Pausado até <span class="tabular-nums">{{ shortDate(pausedUntil) }}</span>
        </span>
    </span>
</template>
