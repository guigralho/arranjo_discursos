<script setup>
import { computed, onUnmounted, ref } from "vue";
import { usePage } from "@inertiajs/vue3";
import { ChatBubbleLeftEllipsisIcon, ClipboardDocumentCheckIcon, ClipboardDocumentIcon } from "@heroicons/vue/20/solid";
import Button from "@/Components/Ui/Button.vue";
import ProfileSection from "./ProfileSection.vue";

/**
 * Shares a signed, time-limited link that registers a new account in the user's congregation.
 */
const props = defineProps({
    invitation: { type: Object, required: true },
});

const page = usePage();
const linkInput = ref(null);
const copyStatus = ref(null);
let resetTimer = null;

const whatsappHref = computed(() => {
    const message = [
        `Olá! Criei um convite para você organizar os arranjos de discursos com a nossa congregação no ${page.props.app.name}.`,
        "",
        `Crie sua conta por este link (vale até ${props.invitation.expiresAt}):`,
        props.invitation.url,
    ].join("\n");
    return `https://api.whatsapp.com/send?text=${encodeURIComponent(message)}`;
});

const copyLink = async () => {
    clearTimeout(resetTimer);
    try {
        await navigator.clipboard.writeText(props.invitation.url);
        copyStatus.value = "copied";
    } catch (error) {
        linkInput.value?.select();
        copyStatus.value = document.execCommand("copy") ? "copied" : "failed";
    }
    resetTimer = setTimeout(() => (copyStatus.value = null), 4000);
};

onUnmounted(() => clearTimeout(resetTimer));
</script>

<template>
    <ProfileSection
        id="congregation-invitation"
        description="Quem criar a conta por este link entra na sua congregação e vê os mesmos oradores e arranjos que você."
        title="Convidar para a congregação"
    >
        <label class="mb-1.5 block text-sm font-medium text-stone-800 dark:text-stone-200" for="invitation-link">Link de convite</label>
        <input
            id="invitation-link"
            ref="linkInput"
            :value="invitation.url"
            aria-describedby="invitation-link-hint"
            class="field h-10 truncate font-mono text-xs text-stone-600 dark:text-stone-300"
            readonly
            type="text"
            @focus="$event.target.select()"
        />
        <p id="invitation-link-hint" class="mt-1.5 text-xs text-stone-500 dark:text-stone-400">
            Vale até <span class="tabular-nums">{{ invitation.expiresAt }}</span>. Envie só para quem faz parte da sua congregação.
        </p>

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <Button variant="secondary" @click="copyLink">
                <template #icon>
                    <ClipboardDocumentCheckIcon v-if="copyStatus === 'copied'" aria-hidden="true" class="h-4 w-4 text-pine-700 dark:text-pine-400" />
                    <ClipboardDocumentIcon v-else aria-hidden="true" class="h-4 w-4" />
                </template>
                Copiar link
            </Button>
            <Button :href="whatsappHref" external rel="noopener" target="_blank" variant="secondary">
                <template #icon>
                    <ChatBubbleLeftEllipsisIcon aria-hidden="true" class="h-4 w-4 text-pine-700 dark:text-pine-400" />
                </template>
                Enviar pelo WhatsApp
            </Button>
            <p aria-live="polite" class="text-sm">
                <span v-if="copyStatus === 'copied'" class="text-pine-800 dark:text-pine-300">Link copiado.</span>
                <span v-else-if="copyStatus === 'failed'" class="text-red-700 dark:text-red-400">
                    Não foi possível copiar. Selecione o link e copie manualmente.
                </span>
            </p>
        </div>
    </ProfileSection>
</template>
