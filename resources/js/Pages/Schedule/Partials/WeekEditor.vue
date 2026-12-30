<script setup>
import { computed, reactive, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import axios from "axios";
import {
    CalendarDaysIcon,
    ChatBubbleLeftEllipsisIcon,
    CheckCircleIcon,
    ExclamationTriangleIcon,
} from "@heroicons/vue/20/solid";
import Button from "@/Components/Ui/Button.vue";
import Combobox from "@/Components/Ui/Combobox.vue";
import EmptyState from "@/Components/Ui/EmptyState.vue";
import Toggle from "@/Components/Ui/Toggle.vue";
import InvitationStatus from "./InvitationStatus.vue";
import { formatDate, parseDate, startOfToday, weekdayName } from "@/composables/useDates";
import { vDatepicker } from "@/composables/vDatepicker";
import { designationMessage, firstName, normalizePhone, substitutionMessage, whatsappUrl } from "@/composables/useWhatsapp";

/**
 * Editor for one direction of a monthly arrangement.
 * - receive: visiting speakers (free-text name) coming to our meetings, or one of our own speakers
 *   (speaker_id), so the talk counts in the rotation.
 * - send: our speakers (registered) going to the other congregation.
 * The payload posted is { weeks: [{ id, date: 'dd/mm/yyyy', speech, speaker, speaker_id, is_guest, repeat_confirmed }] };
 * the id lets the server update each row in place instead of recreating the month.
 * On receive, a theme given here (or already arranged) less than two years from the week is flagged, and a new or
 * changed choice needs "Repetir mesmo assim" before it can be saved.
 */
const props = defineProps({
    variant: {
        type: String,
        required: true,
        validator: (value) => ["receive", "send"].includes(value),
    },
    saveRoute: { type: String, required: true },
    dates: { type: Array, default: () => [] },
    speeches: { type: Array, default: () => [] },
    speakers: { type: Array, default: () => [] },
    schedule: { type: Object, required: true },
    /** Receive only: speech id => dates (yyyy-mm-dd) of the theme in other arrangements near this month. */
    speechDates: { type: Object, default: () => ({}) },
});

const emit = defineEmits(["edit-details"]);

const isSend = computed(() => props.variant === "send");

const form = useForm({ weeks: [] });

const fillWeeks = () => {
    form.weeks = props.dates.map((item) => ({
        id: item.id,
        date: item.date,
        speech: item.speech_id ?? "",
        speaker: isSend.value ? item.speaker_id ?? "" : item.speaker ?? "",
        ...(isSend.value
            ? {}
            : {
                  speaker_id: item.speaker_id ?? "",
                  is_ours: !!item.speaker_id,
                  is_cancelled: !!item.is_cancelled,
                  repeat_confirmed: false,
              }),
        is_guest: !!item.is_guest,
    }));
    form.defaults();
};

/*
 * Refill only when the saved rows really change: a failed save comes back with the same rows, and refilling then
 * would wipe what was typed (including the "Repetir mesmo assim" choices the error asks for).
 */
watch(() => JSON.stringify(props.dates), fillWeeks, { immediate: true });

const isSubmitting = ref(false);

const submit = () => {
    isSubmitting.value = true;
    form.post(props.saveRoute, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: fillWeeks,
        onFinish: () => (isSubmitting.value = false),
    });
};

const discard = () => {
    form.reset();
    form.clearErrors();
};

/* ---------- Talks prepared by each speaker (send only) ---------- */
const preparedBySpeaker = reactive({});
const loadingSpeaker = reactive({});
const failedSpeaker = reactive({});

const loadPreparedSpeeches = async (speakerId) => {
    if (!speakerId || preparedBySpeaker[speakerId] || loadingSpeaker[speakerId]) {
        return;
    }
    loadingSpeaker[speakerId] = true;
    failedSpeaker[speakerId] = false;
    try {
        const response = await axios.get(route("speakers.get-speeches", speakerId));
        preparedBySpeaker[speakerId] = response.data.map((speech) => speech.id);
    } catch (error) {
        failedSpeaker[speakerId] = true;
    } finally {
        loadingSpeaker[speakerId] = false;
    }
};

