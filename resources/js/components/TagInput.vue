<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { X } from 'lucide-vue-next';
import { ref, useId } from 'vue';

const MAX_TAGS = 10;
const MAX_LENGTH = 50;

const tags = defineModel<string[]>({ default: () => [] });

defineProps<{
    suggestions?: string[];
}>();

const draft = ref('');
const listId = useId();

function addDraft() {
    const names = draft.value.split(',').map((name) => name.trim().slice(0, MAX_LENGTH));
    const next = [...tags.value];

    draft.value = '';

    for (const name of names) {
        if (name && next.length < MAX_TAGS && !next.some((tag) => tag.toLowerCase() === name.toLowerCase())) {
            next.push(name);
        }
    }

    tags.value = next;
}

function removeTag(name: string) {
    tags.value = tags.value.filter((tag) => tag !== name);
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Enter' || event.key === ',') {
        event.preventDefault();
        addDraft();
    } else if (event.key === 'Backspace' && !draft.value && tags.value.length) {
        tags.value = tags.value.slice(0, -1);
    }
}
</script>

<template>
    <div class="grid gap-2">
        <div v-if="tags.length" class="flex flex-wrap gap-1.5">
            <span v-for="tag in tags" :key="tag" class="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-0.5 text-xs">
                {{ tag }}
                <button type="button" class="rounded-full hover:text-destructive" :aria-label="`Remove tag ${tag}`" @click="removeTag(tag)">
                    <X class="size-3" />
                </button>
            </span>
        </div>
        <Input
            v-model="draft"
            :list="listId"
            :maxlength="MAX_LENGTH"
            :disabled="tags.length >= MAX_TAGS"
            :placeholder="tags.length >= MAX_TAGS ? `Up to ${MAX_TAGS} tags` : 'Type a tag and press Enter'"
            @keydown="onKeydown"
            @blur="addDraft"
        />
        <datalist :id="listId">
            <option v-for="suggestion in suggestions ?? []" :key="suggestion" :value="suggestion" />
        </datalist>
    </div>
</template>
