<script setup>
import { computed } from "vue";
import { Head, useForm } from "@inertiajs/vue3";
import { CheckIcon, XMarkIcon } from "@heroicons/vue/20/solid";
import GuestLayout from "@/Layouts/GuestLayout.vue";
import Button from "@/Components/Ui/Button.vue";
import { capitalize } from "@/composables/useDates";
import { firstName, mapsUrl } from "@/composables/useWhatsapp";

defineOptions({ layout: null });

/**
 * Public page the speaker opens from the WhatsApp message to say whether they can give the talk.
 * Opening it changes nothing; only the buttons record the answer.
 */
const props = defineProps({
    token: { type: String, required: true },
    designation: { type: Object, required: true },
});

const form = useForm({ answer: null });

const answer = (value) => {
    form.answer = value;
    form.post(route("designations.update", props.token), { preserveScroll: true });
};

const answered = computed(() => ["confirmed", "declined"].includes(props.designation.status));

const answeredText = computed(() =>
    props.designation.status === "confirmed"
        ? "Obrigado! Sua confirmação foi registrada."
        : "Tudo bem, obrigado por avisar. Vamos procurar outro orador."
);

const details = computed(() =>
    [
        { label: "Data", value: `${capitalize(props.designation.weekday)}, ${props.designation.date}` },
        { label: "Congregação", value: props.designation.congregation },
        { label: "Horário", value: props.designation.hour },
        { label: "Endereço", value: props.designation.address, href: props.designation.address ? mapsUrl(props.designation.address) : null },
        {
            label: "Tema",
            value: props.designation.speech ? `${props.designation.speech.number} · ${props.designation.speech.theme}` : "A definir",
        },
    ].filter((item) => item.value)
);
</script>

<template>
    <GuestLayout
        :description="`Olá, ${firstName(designation.speaker)}! Você foi designado para um discurso público.`"
        title="Designação de discurso"
    >
        <Head title="Designação de discurso" />

        <dl class="divide-y divide-stone-200 rounded-lg border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
            <div v-for="item in details" :key="item.label" class="px-4 py-3">
                <dt class="text-xs font-medium text-stone-500 dark:text-stone-400">{{ item.label }}</dt>
                <dd class="mt-0.5 text-sm text-stone-900 dark:text-stone-100">
                    <a
                        v-if="item.href"
                        :href="item.href"
                        class="underline decoration-stone-300 underline-offset-2 hover:decoration-stone-500"
                        rel="noopener"
                        target="_blank"
                        >{{ item.value }}</a
                    >
                    <span v-else>{{ item.value }}</span>
                </dd>
            </div>
        </dl>

        <div class="mt-6">
            <p v-if="!designation.can_answer" class="text-sm text-stone-600 dark:text-stone-400">
                A data desta designação já passou.
            </p>
            <template v-else>
                <p
                    v-if="answered"
                    :class="designation.status === 'confirmed' ? 'text-pine-800 dark:text-pine-300' : 'text-stone-700 dark:text-stone-300'"
                    class="mb-4 text-sm font-medium"
                    role="status"
                >
                    {{ answeredText }}
                </p>
                <p v-else class="mb-4 text-sm text-stone-700 dark:text-stone-300">Você poderá fazer este discurso?</p>
                <div class="grid grid-cols-2 gap-3">
                    <Button
                        :disabled="form.processing"
                        :loading="form.processing && form.answer === 'confirmed'"
                        :variant="designation.status === 'confirmed' ? 'primary' : 'secondary'"
                        loading-text="Enviando…"
                        @click="answer('confirmed')"
                    >
                        <template #icon><CheckIcon aria-hidden="true" class="h-4 w-4" /></template>
                        Posso
                    </Button>
                    <Button
                        :disabled="form.processing"
                        :loading="form.processing && form.answer === 'declined'"
                        :variant="designation.status === 'declined' ? 'primary' : 'secondary'"
                        loading-text="Enviando…"
                        @click="answer('declined')"
                    >
                        <template #icon><XMarkIcon aria-hidden="true" class="h-4 w-4" /></template>
                        Não posso
                    </Button>
                </div>
                <p v-if="answered" class="mt-3 text-xs text-stone-500 dark:text-stone-400">Mudou de ideia? Toque na outra opção.</p>
            </template>
        </div>
    </GuestLayout>
</template>
