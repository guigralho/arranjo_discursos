<script setup>
import { computed } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import GuestLayout from "@/Layouts/GuestLayout.vue";
import FormField from "@/Components/Ui/FormField.vue";
import Button from "@/Components/Ui/Button.vue";

defineOptions({ layout: null });

/**
 * Without an invitation the person registers a new congregation.
 * With one (signed link shared by a member), the congregation comes from the inviter and the form posts to the signed URL.
 */
const props = defineProps({
    invitation: { type: Object, default: null },
});

const form = useForm({
    name: "",
    email: "",
    congregation_id: "",
    password: "",
    password_confirmation: "",
    terms: false,
});

const title = computed(() => (props.invitation ? "Aceitar convite" : "Criar conta"));

const description = computed(() =>
    props.invitation
        ? `${props.invitation.inviterName} convidou você para organizar os arranjos de discursos junto com a congregação.`
        : "Cadastre sua congregação para organizar os arranjos de discursos."
);

const submit = () => {
    form.post(props.invitation ? props.invitation.acceptUrl : route("register"), {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
};
</script>

<template>
    <GuestLayout :description="description" :title="title">
        <Head :title="title" />

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <div
                v-if="invitation"
                class="rounded-md border border-pine-200 bg-pine-50 px-3.5 py-3 dark:border-pine-800 dark:bg-pine-950/60"
            >
                <p class="text-xs font-medium text-pine-800 dark:text-pine-300">Você vai entrar na congregação</p>
                <p class="mt-0.5 break-words font-medium text-stone-900 dark:text-stone-50">
                    {{ invitation.congregation || `de ${invitation.inviterName}` }}
                </p>
            </div>

            <FormField id="name" v-slot="{ field }" :error="form.errors.name" label="Nome" required>
                <input v-model="form.name" autocomplete="name" autofocus class="field h-11" type="text" v-bind="field" />
            </FormField>
            <FormField id="email" v-slot="{ field }" :error="form.errors.email" label="E-mail" required>
                <input v-model="form.email" autocomplete="username" class="field h-11" type="email" v-bind="field" />
            </FormField>
            <FormField
                v-if="!invitation"
                id="congregation_id"
                v-slot="{ field }"
                :error="form.errors.congregation_id"
                hint="Se a sua congregação já usa o sistema, peça a alguém dela um link de convite."
                label="Congregação"
                required
            >
                <input v-model="form.congregation_id" autocomplete="off" class="field h-11" type="text" v-bind="field" />
            </FormField>
            <FormField id="password" v-slot="{ field }" :error="form.errors.password" label="Senha" required>
                <input v-model="form.password" autocomplete="new-password" class="field h-11" type="password" v-bind="field" />
            </FormField>
            <FormField id="password_confirmation" v-slot="{ field }" :error="form.errors.password_confirmation" label="Confirmar senha" required>
                <input v-model="form.password_confirmation" autocomplete="new-password" class="field h-11" type="password" v-bind="field" />
            </FormField>
            <Button :loading="form.processing" block class="h-11" loading-text="Criando…" type="submit">
                {{ invitation ? "Criar conta e entrar" : "Criar conta" }}
            </Button>
            <p class="text-center text-sm text-stone-600 dark:text-stone-400">
                Já tem conta?
                <Link :href="route('login')" class="font-medium text-pine-800 hover:underline dark:text-pine-300">Entrar</Link>
            </p>
        </form>
    </GuestLayout>
</template>
