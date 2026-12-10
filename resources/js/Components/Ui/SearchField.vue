<script setup>
import { MagnifyingGlassIcon } from "@heroicons/vue/16/solid";

defineProps({
    modelValue: { type: String, default: "" },
    label: { type: String, default: "Buscar" },
    placeholder: { type: String, default: "Buscar..." },
    id: { type: String, default: "search" },
});

const emit = defineEmits(["update:modelValue"]);
</script>

<template>
    <div class="relative min-w-0 flex-1">
        <label :for="id" class="sr-only">{{ label }}</label>
        <MagnifyingGlassIcon
            aria-hidden="true"
            class="pointer-events-none absolute left-3 top-3 h-4 w-4 text-stone-400"
        />
        <input
            :id="id"
            :placeholder="placeholder"
            :value="modelValue"
            autocomplete="off"
            class="field h-10 pl-9 pr-3 [&::-webkit-search-cancel-button]:appearance-none"
            type="search"
            @input="emit('update:modelValue', $event.target.value)"
        />
    </div>
</template>