watch(
    () => (isSend.value ? form.weeks.map((week) => week.speaker) : []),
    (speakerIds) => speakerIds.forEach((id) => loadPreparedSpeeches(id)),
    { immediate: true }
);

const speakerById = computed(() => Object.fromEntries(props.speakers.map((speaker) => [speaker.id, speaker])));
const speechById = computed(() => Object.fromEntries(props.speeches.map((speech) => [speech.id, speech])));

/* ---------- Two-year rule (receive only) ---------- */
const REPEAT_WINDOW_YEARS = 2;

const shiftYears = (date, years) => new Date(date.getFullYear() + years, date.getMonth(), date.getDate());
const shortDate = (date) => formatDate(date).slice(0, 5);

const savedSpeechByRow = computed(() => Object.fromEntries(props.dates.map((item) => [item.id, item.speech_id ?? ""])));

/**
 * Why this theme clashes with the week: another week of this arrangement (only earlier ones when `earlierOnly`,
 * matching the server, which asks on the second one), or the nearest other date less than two years away.
 */
const clashFor = (speechId, index, { earlierOnly = false } = {}) => {
    const weekDate = parseDate(form.weeks[index]?.date);
    if (!speechId || !weekDate || form.weeks[index]?.is_cancelled) {
        return null;
    }
    const sameMonth = form.weeks.findIndex(
        (other, otherIndex) =>
            otherIndex !== index && (!earlierOnly || otherIndex < index) && !other.is_cancelled && other.speech == speechId
    );
    if (sameMonth !== -1) {
        return { kind: "month", date: parseDate(form.weeks[sameMonth].date) };
    }
    const from = shiftYears(weekDate, -REPEAT_WINDOW_YEARS);
    const until = shiftYears(weekDate, REPEAT_WINDOW_YEARS);
    const nearest = (props.speechDates[speechId] ?? [])
        .map(parseDate)
        .filter((date) => date > from && date < until)
        .sort((a, b) => Math.abs(a - weekDate) - Math.abs(b - weekDate))[0];
    if (!nearest) {
        return null;
    }
    return { kind: nearest <= startOfToday() ? "past" : "future", date: nearest };
};

const rowClash = (week, index) => (isSend.value || !week.speech ? null : clashFor(week.speech, index, { earlierOnly: true }));

const clashMessage = (clash) =>
    ({
        month: `Também escolhido em ${clash.date ? shortDate(clash.date) : "outra semana"} neste arranjo.`,
        past: `Feito aqui em ${formatDate(clash.date)} (menos de 2 anos).`,
        future: `Já agendado para ${formatDate(clash.date)} (menos de 2 anos).`,
    })[clash.kind];

/** A clash only needs confirming when the row is new or its theme changed since it was saved. */
const needsRepeatConfirmation = (week, index) =>
    !!rowClash(week, index) && (!week.id || savedSpeechByRow.value[week.id] != week.speech);

const setSpeech = (week, speechId) => {
    week.speech = speechId;
    if (!isSend.value) {
        week.repeat_confirmed = false;
    }
};

const receiveSpeechOptions = (index) => {
    const groups = { available: [], month: [], recent: [] };
    for (const speech of props.speeches) {
        const clash = clashFor(speech.id, index);
        if (!clash) {
            groups.available.push({ ...speech, group: "Disponíveis" });
        } else if (clash.kind === "month") {
            groups.month.push({ ...speech, group: "Já escolhido neste arranjo", hint: `em ${shortDate(clash.date)}` });
        } else {
            groups.recent.push({ ...speech, group: "Feito ou agendado há menos de 2 anos", hint: formatDate(clash.date) });
        }
    }
    return [...groups.available, ...groups.month, ...groups.recent];
};

const speechOptionsFor = (week, index) => {
    if (!isSend.value) {
        return receiveSpeechOptions(index);
    }
    if (!week.speaker || !preparedBySpeaker[week.speaker]) {
        return props.speeches;
    }
    const preparedIds = new Set(preparedBySpeaker[week.speaker]);
    const speakerName = firstName(speakerById.value[week.speaker]?.name);
    const prepared = props.speeches
        .filter((speech) => preparedIds.has(speech.id))
        .map((speech) => ({ ...speech, group: `Preparados por ${speakerName}` }));
    const others = props.speeches
        .filter((speech) => !preparedIds.has(speech.id))
        .map((speech) => ({ ...speech, group: "Todos os discursos" }));
    return [...prepared, ...others];
};

