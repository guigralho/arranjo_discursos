<script setup>
import { computed } from "vue";
import { router } from "@inertiajs/vue3";
import { CheckIcon, ClockIcon, PaperAirplaneIcon, XMarkIcon } from "@heroicons/vue/16/solid";
import ActionMenu from "@/Components/Ui/ActionMenu.vue";
import ActionMenuItem from "@/Components/Ui/ActionMenuItem.vue";
import { formatDate } from "@/composables/useDates";

/**
 * Where the invitation of one of our speakers stands, and the menu to note the answer by hand
 * (the speaker can also answer through the link in the WhatsApp message).
 */
const props = defineProps({
    /** The saved send row: id, status, invited_at, responded_at. */
    row: { type: Object, required: true },
    speakerName: { type: String, default: "orador" },
});

const STATUSES = {
    pending: { label: "Pendente", icon: ClockIcon, tone: "bg-stone-100 text-stone-700 dark:bg-stone-800 dark:text-stone-300" },
    invited: { label: "Convidado", icon: PaperAirplaneIcon, tone: "bg-clay-50 text-clay-800 dark:bg-clay-950 dark:text-clay-200" },
    confirmed: { label: "Confirmou", icon: CheckIcon, tone: "bg-pine-50 text-pine-800 dark:bg-pine-950 dark:text-pine-200" },
    declined: { label: "Recusou", icon: XMarkIcon, tone: "bg-red-50 text-red-800 dark:bg-red-950/60 dark:text-red-200" },
};

const current = computed(() => STATUSES[props.row.status] ?? STATUSES.pending);

const detail = computed(() => {
    if (props.row.status === "invited" && props.row.invited_at) {
        return `em ${formatDate(props.row.invited_at).slice(0, 5)}`;
    }
    if (["confirmed", "declined"].includes(props.row.status) && props.row.responded_at) {
        return `em ${formatDate(props.row.responded_at).slice(0, 5)}`;
    }
    return null;
});

const choices = computed(() =>
    [
        { status: "confirmed", label: "Confirmou" },
        { status: "declined", label: "Recusou" },
        { status: "invited", label: "Marcar como convidado" },
        { status: "pending", label: "Voltar para pendente" },
    ].filter((choice) => choice.status !== props.row.status)
);

const setStatus = (status) =>
    router.post(route("send-speakers.status", props.row.id), { status }, { preserveScroll: true, preserveState: true });
</script>

<template>
    <div class="flex items-center gap-2">
        <span
            :class="current.tone"
            class="inline-flex h-7 items-center gap-1 whitespace-nowrap rounded px-2 text-xs font-medium"
        >
            <component :is="current.icon" aria-hidden="true" class="h-3.5 w-3.5" />
            {{ current.label }}
            <span v-if="detail" class="font-normal tabular-nums opacity-80">{{ detail }}</span>
        </span>
        <ActionMenu :label="`Registrar resposta de ${speakerName}`" icon-only>
            <ActionMenuItem v-for="choice in choices" :key="choice.status" @select="setStatus(choice.status)">
                {{ choice.label }}
            </ActionMenuItem>
        </ActionMenu>
    </div>
</template>
