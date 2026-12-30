<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import { Head, router, useForm } from "@inertiajs/vue3";
import { Tab, TabGroup, TabList, TabPanel, TabPanels } from "@headlessui/vue";
import { ChatBubbleLeftEllipsisIcon, DocumentArrowDownIcon, PaperAirplaneIcon, TableCellsIcon } from "@heroicons/vue/20/solid";
import PageHeader from "@/Components/Ui/PageHeader.vue";
import Button from "@/Components/Ui/Button.vue";
import ActionMenu from "@/Components/Ui/ActionMenu.vue";
import ActionMenuItem from "@/Components/Ui/ActionMenuItem.vue";
import Form from "./Partials/Form.vue";
import WeekEditor from "./Partials/WeekEditor.vue";
import OfferDialog from "./Partials/OfferDialog.vue";
import { capitalize, formatDate, monthLabel } from "@/composables/useDates";
import { firstName, partnerSummaryMessage, whatsappUrl } from "@/composables/useWhatsapp";

const props = defineProps({
    name: String,
    schedule: Object,
    speeches: Array,
    speakers: Array,
    speechDates: { type: [Object, Array], default: () => ({}) },
});

const form = useForm({
    formatted_month: props.schedule.month_year,
    congregation: props.schedule.congregation,
    day: props.schedule.day ?? "",
    hour: props.schedule.hour,
    address: props.schedule.address,
    contact: props.schedule.contact,
    phone: props.schedule.phone,
});

const submit = () => {
    form.put(route("schedules.update", props.schedule.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => form.defaults(),
    });
};

/* ---------- Tabs (persisted in the URL hash) ---------- */
const tabs = [
    { key: "receber", label: "Receber", hint: "Quem vem até nós" },
    { key: "enviar", label: "Enviar", hint: "Quem vai até eles" },
    { key: "dados", label: "Dados do arranjo", hint: null },
];

const initialTab = Math.max(0, tabs.findIndex((tab) => `#${tab.key}` === window.location.hash));
const selectedTab = ref(initialTab);

const receiveEditor = ref(null);
const sendEditor = ref(null);

const editorForTab = (index) => [receiveEditor.value, sendEditor.value, null][index];
const tabIsDirty = (index) => (index === 2 ? form.isDirty : !!editorForTab(index)?.isDirty);
const hasUnsavedChanges = () => [0, 1, 2].some(tabIsDirty);

const confirmLeaving = () => window.confirm("Há alterações não salvas. Deseja sair mesmo assim?");

const changeTab = (index) => {
    if (index === selectedTab.value) {
        return;
    }
    if (tabIsDirty(selectedTab.value) && !confirmLeaving()) {
        return;
    }
    selectedTab.value = index;
    history.replaceState(history.state, "", `#${tabs[index].key}`);
};

const completion = (rows, speakerKey, emptyMeansNone = false) => {
    /** Send rows left empty mean nobody of ours goes that weekend: they are not pending. */
    const counted = (rows ?? []).filter((row) => !emptyMeansNone || row[speakerKey] || row.speech_id);
    const done = counted.filter(
        (row) => row.is_cancelled || (row[speakerKey] && row.speech_id && row.status !== "declined")
    ).length;
    return { total: counted.length, done };
};

const receiveCompletion = computed(() => completion(props.schedule.to_receive, "speaker"));
const sendCompletion = computed(() => completion(props.schedule.to_send, "speaker_id", true));
const counts = computed(() => [receiveCompletion.value, sendCompletion.value, null]);

/* ---------- Unsaved-changes guard ---------- */
let removeBeforeListener = null;

const onBeforeUnload = (event) => {
    if (hasUnsavedChanges()) {
        event.preventDefault();
        event.returnValue = "";
    }
};

onMounted(() => {
    window.addEventListener("beforeunload", onBeforeUnload);
    removeBeforeListener = router.on("before", (event) => {
        const visit = event.detail.visit;
        const isOwnSave = visit.method !== "get" || form.processing;
        if (!isOwnSave && hasUnsavedChanges() && !confirmLeaving()) {
            return false;
        }
    });
});