const preparedHint = (week) => {
    if (!isSend.value || !week.speaker) {
        return null;
    }
    if (loadingSpeaker[week.speaker]) {
        return "Carregando temas preparados…";
    }
    if (failedSpeaker[week.speaker]) {
        return "Não foi possível carregar os temas deste orador.";
    }
    const count = preparedBySpeaker[week.speaker]?.length;
    if (count === 0) {
        return "Este orador ainda não tem temas cadastrados.";
    }
    return null;
};

/* ---------- Row helpers ---------- */
/** A cancelled visit needs nothing else. */
/** Send only: not every weekend has one of our speakers going, so a row left empty means nobody goes that day. */
const isNoSend = (week) => isSend.value && !week.speaker && !week.speech;

const isComplete = (week) => {
    if (!isSend.value && week.is_cancelled) {
        return true;
    }
    return !!week.speaker && !!week.speech && !(isSend.value && needsSubstitute(week));
};

const rowState = (week) => {
    if (isNoSend(week)) {
        return { label: "Sem envio", tone: "text-stone-500 dark:text-stone-400" };
    }
    return isComplete(week)
        ? { label: "Completa", tone: "text-pine-700 dark:text-pine-400" }
        : { label: "A definir", tone: "text-clay-700 dark:text-clay-300" };
};
const noSendCount = computed(() => form.weeks.filter(isNoSend).length);
const countedWeeks = computed(() => form.weeks.length - noSendCount.value);
const completeCount = computed(() => form.weeks.filter(isComplete).length);

const weekdayFor = (week) => weekdayName(parseDate(week.date));

/** Send only: the saved row behind a form row, with its invitation status and response token. */
const savedRowById = computed(() => Object.fromEntries(props.dates.map((item) => [item.id, item])));
const savedRowFor = (week) => (week.id ? savedRowById.value[week.id] : null);

/** Invitations go out from saved rows only, so the message, the status and the response link agree. */
const canInvite = (week) => !form.isDirty && !!savedRowFor(week)?.speaker_id;

const whatsappLink = (week) => {
    const speaker = speakerById.value[week.speaker];
    const speech = speechById.value[week.speech];
    if (!speaker || !speech || !normalizePhone(speaker.phone)) {
        return null;
    }
    const token = savedRowFor(week)?.response_token;
    const message = designationMessage({
        speakerName: speaker.name,
        date: week.date,
        schedule: props.schedule,
        speech,
        responseUrl: token ? route("designations.show", token) : null,
    });
    return whatsappUrl(speaker.phone, message);
};

/* ---------- Replacing a speaker who declined (send only) ---------- */
const substitutes = reactive({});

const isDeclined = (week) => savedRowFor(week)?.status === "declined";
/** The declined speaker is still on the row: offer replacements. */
const needsSubstitute = (week) => isDeclined(week) && week.speaker == savedRowFor(week)?.speaker_id;
/** A replacement was picked (not saved yet): offer the notice to the partner. */
const replacedSpeaker = (week) =>
    isDeclined(week) && week.speaker && week.speaker != savedRowFor(week)?.speaker_id
        ? speakerById.value[savedRowFor(week).speaker_id]
        : null;

const loadSubstitutes = async (week) => {
    substitutes[week.id] = { status: "loading", candidates: [] };
    try {
        const { data } = await axios.get(route("send-speakers.substitutes", week.id));
        substitutes[week.id] = { status: "ready", candidates: data.candidates };
    } catch (error) {
        substitutes[week.id] = { status: "failed", candidates: [] };
    }
};

const pickSubstitute = (week, speakerId) => {
    week.speaker = speakerId;
};

const substitutionLink = (week) => {
    const oldSpeaker = replacedSpeaker(week);
    const newSpeaker = speakerById.value[week.speaker];
    if (!oldSpeaker || !newSpeaker) {
        return null;
    }
    const speech = speechById.value[week.speech];
    const message = substitutionMessage({
        contactName: props.schedule.contact,
        date: week.date,
        oldName: oldSpeaker.name,
        newName: newSpeaker.name,
        speech,
        keepsSpeech: !!speech && (preparedBySpeaker[week.speaker] ?? []).includes(speech.id),
    });
    return whatsappUrl(props.schedule.phone, message);
};

