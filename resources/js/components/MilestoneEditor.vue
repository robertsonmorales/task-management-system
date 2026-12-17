<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { splitEvenly } from '@/lib/milestones';
import type { MilestoneDraft, SharedData, TagChoice } from '@/types';
import { router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus, Trash, X } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps<{
    projectId: number;
    tagChoices: TagChoice[];
    drafts: MilestoneDraft[];
}>();

const open = defineModel<boolean>('open', { default: false });

const rows = ref<MilestoneDraft[]>([]);
const splitParts = ref(4);
const contracts = reactive<Record<number, number | null>>({});

watch(open, (isOpen) => {
    if (isOpen) {
        rows.value = JSON.parse(JSON.stringify(props.drafts));
    }
});

const tagName = (tagId: number) => props.tagChoices.find((tag) => tag.id === tagId)?.name ?? `Tag ${tagId}`;
const canSave = computed(() => rows.value.length <= 50 && rows.value.every((row) => row.name.trim() && row.targets.length && row.targets.every((entry) => entry.target >= 1)));

function addMilestone() {
    rows.value.push({ name: `Milestone ${rows.value.length + 1}`, targets: [] });
}

function move(index: number, by: number) {
    const target = index + by;

    if (target >= 0 && target < rows.value.length) {
        [rows.value[index], rows.value[target]] = [rows.value[target], rows.value[index]];
    }
}

function addTag(row: MilestoneDraft, tag: TagChoice) {
    row.targets.push({ tag_id: tag.id, target: 1 });
}

function availableTags(row: MilestoneDraft) {
    return props.tagChoices.filter((tag) => !row.targets.some((entry) => entry.tag_id === tag.id));
}

function applySplit() {
    const parts = Math.max(1, Math.min(50, Math.floor(splitParts.value) || 1));
    const chosen = props.tagChoices.filter((tag) => (contracts[tag.id] ?? 0) >= 1);

    rows.value = Array.from({ length: parts }, (_, index) => ({
        name: `Milestone ${index + 1}`,
        targets: chosen.map((tag) => ({ tag_id: tag.id, target: splitEvenly(contracts[tag.id] as number, parts)[index] })),
    }));
}

function save() {
    router.put(route('projects.milestones.update', { project: props.projectId }), { milestones: rows.value } as never, {
        preserveScroll: true,
        // A refused save still answers 200 with a flash, so keep the dialog (and the typed edits) open then.
        onSuccess: (page) => {
            if ((page.props as unknown as SharedData).flash.success) {
                open.value = false;
            }
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="h-[100dvh] max-h-[100dvh] content-start overflow-y-auto sm:h-auto sm:max-h-[90vh] sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Edit milestones</DialogTitle>
                <DialogDescription>
                    Targets are cumulative: milestone 3 with "27 new page" means 27 in total, not 27 more. Saving replaces the whole list.
                </DialogDescription>
            </DialogHeader>

            <details class="rounded-md border p-3 text-sm">
                <summary class="cursor-pointer font-medium">Split evenly</summary>
                <div class="mt-3 grid gap-3">
                    <div class="grid gap-1">
                        <Label for="split-parts">Number of milestones</Label>
                        <Input id="split-parts" v-model="splitParts" type="number" min="1" max="50" />
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <div v-for="tag in tagChoices" :key="tag.id" class="grid gap-1">
                            <Label :for="`contract-${tag.id}`">{{ tag.name }} (contract)</Label>
                            <Input :id="`contract-${tag.id}`" v-model="contracts[tag.id]" type="number" min="0" placeholder="skip" />
                        </div>
                    </div>
                    <Button type="button" variant="outline" size="sm" class="w-fit" @click="applySplit">Replace milestones with this split</Button>
                </div>
            </details>

            <p v-if="!rows.length" class="text-sm text-muted-foreground">No milestones yet.</p>

            <ul class="grid gap-3">
                <li v-for="(row, index) in rows" :key="index" class="grid gap-2 rounded-md border p-3">
                    <div class="flex items-center gap-2">
                        <Input v-model="row.name" aria-label="Milestone name" placeholder="Milestone name" />
                        <Button type="button" variant="outline" size="icon" aria-label="Move up" :disabled="index === 0" @click="move(index, -1)"><ArrowUp class="size-4" /></Button>
                        <Button type="button" variant="outline" size="icon" aria-label="Move down" :disabled="index === rows.length - 1" @click="move(index, 1)"><ArrowDown class="size-4" /></Button>
                        <Button type="button" variant="outline" size="icon" aria-label="Delete milestone" class="text-destructive" @click="rows.splice(index, 1)"><Trash class="size-4" /></Button>
                    </div>

                    <div v-for="(entry, entryIndex) in row.targets" :key="entry.tag_id" class="flex items-center gap-2">
                        <span class="w-32 truncate text-sm">{{ tagName(entry.tag_id) }}</span>
                        <Input v-model="entry.target" type="number" min="1" :aria-label="`Target for ${tagName(entry.tag_id)}`" class="w-28" />
                        <Button type="button" variant="ghost" size="icon" :aria-label="`Remove ${tagName(entry.tag_id)} target`" @click="row.targets.splice(entryIndex, 1)"><X class="size-4" /></Button>
                    </div>

                    <DropdownMenu v-if="availableTags(row).length">
                        <DropdownMenuTrigger as-child>
                            <Button type="button" variant="outline" size="sm" class="w-fit gap-1"><Plus class="size-4" />Add tag target</Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent class="max-h-60 overflow-y-auto" align="start">
                            <DropdownMenuItem v-for="tag in availableTags(row)" :key="tag.id" @select="addTag(row, tag)">{{ tag.name }}</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </li>
            </ul>

            <Button type="button" variant="outline" size="sm" class="w-fit gap-1" :disabled="rows.length >= 50" @click="addMilestone"><Plus class="size-4" />Add milestone</Button>

            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="secondary">Cancel</Button>
                </DialogClose>
                <Button type="button" :disabled="!canSave" @click="save">Save milestones</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