onUnmounted(() => {
    window.removeEventListener("beforeunload", onBeforeUnload);
    removeBeforeListener?.();
});

/* ---------- Offer to the partner congregation ---------- */
const showOffer = ref(false);
const offer = ref({
    sentAt: props.schedule.offer_sent_at,
    speakerIds: props.schedule.offered_speaker_ids ?? [],
});

const onOfferRecorded = (data) => {
    offer.value = { sentAt: data.offer_sent_at, speakerIds: data.offered_speaker_ids ?? [] };
};

const offerSentLabel = computed(() => {
    if (!offer.value.sentAt) {
        return "Pedido ainda não enviado";
    }
    const sentAt = new Date(offer.value.sentAt);
    const time = sentAt.toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" });
    return `Pedido enviado em ${formatDate(sentAt)} às ${time}`;
});

const fillSendTab = (speakerIds) => sendEditor.value?.fillEmptySpeakers(speakerIds);

/* ---------- Summary for the partner (saved data) ---------- */
const contactFirstName = computed(() => firstName(props.schedule.contact) || "o contato");

const summaryLink = (withPhones) => {
    const speakerById = Object.fromEntries((props.speakers ?? []).map((speaker) => [speaker.id, speaker]));
    const speechById = Object.fromEntries((props.speeches ?? []).map((speech) => [speech.id, speech]));
    const ours = (props.schedule.to_send ?? []).map((row) => {
        const speaker = row.status === "declined" ? null : speakerById[row.speaker_id];
        return { date: row.date, speakerName: speaker?.name, phone: speaker?.phone, speech: speaker ? speechById[row.speech_id] : null };
    });
    const theirs = (props.schedule.to_receive ?? [])
        .filter((row) => !row.is_guest && !row.is_cancelled && !row.speaker_id)
        .map((row) => ({ date: row.date, speakerName: row.speaker, speech: speechById[row.speech_id] }));
    return whatsappUrl(
        props.schedule.phone,
        partnerSummaryMessage({
            contactName: props.schedule.contact,
            monthText: monthLabel(props.schedule.month_year),
            ours,
            theirs,
            withPhones,
        })
    );
};

const monthTitle = computed(() => capitalize(monthLabel(props.schedule.month_year)));
const meetingLabel = computed(() => [props.schedule.day, props.schedule.hour].filter(Boolean).join(" · "));
</script>