const markInvited = (week) =>
    router.post(route("send-speakers.invite", week.id), {}, { preserveScroll: true, preserveState: true });

const hasSpeakerWithoutPhone = (week) =>
    isSend.value && week.speaker && week.speech && !normalizePhone(speakerById.value[week.speaker]?.phone);

const idFor = (field, index) => `${props.variant}-${field}-${index}`;

const errorFor = (field, index) => form.errors[`weeks.${index}.${field}`];

/** Receive only: switching between a visiting speaker (typed) and one of ours (picked). */
const setOurs = (week, isOurs) => {
    week.is_ours = isOurs;
    if (!isOurs) {
        week.speaker_id = "";
    }
};

const pickOurSpeaker = (week, speakerId) => {
    week.speaker_id = speakerId;
    week.speaker = speakerById.value[speakerId]?.name ?? "";
};

const speakerErrorFor = (index) => errorFor("speaker", index) ?? errorFor("speaker_id", index);

const speechDescribedBy = (week, index) =>
    [
        preparedHint(week) && idFor("speech-hint", index),
        rowClash(week, index) && idFor("speech-clash", index),
        errorFor("speech", index) && idFor("speech-error", index),
    ]
        .filter(Boolean)
        .join(" ") || undefined;

/**
 * Send only: place the offered speakers, in order, in the rows that still have no speaker.
 * Rows already filled are kept; nothing is saved until the user saves. Returns how many rows changed.
 */
const fillEmptySpeakers = (speakerIds) => {
    const alreadyPlaced = new Set(form.weeks.map((week) => Number(week.speaker)).filter(Boolean));
    const pending = speakerIds.filter((id) => !alreadyPlaced.has(Number(id)));
    let filled = 0;
    form.weeks.forEach((week) => {
        if (!week.speaker && pending.length) {
            week.speaker = pending.shift();
            filled++;
        }
    });
    return filled;
};

defineExpose({
    isDirty: computed(() => form.isDirty),
    isSubmitting,
    fillEmptySpeakers,
});
</script>

