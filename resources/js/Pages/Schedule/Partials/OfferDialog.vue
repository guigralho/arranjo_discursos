<script setup>
import { computed, ref, watch } from "vue";
import axios from "axios";
import {
    ArrowDownTrayIcon,
    ArrowPathIcon,
    ChatBubbleLeftEllipsisIcon,
    DocumentArrowDownIcon,
    ShareIcon,
} from "@heroicons/vue/20/solid";
import Dialog from "@/Components/Ui/Dialog.vue";
import Button from "@/Components/Ui/Button.vue";
import { formatDate, monthLabel } from "@/composables/useDates";
import { offerMessage, whatsappUrl } from "@/composables/useWhatsapp";

/**
 * Builds the monthly offer to the partner congregation: the N speakers longest without a talk
 * (N = our send dates), swappable one by one, sent as a spreadsheet, a PDF and a WhatsApp text
 * with a reply template. Receive dates marked as an invitation need no speaker from the partner and are left out.
 */
const props = defineProps({
    show: { type: Boolean, default: false },
    schedule: { type: Object, required: true },
    offeredSpeakerIds: { type: Array, default: () => [] },
    /** The receive tab has unsaved changes, so invitations marked there are not in the offer yet. */
    receiveIsDirty: { type: Boolean, default: false },
});

const emit = defineEmits(["close", "recorded", "fill"]);

const status = ref("idle");
const slots = ref(0);
const candidates = ref([]);
const selectedIds = ref([]);
const shareError = ref(null);
const isSharing = ref(false);

const candidateById = computed(() => new Map(candidates.value.map((candidate) => [candidate.id, candidate])));
const selected = computed(() => selectedIds.value.map((id) => candidateById.value.get(id)).filter(Boolean));
const assignedSpeakerIds = computed(() => (props.schedule.to_send ?? []).map((row) => row.speaker_id).filter(Boolean));

/** Previous offer first, otherwise speakers already placed in this arrangement, then the queue. */
const initialSelection = () => {
    const preferred = props.offeredSpeakerIds.length ? props.offeredSpeakerIds : assignedSpeakerIds.value;
    const selection = [...new Set(preferred)].filter((id) => candidateById.value.has(id));
    for (const candidate of candidates.value) {
        if (selection.length >= slots.value) {
            break;
        }
        if (!selection.includes(candidate.id)) {
            selection.push(candidate.id);
        }
    }
    return selection.slice(0, slots.value);
};

const load = async () => {
    status.value = "loading";
    try {
        const { data } = await axios.get(route("schedules.offer.show", props.schedule.id));
        slots.value = data.slots;
        candidates.value = data.candidates;
        selectedIds.value = initialSelection();
        status.value = "ready";
    } catch (error) {
        status.value = "failed";
    }
};

watch(
    () => props.show,
    (isOpen) => {
        shareError.value = null;
        if (isOpen && status.value !== "ready") {
            load();
        }
    }
);

/** Replace one speaker with the next one in the queue who is not in the offer yet. */
const nextAvailable = (index) => {
    const start = candidates.value.findIndex((candidate) => candidate.id === selectedIds.value[index]);
    for (let step = 1; step < candidates.value.length; step++) {
        const candidate = candidates.value[(start + step) % candidates.value.length];
        if (!selectedIds.value.includes(candidate.id)) {
            return candidate;
        }
    }
    return null;
};

const swap = (index) => {
    const replacement = nextAvailable(index);
    if (replacement) {
        selectedIds.value.splice(index, 1, replacement.id);
    }
};

const lastSpeechLabel = (candidate) =>
    candidate.last_speech_at ? `Último discurso em ${formatDate(candidate.last_speech_at)}` : "Nunca discursou";

const speechesLabel = (candidate) =>
    candidate.speeches_count === 1 ? "1 tema preparado" : `${candidate.speeches_count} temas preparados`;

/* ---------- Outputs ---------- */
const query = computed(() => ({ schedule: props.schedule.id, ids: selectedIds.value }));
/** Same spreadsheet as "Baixar temas" on the speakers list, in the order of the offer. */
const excelUrl = computed(() => route("speakers.download-speeches", { ids: selectedIds.value }));
const pdfUrl = computed(() => route("schedules.offer.pdf", query.value));
const fileName = computed(() => `pedido-${String(props.schedule.month_year ?? "").replace("/", "-")}.pdf`);

const whatsappHref = computed(() =>
    whatsappUrl(
        props.schedule.phone,
        offerMessage({
            contactName: props.schedule.contact,
            monthText: monthLabel(props.schedule.month_year),
            speakerNames: selected.value.map((candidate) => candidate.name),
            ourDates: (props.schedule.to_receive ?? []).filter((row) => !row.is_guest).map((row) => row.date),
        })
    )
);

const canShareFiles = typeof navigator !== "undefined" && typeof navigator.canShare === "function";

/** Remember that the offer went out; it never blocks the download or the WhatsApp tab. */
const record = async () => {
    try {
        const { data } = await axios.post(route("schedules.offer.store", props.schedule.id), { ids: selectedIds.value });
        emit("recorded", data);
    } catch (error) {
        // The offer itself still went out; only the reminder in the arrangement is missing.
    }
};

const downloadBlob = (blob) => {
    const url = URL.createObjectURL(blob);
    const link = Object.assign(document.createElement("a"), { href: url, download: fileName.value });
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
};

