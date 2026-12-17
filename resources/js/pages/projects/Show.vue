<script setup lang="ts">
import MilestoneEditor from '@/components/MilestoneEditor.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, MilestoneCard, MilestoneDraft, ProjectPageProject, ProjectProgress, TagChoice } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    project: ProjectPageProject;
    progress: ProjectProgress;
    tagChoices?: TagChoice[];
    milestoneDrafts?: MilestoneDraft[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Projects', href: '/projects' },
    { title: props.project.name, href: `/projects/${props.project.id}` },
]);

const editorOpen = ref(false);

const STATE_LABELS = { ready: 'Ready', not_ready: 'Not ready', locked: 'Locked' } as const;
const STATE_CLASSES = {
    ready: 'bg-green-600/15 text-green-600',
    not_ready: 'bg-amber-500/15 text-amber-600',
    locked: 'bg-muted text-muted-foreground',
} as const;

function shortfall(milestone: MilestoneCard): string {
    return milestone.tags.filter((tag) => tag.remaining > 0).map((tag) => `${tag.remaining} ${tag.name}`).join(' + ') + ' to go';
}
</script>

<template>
    <Head :title="project.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h1 class="truncate text-2xl font-bold">{{ project.name }}</h1>
                        <span v-if="project.archived_at" class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium">Archived</span>
                    </div>
                    <p class="text-sm text-muted-foreground">Owner: {{ project.owner?.name ?? 'None (managed by admins)' }}</p>
                    <p v-if="project.description" class="mt-1 text-sm text-muted-foreground">{{ project.description }}</p>
                </div>

                <div class="flex items-center gap-2">
                    <Button as-child variant="outline" size="sm">
                        <Link :href="route('tasks.index', { project: project.id })">View tasks</Link>
                    </Button>
                    <Button v-if="project.can_manage && milestoneDrafts" size="sm" @click="editorOpen = true">Edit milestones</Button>
                </div>
            </div>

            <div class="flex flex-wrap gap-6 text-sm">
                <div>
                    <p class="text-3xl font-bold">{{ progress.overall_percent }}%</p>
                    <p class="text-muted-foreground">overall</p>
                </div>
                <div>
                    <p class="text-3xl font-bold">{{ project.completed_count }} / {{ project.tasks_count }}</p>
                    <p class="text-muted-foreground">tasks completed</p>
                </div>
            </div>

            <section v-if="progress.tags.length" class="grid gap-3">
                <h2 class="font-semibold">Progress by tag</h2>
                <div v-for="tag in progress.tags" :key="tag.id" class="grid gap-1">
                    <div class="flex justify-between text-sm">
                        <span>{{ tag.name }}</span>
                        <span class="text-muted-foreground">{{ tag.done }} / {{ tag.target }} ({{ tag.percent }}%)</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-muted">
                        <div class="h-full bg-primary" :style="{ width: `${tag.percent}%` }" />
                    </div>
                </div>
            </section>

            <section class="grid gap-3">
                <h2 class="font-semibold">Milestones</h2>

                <div v-if="!progress.milestones.length" class="rounded-xl border border-sidebar-border/70 p-8 text-center text-sm text-muted-foreground">
                    <p>No milestones yet.</p>
                    <Button v-if="project.can_manage && milestoneDrafts" size="sm" class="mt-3" @click="editorOpen = true">Add milestones</Button>
                </div>

                <ul v-else class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                    <li
                        v-for="(milestone, index) in progress.milestones"
                        :key="index"
                        class="flex flex-col gap-3 rounded-xl border border-sidebar-border/70 p-4"
                        :class="{ 'opacity-60': milestone.state === 'locked' }"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="font-semibold">{{ milestone.name }}</h3>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium" :class="STATE_CLASSES[milestone.state]">{{ STATE_LABELS[milestone.state] }}</span>
                        </div>
                        <p class="text-2xl font-bold">{{ milestone.percent }}%</p>
                        <div class="h-2 overflow-hidden rounded-full bg-muted">
                            <div class="h-full bg-primary" :style="{ width: `${milestone.percent}%` }" />
                        </div>
                        <ul class="grid gap-1 text-sm">
                            <li v-for="tag in milestone.tags" :key="tag.id" class="flex justify-between">
                                <span>{{ tag.name }}</span>
                                <span class="text-muted-foreground">{{ tag.done }} / {{ tag.target }}</span>
                            </li>
                        </ul>
                        <p v-if="milestone.state === 'not_ready'" class="text-sm text-muted-foreground">{{ shortfall(milestone) }}</p>
                        <p v-else-if="milestone.state === 'locked'" class="text-sm text-muted-foreground">Locked until the previous milestone is ready</p>
                    </li>
                </ul>
            </section>
        </div>

        <MilestoneEditor
            v-if="project.can_manage && milestoneDrafts && tagChoices"
            v-model:open="editorOpen"
            :project-id="project.id"
            :tag-choices="tagChoices"
            :drafts="milestoneDrafts"
        />
    </AppLayout>
</template>
