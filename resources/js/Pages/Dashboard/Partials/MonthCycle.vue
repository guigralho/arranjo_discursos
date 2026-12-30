<script setup>
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import { CheckIcon } from "@heroicons/vue/16/solid";
import { capitalize, monthLabel } from "@/composables/useDates";

/**
 * Next month's checklist: each step of the cycle with its count, then what needs a nudge.
 */
const props = defineProps({
    /** From MonthCycleService::summary. */
    cycle: { type: Object, required: true },
});

const title = computed(() => `Ciclo de ${capitalize(monthLabel(props.cycle.month))}`);
const doneCount = computed(() => props.cycle.steps.filter((step) => step.done).length);
/** The first step not done yet is where attention goes. */
const currentKey = computed(() => props.cycle.steps.find((step) => !step.done)?.key ?? null);

const MAX_SPEAKERS = 4;
const shownSpeakers = computed(() => props.cycle.incomplete_speakers.slice(0, MAX_SPEAKERS));
const hiddenSpeakers = computed(() => props.cycle.incomplete_speakers.length - shownSpeakers.value.length);
</script>

<template>
    <section aria-labelledby="cycle-title">
        <div class="mb-3 flex items-baseline justify-between gap-3">
            <h2 id="cycle-title" class="text-base font-semibold text-stone-900 dark:text-stone-100">{{ title }}</h2>
            <span class="text-sm tabular-nums text-stone-500 dark:text-stone-400">{{ doneCount }}/{{ cycle.steps.length }}</span>
        </div>

        <ol class="space-y-0.5">
            <li v-for="step in cycle.steps" :key="step.key" class="flex items-start gap-2.5 py-1 text-sm">
                <span
                    v-if="step.done"
                    aria-hidden="true"
                    class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-pine-600 text-white dark:bg-pine-500 dark:text-pine-950"
                >
                    <CheckIcon class="h-3 w-3" />
                </span>
                <span
                    v-else
                    :class="step.key === currentKey ? 'border-clay-500 dark:border-clay-400' : 'border-stone-300 dark:border-stone-600'"
                    aria-hidden="true"
                    class="mt-0.5 block h-4 w-4 shrink-0 rounded-full border-2"
                />
                <span
                    :class="[
                        step.done ? 'text-stone-600 dark:text-stone-400' : 'text-stone-900 dark:text-stone-100',
                        step.key === currentKey ? 'font-medium' : '',
                    ]"
                    class="min-w-0 flex-1"
                >
                    <span class="sr-only">{{ step.done ? "Feito:" : "Pendente:" }}</span>
                    {{ step.label }}
                </span>
                <span v-if="step.detail" class="shrink-0 truncate text-xs tabular-nums text-stone-500 dark:text-stone-400">
                    {{ step.detail }}
                </span>
            </li>
        </ol>

        <Link
            v-if="cycle.schedule"
            :href="route('schedules.show', cycle.schedule.id)"
            class="mt-2 inline-block text-sm font-medium text-pine-800 hover:underline dark:text-pine-300"
        >
            Abrir arranjo de {{ cycle.schedule.congregation }}
        </Link>

        <div v-if="cycle.waiting.length" class="mt-5">
            <h3 class="text-xs font-semibold text-clay-800 dark:text-clay-300">Aguardando resposta há mais de 3 dias</h3>
            <ul class="mt-1.5 space-y-1 text-sm">
                <li v-for="row in cycle.waiting" :key="row.id">
                    <Link
                        :href="`${route('schedules.show', row.schedule_id)}#enviar`"
                        class="flex justify-between gap-3 rounded px-1 py-0.5 -mx-1 hover:bg-stone-100 dark:hover:bg-stone-800"
                    >
                        <span class="min-w-0 truncate text-stone-900 dark:text-stone-100">{{ row.speaker }}</span>
                        <span class="shrink-0 text-xs tabular-nums text-stone-500 dark:text-stone-400">
                            {{ row.date.slice(0, 5) }} · convidado {{ row.invited_at }}
                        </span>
                    </Link>
                </li>
            </ul>
        </div>

        <div v-if="cycle.incomplete_speakers.length" class="mt-5">
            <h3 class="text-xs font-semibold text-stone-700 dark:text-stone-300">Cadastro pendente</h3>
            <ul class="mt-1.5 space-y-1 text-sm">
                <li v-for="speaker in shownSpeakers" :key="speaker.id">
                    <Link
                        :href="route('speakers.edit', speaker.id)"
                        class="flex justify-between gap-3 rounded px-1 py-0.5 -mx-1 hover:bg-stone-100 dark:hover:bg-stone-800"
                    >
                        <span class="min-w-0 truncate text-stone-900 dark:text-stone-100">{{ speaker.name }}</span>
                        <span class="shrink-0 text-xs text-stone-500 dark:text-stone-400">sem {{ speaker.missing.join(" e ") }}</span>
                    </Link>
                </li>
            </ul>
            <Link
                v-if="hiddenSpeakers > 0"
                :href="route('speakers.index')"
                class="mt-1 inline-block text-xs font-medium text-pine-800 hover:underline dark:text-pine-300"
            >
                e mais {{ hiddenSpeakers }}
            </Link>
        </div>
    </section>
</template>