const sharePdf = async () => {
    shareError.value = null;
    isSharing.value = true;
    record();
    try {
        const { data } = await axios.get(pdfUrl.value, { responseType: "blob" });
        const file = new File([data], fileName.value, { type: "application/pdf" });
        if (canShareFiles && navigator.canShare({ files: [file] })) {
            await navigator.share({ files: [file], title: `Pedido de discursos · ${monthLabel(props.schedule.month_year)}` });
        } else {
            downloadBlob(file);
        }
    } catch (error) {
        if (error?.name !== "AbortError") {
            shareError.value = "Não foi possível gerar o PDF. Tente de novo.";
        }
    } finally {
        isSharing.value = false;
    }
};

const fillSendTab = () => {
    emit("fill", [...selectedIds.value]);
    emit("close");
};

const title = computed(() => `Pedido a ${props.schedule.contact || props.schedule.congregation}`);
</script>

<template>
    <Dialog :show="show" :title="title" max-width="max-w-2xl" @close="emit('close')">
        <div v-if="status === 'loading' || status === 'idle'" aria-busy="true" aria-label="Carregando oradores" class="space-y-2">
            <div v-for="row in 3" :key="row" class="h-14 animate-pulse rounded-md bg-stone-100 dark:bg-stone-800" />
        </div>

        <div v-else-if="status === 'failed'" class="flex flex-wrap items-center gap-3" role="alert">
            <p class="text-red-700 dark:text-red-400">Não foi possível carregar os oradores.</p>
            <Button size="sm" variant="secondary" @click="load">Tentar de novo</Button>
        </div>

        <p v-else-if="slots === 0">
            Este arranjo ainda não tem datas de envio. Defina o dia da reunião deles em <strong>Dados do arranjo</strong>.
        </p>

        <template v-else>
            <p>
                Os {{ slots }} oradores há mais tempo sem discursar, sem os pausados e os já escalados em outro arranjo.
                Troque quem não puder ir.
            </p>

            <ol class="mt-4 divide-y divide-stone-200 rounded-md border border-stone-200 dark:divide-stone-800 dark:border-stone-800">
                <li v-for="(candidate, index) in selected" :key="candidate.id" class="flex items-center gap-3 px-3 py-2.5 sm:px-4">
                    <span
                        aria-hidden="true"
                        class="flex h-6 w-6 shrink-0 items-center justify-center rounded bg-stone-100 text-xs font-medium tabular-nums text-stone-600 dark:bg-stone-800 dark:text-stone-300"
                        >{{ index + 1 }}</span
                    >
                    <div class="min-w-0 flex-1">
                        <p class="break-words font-medium text-stone-900 dark:text-stone-100">{{ candidate.name }}</p>
                        <p class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-stone-500 dark:text-stone-400">
                            <span class="tabular-nums">{{ lastSpeechLabel(candidate) }}</span>
                            <span v-if="candidate.speeches_count">{{ speechesLabel(candidate) }}</span>
                            <span v-else class="font-medium text-clay-700 dark:text-clay-300">Sem temas cadastrados</span>
                        </p>
                    </div>
                    <Button
                        :aria-label="`Trocar ${candidate.name} pelo próximo da fila`"
                        :disabled="!nextAvailable(index)"
                        size="sm"
                        variant="ghost"
                        @click="swap(index)"
                    >
                        <template #icon><ArrowPathIcon aria-hidden="true" class="h-4 w-4" /></template>
                        Trocar
                    </Button>
                </li>
            </ol>

            <p v-if="selected.length < slots" class="mt-2 text-xs font-medium text-clay-700 dark:text-clay-300">
                Só {{ selected.length }} {{ selected.length === 1 ? "orador está disponível" : "oradores estão disponíveis" }} para
                {{ slots }} datas.
            </p>
            <p v-if="receiveIsDirty" class="mt-3 text-xs font-medium text-clay-700 dark:text-clay-300">
                A aba Receber tem alterações não salvas. Salve-a para o pedido considerar as datas de convite.
            </p>
            <p v-if="shareError" class="mt-3 text-sm font-medium text-red-700 dark:text-red-400" role="alert">{{ shareError }}</p>
        </template>

        <template v-if="status === 'ready' && selected.length" #actions>
            <Button class="sm:mr-auto" variant="ghost" @click="fillSendTab">Preencher aba Enviar</Button>
            <Button :href="excelUrl" external variant="secondary" @click="record">
                <template #icon><ArrowDownTrayIcon aria-hidden="true" class="h-4 w-4" /></template>
                Excel
            </Button>
            <Button :loading="isSharing" loading-text="Gerando…" variant="secondary" @click="sharePdf">
                <template #icon>
                    <ShareIcon v-if="canShareFiles" aria-hidden="true" class="h-4 w-4" />
                    <DocumentArrowDownIcon v-else aria-hidden="true" class="h-4 w-4" />
                </template>
                {{ canShareFiles ? "Compartilhar PDF" : "Baixar PDF" }}
            </Button>
            <Button :href="whatsappHref" external rel="noopener" target="_blank" @click="record">
                <template #icon><ChatBubbleLeftEllipsisIcon aria-hidden="true" class="h-4 w-4" /></template>
                Enviar texto
            </Button>
        </template>
    </Dialog>
</template>