<template>
    <div :style="{ '--extra-col': isSend ? '12.5rem' : '8.5rem' }">
        <EmptyState
            v-if="form.weeks.length === 0"
            :icon="CalendarDaysIcon"
            :description="
                isSend
                    ? 'As datas de envio são geradas a partir do dia da reunião da outra congregação.'
                    : 'As datas de recebimento são geradas a partir do dia de reunião definido no seu perfil.'
            "
            :title="isSend ? 'Sem datas para enviar' : 'Sem datas para receber'"
            class="rounded-lg border border-dashed border-stone-300 dark:border-stone-700"
        >
            <Button v-if="isSend" size="sm" variant="secondary" @click="emit('edit-details')">Definir dia da reunião</Button>
            <Button v-else :href="route('profile.edit')" size="sm" variant="secondary">Abrir meu perfil</Button>
        </EmptyState>

        <form v-else novalidate @submit.prevent="submit">
            <div
                class="overflow-visible rounded-lg border border-stone-200 bg-white dark:border-stone-800 dark:bg-stone-900"
            >
                <div
                    aria-hidden="true"
                    class="hidden grid-cols-[1.25rem_10.5rem_minmax(0,1fr)_minmax(0,1.5fr)_var(--extra-col)] gap-4 border-b border-stone-200 px-5 py-2.5 text-xs font-medium text-stone-500 dark:border-stone-800 dark:text-stone-400 lg:grid"
                >
                    <span />
                    <span>Data</span>
                    <span>{{ isSend ? "Nosso orador" : "Orador visitante" }}</span>
                    <span>Tema</span>
                    <span />
                </div>

                <ol class="divide-y divide-stone-200 dark:divide-stone-800">
                    <li
                        v-for="(week, index) in form.weeks"
                        :key="index"
                        class="grid gap-x-4 gap-y-3 px-4 py-4 sm:px-5 lg:grid-cols-[1.25rem_10.5rem_minmax(0,1fr)_minmax(0,1.5fr)_var(--extra-col)] lg:items-start"
                    >
                        <!-- Status -->
                        <div class="hidden pt-2.5 lg:block">
                            <span
                                v-if="isNoSend(week)"
                                aria-label="Sem envio"
                                class="mt-2 block h-0.5 w-4 rounded-full bg-stone-300 dark:bg-stone-600"
                                role="img"
                            />
                            <CheckCircleIcon
                                v-else-if="isComplete(week)"
                                aria-label="Completa"
                                class="h-5 w-5 text-pine-600 dark:text-pine-400"
                                role="img"
                            />
                            <span
                                v-else
                                aria-label="A definir"
                                class="mt-0.5 block h-4 w-4 rounded-full border-2 border-dashed border-clay-400 dark:border-clay-500"
                                role="img"
                            />
                        </div>

                        <!-- Date -->
                        <div>
                            <div class="mb-1.5 flex items-center justify-between lg:hidden">
                                <label :for="idFor('date', index)" class="text-sm font-medium text-stone-800 dark:text-stone-200">
                                    Data
                                </label>
                                <span :class="rowState(week).tone" class="text-xs font-medium">{{ rowState(week).label }}</span>
                            </div>
                            <input
                                :id="idFor('date', index)"
                                :aria-describedby="form.errors[`weeks.${index}.date`] ? idFor('date-error', index) : idFor('weekday', index)"
                                :aria-invalid="form.errors[`weeks.${index}.date`] ? 'true' : undefined"
                                aria-label="Data"
                                v-model="week.date"
                                v-datepicker="{ format: 'dd/mm/yyyy', language: 'pt' }"
                                autocomplete="off"
                                class="field h-10 tabular-nums"
                                inputmode="numeric"
                                placeholder="dd/mm/aaaa"
                                required
                                type="text"
                            />
                            <p :id="idFor('weekday', index)" class="mt-1 text-xs capitalize text-stone-500 dark:text-stone-400">
                                {{ weekdayFor(week) }}
                            </p>
                            <p
                                v-if="form.errors[`weeks.${index}.date`]"
                                :id="idFor('date-error', index)"
                                class="mt-1 text-xs font-medium text-red-700 dark:text-red-400"
                            >
                                {{ form.errors[`weeks.${index}.date`] }}
                            </p>
                        </div>

                        <!-- Speaker -->
                        <div class="min-w-0">
                            <label
                                :for="idFor('speaker', index)"
                                class="mb-1.5 block text-sm font-medium text-stone-800 dark:text-stone-200 lg:sr-only"
                            >
                                {{ isSend || week.is_ours ? "Nosso orador" : "Orador visitante" }}
                            </label>
                            <Combobox
                                v-if="isSend"
                                :id="idFor('speaker', index)"
                                v-model="week.speaker"
                                :described-by="speakerErrorFor(index) ? idFor('speaker-error', index) : undefined"
                                :invalid="!!speakerErrorFor(index)"
                                :options="speakers"
                                empty-value=""
                                placeholder="Escolher orador"
                            />
                            <Combobox
                                v-else-if="week.is_ours"
                                :id="idFor('speaker', index)"
                                :described-by="speakerErrorFor(index) ? idFor('speaker-error', index) : undefined"
                                :invalid="!!speakerErrorFor(index)"
                                :model-value="week.speaker_id"
                                :options="speakers"
                                empty-value=""
                                placeholder="Escolher nosso orador"
                                @update:model-value="pickOurSpeaker(week, $event)"
                            />
                            <input
                                v-else
                                :id="idFor('speaker', index)"
                                v-model="week.speaker"
                                :aria-describedby="speakerErrorFor(index) ? idFor('speaker-error', index) : undefined"
                                :aria-invalid="speakerErrorFor(index) ? 'true' : undefined"
                                autocomplete="off"
                                class="field h-10"
                                placeholder="Nome do orador"
                                type="text"
                            />
                            <p
                                v-if="speakerErrorFor(index)"
                                :id="idFor('speaker-error', index)"
                                class="mt-1 text-xs font-medium text-red-700 dark:text-red-400"
                            >
                                {{ speakerErrorFor(index) }}
                            </p>
                            <div v-if="!isSend" class="mt-2 flex flex-col gap-2">
                                <Toggle :model-value="week.is_ours" label="Orador da nossa congregação" @update:model-value="setOurs(week, $event)" />
                                <Toggle v-model="week.is_guest" label="É um convite" />
                                <Toggle v-model="week.is_cancelled" label="Visita não realizada" />
                            </div>
                        </div>

                        <!-- Talk -->
                        <div class="min-w-0">
                            <label
                                :for="idFor('speech', index)"
                                class="mb-1.5 block text-sm font-medium text-stone-800 dark:text-stone-200 lg:sr-only"
                            >
                                Tema
                            </label>
                            <Combobox
                                :id="idFor('speech', index)"
                                :described-by="speechDescribedBy(week, index)"
                                :invalid="!!errorFor('speech', index)"
                                :model-value="week.speech"
                                :options="speechOptionsFor(week, index)"
                                display-key="theme"
                                empty-value=""
                                hint-key="hint"
                                placeholder="Buscar por número ou tema"
                                prefix-key="number"
                                @update:model-value="setSpeech(week, $event)"
                            />
                            <div v-if="rowClash(week, index)" class="mt-1.5 space-y-2">
                                <p
                                    v-if="!errorFor('speech', index)"
                                    :id="idFor('speech-clash', index)"
                                    class="flex items-start gap-1.5 text-xs font-medium text-clay-700 dark:text-clay-300"
                                    role="status"
                                >
                                    <ExclamationTriangleIcon aria-hidden="true" class="mt-px h-3.5 w-3.5 shrink-0" />
                                    {{ clashMessage(rowClash(week, index)) }}
                                </p>
                                <Toggle
                                    v-if="needsRepeatConfirmation(week, index)"
                                    v-model="week.repeat_confirmed"
                                    label="Repetir mesmo assim"
                                />
                            </div>
                            <p
                                v-if="preparedHint(week)"
                                :id="idFor('speech-hint', index)"
                                class="mt-1 text-xs text-stone-500 dark:text-stone-400"
                            >
                                {{ preparedHint(week) }}
                            </p>
                            <p
                                v-if="errorFor('speech', index)"
                                :id="idFor('speech-error', index)"
                                class="mt-1 text-xs font-medium text-red-700 dark:text-red-400"
                            >
                                {{ errorFor("speech", index) }}
                            </p>
                        </div>

                        <!-- Extra -->
                        <div class="flex items-center lg:justify-end lg:pt-0.5">
                            <template v-if="isSend">
                                <div class="flex flex-wrap items-center gap-2 lg:flex-col lg:items-end">
                                    <InvitationStatus
                                        v-if="canInvite(week)"
                                        :row="savedRowFor(week)"
                                        :speaker-name="speakerById[week.speaker]?.name"
                                    />
                                    <Button
                                        v-if="canInvite(week) && !needsSubstitute(week) && whatsappLink(week)"
                                        :href="whatsappLink(week)"
                                        external
                                        rel="noopener"
                                        size="sm"
                                        target="_blank"
                                        variant="secondary"
                                        @click="markInvited(week)"
                                    >
                                        <template #icon>
                                            <ChatBubbleLeftEllipsisIcon aria-hidden="true" class="h-4 w-4 text-pine-700 dark:text-pine-400" />
                                        </template>
                                        WhatsApp
                                    </Button>
                                    <span v-else-if="!needsSubstitute(week) && hasSpeakerWithoutPhone(week)" class="text-xs text-stone-500 dark:text-stone-400">
                                        Orador sem telefone
                                    </span>
                                </div>
                            </template>
                        </div>

                        <!-- Declined: replacement -->
                        <div
                            v-if="isSend && (needsSubstitute(week) || replacedSpeaker(week))"
                            class="rounded-md border border-red-200 bg-red-50/60 px-3 py-3 text-sm dark:border-red-900/60 dark:bg-red-950/30 lg:col-span-5 lg:ml-[calc(1.25rem+1rem)]"
                        >
                            <template v-if="needsSubstitute(week)">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="font-medium text-red-900 dark:text-red-200">
                                        {{ firstName(speakerById[week.speaker]?.name) }} recusou. Escolha quem vai no lugar.
                                    </p>
                                    <Button
                                        v-if="!substitutes[week.id] || substitutes[week.id].status === 'failed'"
                                        size="sm"
                                        variant="secondary"
                                        @click="loadSubstitutes(week)"
                                    >
                                        {{ substitutes[week.id]?.status === "failed" ? "Tentar de novo" : "Sugerir substitutos" }}
                                    </Button>
                                </div>
                                <p
                                    v-if="substitutes[week.id]?.status === 'loading'"
                                    aria-busy="true"
                                    class="mt-2 h-8 animate-pulse rounded bg-red-100/70 dark:bg-red-900/30"
                                />
                                <p
                                    v-else-if="substitutes[week.id]?.status === 'ready' && !substitutes[week.id].candidates.length"
                                    class="mt-2 text-stone-600 dark:text-stone-400"
                                >
                                    Ninguém disponível no rodízio. Escolha outro orador na lista acima.
                                </p>
                                <ul v-else-if="substitutes[week.id]?.status === 'ready'" class="mt-2 flex flex-wrap gap-2">
                                    <li v-for="candidate in substitutes[week.id].candidates" :key="candidate.id">
                                        <button
                                            class="inline-flex items-center gap-2 rounded-md border border-stone-300 bg-white px-3 py-1.5 text-left text-sm text-stone-800 shadow-sm hover:bg-stone-50 dark:border-stone-700 dark:bg-stone-900 dark:text-stone-100 dark:hover:bg-stone-800"
                                            type="button"
                                            @click="pickSubstitute(week, candidate.id)"
                                        >
                                            <span class="font-medium">{{ candidate.name }}</span>
                                            <span v-if="candidate.has_speech" class="text-xs text-pine-700 dark:text-pine-400">tem o tema</span>
                                        </button>
                                    </li>
                                </ul>
                            </template>
                            <div v-else class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-stone-700 dark:text-stone-300">
                                    No lugar de <span class="font-medium">{{ replacedSpeaker(week).name }}</span>. Salve e avise o
                                    contato da troca.
                                </p>
                                <Button
                                    v-if="substitutionLink(week)"
                                    :href="substitutionLink(week)"
                                    external
                                    rel="noopener"
                                    size="sm"
                                    target="_blank"
                                    variant="secondary"
                                >
                                    <template #icon>
                                        <ChatBubbleLeftEllipsisIcon aria-hidden="true" class="h-4 w-4 text-pine-700 dark:text-pine-400" />
                                    </template>
                                    Avisar {{ firstName(schedule.contact) || "contato" }}
                                </Button>
                            </div>
                        </div>
                    </li>
                </ol>
            </div>

            <!-- Save bar -->
            <div
                class="sticky bottom-[4.5rem] z-20 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-stone-200 bg-white/95 px-4 py-3 shadow-float backdrop-blur dark:border-stone-800 dark:bg-stone-900/95 lg:bottom-4"
            >
                <p class="text-sm text-stone-600 dark:text-stone-400">
                    <template v-if="countedWeeks > 0">
                        <span class="font-medium tabular-nums text-stone-900 dark:text-stone-100">{{ completeCount }}</span>
                        de <span class="tabular-nums">{{ countedWeeks }}</span> completas
                    </template>
                    <template v-else>Nenhum orador escalado</template>
                    <span v-if="noSendCount" class="text-stone-500 dark:text-stone-400">
                        · {{ noSendCount }} {{ noSendCount === 1 ? "data sem envio" : "datas sem envio" }}
                    </span>
                    <span v-if="form.isDirty" class="ml-2 inline-flex items-center gap-1.5 font-medium text-clay-700 dark:text-clay-300">
                        <span aria-hidden="true" class="h-1.5 w-1.5 rounded-full bg-clay-500" />
                        Alterações não salvas{{ isSend ? " · salve antes de convidar" : "" }}
                    </span>
                </p>
                <div class="flex items-center gap-2">
                    <Button v-if="form.isDirty" :disabled="form.processing" size="sm" variant="ghost" @click="discard">
                        Descartar
                    </Button>
                    <Button :disabled="!form.isDirty" :loading="form.processing" loading-text="Salvando…" size="sm" type="submit">
                        Salvar {{ isSend ? "envios" : "recebimentos" }}
                    </Button>
                </div>
            </div>
        </form>
    </div>
</template>
