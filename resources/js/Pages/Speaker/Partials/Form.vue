<script setup>
import FormField from "@/Components/Ui/FormField.vue";
import Button from "@/Components/Ui/Button.vue";
import { vPhoneMask } from "@/composables/vPhoneMask";
import { vDatepicker } from "@/composables/vDatepicker";

defineProps({
    submit: Function,
    form: Object,
    submitLabel: { type: String, default: "Salvar" },
    cancelHref: { type: String, default: null },
});
</script>

<template>
    <form novalidate @submit.prevent="submit">
        <div class="grid gap-5 sm:grid-cols-2">
            <FormField id="name" v-slot="{ field }" :error="form.errors.name" class="sm:col-span-2" label="Nome" required>
                <input v-model="form.name" autocomplete="off" class="field h-10" type="text" v-bind="field" />
            </FormField>
            <FormField id="privilege" v-slot="{ field }" :error="form.errors.privilege" label="Privilégio" required>
                <select v-model="form.privilege" class="field h-10" v-bind="field">
                    <option value="">Selecione…</option>
                    <option value="Ancião">Ancião</option>
                    <option value="Servo">Servo ministerial</option>
                </select>
            </FormField>
            <FormField id="phone" v-slot="{ field }" :error="form.errors.phone" hint="Usado para enviar o convite por WhatsApp." label="Telefone">
                <input
                    v-model="form.phone"
                    v-phone-mask
                    autocomplete="off"
                    class="field h-10 tabular-nums"
                    inputmode="tel"
                    placeholder="(00) 00000-0000"
                    type="tel"
                    v-bind="field"
                />
            </FormField>
        </div>
        <fieldset class="mt-6 border-t border-stone-200 pt-5 dark:border-stone-800">
            <legend class="sr-only">Pausa no rodízio</legend>
            <p aria-hidden="true" class="text-sm font-medium text-stone-900 dark:text-stone-100">Pausa no rodízio</p>
            <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                Enquanto estiver pausado, o orador não aparece nas sugestões do pedido ao outro arranjo.
            </p>
            <div class="mt-4 grid gap-5 sm:grid-cols-2">
                <FormField
                    id="paused_until"
                    v-slot="{ field }"
                    :error="form.errors.paused_until"
                    hint="Deixe em branco para manter no rodízio."
                    label="Pausado até"
                >
                    <input
                        v-model="form.paused_until"
                        v-datepicker="{ format: 'dd/mm/yyyy', language: 'pt' }"
                        autocomplete="off"
                        class="field h-10 tabular-nums"
                        inputmode="numeric"
                        placeholder="dd/mm/aaaa"
                        type="text"
                        v-bind="field"
                    />
                </FormField>
                <FormField id="pause_reason" v-slot="{ field }" :error="form.errors.pause_reason" label="Motivo">
                    <input
                        v-model="form.pause_reason"
                        :disabled="!form.paused_until"
                        autocomplete="off"
                        class="field h-10 disabled:opacity-60"
                        placeholder="ex.: viagem, saúde"
                        type="text"
                        v-bind="field"
                    />
                </FormField>
            </div>
        </fieldset>
        <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Button v-if="cancelHref" :href="cancelHref" variant="ghost">Cancelar</Button>
            <Button :loading="form.processing" loading-text="Salvando…" type="submit">{{ submitLabel }}</Button>
        </div>
    </form>
</template>