<template>
    <Head :title="`${schedule.congregation} · ${schedule.translated_month}`" />

    <PageHeader :back-href="route('schedules.index')" :eyebrow="monthTitle" :title="schedule.congregation" back-label="Arranjos">
        <template #meta>
            <span v-if="meetingLabel">Reunião deles: {{ meetingLabel }}</span>
            <span v-if="schedule.address" class="break-words">{{ schedule.address }}</span>
        </template>
        <template #actions>
            <Button :href="route('download-pdf', schedule.id)" external variant="primary">
                <template #icon><DocumentArrowDownIcon aria-hidden="true" class="h-4 w-4" /></template>
                Gerar quadro
            </Button>
            <ActionMenu label="Exportar">
                <ActionMenuItem :href="route('download-csv', schedule.id)" :icon="TableCellsIcon" external>
                    Arranjo completo (CSV)
                </ActionMenuItem>
                <ActionMenuItem :href="route('download-receive-speakers-csv', schedule.id)" :icon="TableCellsIcon" external>
                    Oradores que recebemos (CSV)
                </ActionMenuItem>
                <ActionMenuItem :href="summaryLink(false)" :icon="ChatBubbleLeftEllipsisIcon" external new-tab>
                    Resumo para {{ contactFirstName }}
                </ActionMenuItem>
                <ActionMenuItem :href="summaryLink(true)" :icon="ChatBubbleLeftEllipsisIcon" external new-tab>
                    Resumo com telefones
                </ActionMenuItem>
            </ActionMenu>
        </template>
    </PageHeader>

    <TabGroup :selected-index="selectedTab" manual @change="changeTab">
        <TabList
            class="-mx-4 mb-6 flex gap-1 overflow-x-auto overflow-y-hidden border-b border-stone-200 px-4 dark:border-stone-800 sm:mx-0 sm:px-0"
        >
            <Tab v-for="(tab, index) in tabs" :key="tab.key" v-slot="{ selected }" as="template">
                <button
                    :class="
                        selected
                            ? 'border-pine-700 text-stone-900 dark:border-pine-400 dark:text-stone-50'
                            : 'border-transparent text-stone-500 hover:text-stone-800 dark:text-stone-400 dark:hover:text-stone-200'
                    "
                    class="-mb-px flex shrink-0 items-center gap-2 whitespace-nowrap border-b-2 px-3 py-3 text-sm font-medium transition-colors"
                    type="button"
                >
                    {{ tab.label }}
                    <span
                        v-if="counts[index]"
                        :class="
                            counts[index].total > 0 && counts[index].done === counts[index].total
                                ? 'bg-pine-100 text-pine-800 dark:bg-pine-900 dark:text-pine-200'
                                : 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300'
                        "
                        class="rounded px-1.5 py-0.5 text-xs tabular-nums"
                        >{{ counts[index].done }}/{{ counts[index].total }}</span
                    >
                    <span v-if="tabIsDirty(index)" class="h-1.5 w-1.5 rounded-full bg-clay-500" title="Alterações não salvas">
                        <span class="sr-only">(alterações não salvas)</span>
                    </span>
                </button>
            </Tab>
        </TabList>

        <TabPanels>
            <TabPanel :unmount="false" class="focus:outline-none">
                <p class="mb-4 text-sm text-stone-600 dark:text-stone-400">
                    Oradores visitantes que vêm às nossas reuniões, vindos de {{ schedule.congregation }}.
                </p>
                <WeekEditor
                    ref="receiveEditor"
                    :dates="schedule.to_receive"
                    :save-route="route('schedules.save-receive', schedule.id)"
                    :schedule="schedule"
                    :speakers="speakers"
                    :speech-dates="Array.isArray(speechDates) ? {} : speechDates"
                    :speeches="speeches"
                    variant="receive"
                />
            </TabPanel>
            <TabPanel :unmount="false" class="focus:outline-none">
                <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
                    <p class="text-sm text-stone-600 dark:text-stone-400">
                        Nossos oradores que vão à reunião de {{ schedule.congregation }}. Ao escolher o orador, os temas que ele preparou aparecem primeiro.
                    </p>
                    <div class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-1.5">
                        <Button size="sm" variant="secondary" @click="showOffer = true">
                            <template #icon><PaperAirplaneIcon aria-hidden="true" class="h-4 w-4 text-clay-600 dark:text-clay-400" /></template>
                            Montar pedido
                        </Button>
                        <span class="text-xs text-stone-500 dark:text-stone-400">{{ offerSentLabel }}</span>
                    </div>
                </div>
                <WeekEditor
                    ref="sendEditor"
                    :dates="schedule.to_send"
                    :save-route="route('schedules.save-send', schedule.id)"
                    :schedule="schedule"
                    :speakers="speakers"
                    :speeches="speeches"
                    variant="send"
                    @edit-details="changeTab(2)"
                />
                <OfferDialog
                    :offered-speaker-ids="offer.speakerIds"
                    :receive-is-dirty="tabIsDirty(0)"
                    :schedule="schedule"
                    :show="showOffer"
                    @close="showOffer = false"
                    @fill="fillSendTab"
                    @recorded="onOfferRecorded"
                />
            </TabPanel>
            <TabPanel :unmount="false" class="focus:outline-none">
                <Form :form="form" :submit="submit" submit-label="Salvar dados" />
                <p class="mt-8 max-w-3xl text-xs text-stone-500 dark:text-stone-400">
                    Criado em {{ schedule.created_at }}<template v-if="schedule.user_created"> por {{ schedule.user_created.name }}</template>.
                    <template v-if="schedule.user_updated">
                        Atualizado em {{ schedule.updated_at }} por {{ schedule.user_updated.name }}.
                    </template>
                </p>
            </TabPanel>
        </TabPanels>
    </TabGroup>
</template>
