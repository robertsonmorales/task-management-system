<script setup lang="ts">
import ProjectFormDialog from '@/components/ProjectFormDialog.vue';
import ProjectMembersDialog from '@/components/ProjectMembersDialog.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, Project } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { Archive, ArchiveRestore, Eye, Pencil, Plus, Trash, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Projects', href: '/projects' }];

const props = defineProps<{
    projects: Project[];
    showArchived: boolean;
}>();

function toggleArchived() {
    router.get(route('projects.index'), props.showArchived ? {} : { archived: 1 }, { preserveState: true });
}

const formOpen = ref(false);
const editingProject = ref<Project | null>(null);

function openForm(project: Project | null) {
    editingProject.value = project;
    formOpen.value = true;
}

const membersOpen = ref(false);
const membersProjectId = ref<number | null>(null);
const membersProject = computed(() => props.projects.find((project) => project.id === membersProjectId.value) ?? null);

function openMembers(project: Project) {
    membersProjectId.value = project.id;
    membersOpen.value = true;
}

const deleteOpen = ref(false);
const deletingProject = ref<Project | null>(null);

function openDelete(project: Project) {
    deletingProject.value = project;
    deleteOpen.value = true;
}

function confirmDelete() {
    if (deletingProject.value) {
        router.delete(route('projects.destroy', { project: deletingProject.value.id }), { preserveScroll: true });
    }

    deleteOpen.value = false;
}

function setArchived(project: Project, archived: boolean) {
    router.patch(route(archived ? 'projects.archive' : 'projects.unarchive', { project: project.id }), {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Projects" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">Projects</h1>

                <div class="flex items-center gap-2">
                    <Button variant="outline" size="sm" @click="toggleArchived">
                        {{ showArchived ? 'Show active' : 'Show archived' }}
                    </Button>
                    <Button size="sm" @click="openForm(null)">
                        <Plus />
                        New Project
                    </Button>
                </div>
            </div>

            <p v-if="projects.length === 0" class="rounded-xl border border-sidebar-border/70 p-8 text-center text-sm text-muted-foreground">
                {{ showArchived ? 'No archived projects.' : 'No projects yet. Create one to start grouping tasks.' }}
            </p>

            <ul v-else class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <li v-for="project in projects" :key="project.id" class="flex flex-col gap-3 rounded-xl border border-sidebar-border/70 p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h2 class="truncate font-semibold">{{ project.name }}</h2>
                            <p class="text-xs text-muted-foreground">Owner: {{ project.owner?.name ?? 'None (managed by admins)' }}</p>
                        </div>
                        <span v-if="project.archived_at" class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-xs font-medium">Archived</span>
                    </div>

                    <p v-if="project.description" class="line-clamp-3 text-sm text-muted-foreground">{{ project.description }}</p>

                    <p class="text-xs text-muted-foreground">
                        {{ project.members.length }} {{ project.members.length === 1 ? 'member' : 'members' }} ·
                        {{ project.tasks_count }} {{ project.tasks_count === 1 ? 'task' : 'tasks' }}
                    </p>

                    <div class="mt-auto flex flex-wrap gap-1">
                        <Button as-child variant="outline" size="sm" class="gap-1">
                            <Link :href="route('projects.show', { project: project.id })"><Eye class="size-4" />View</Link>
                        </Button>
                        <template v-if="project.can_manage">
                        <Button variant="outline" size="sm" class="gap-1" @click="openMembers(project)"><Users class="size-4" />Members</Button>
                        <Button variant="outline" size="sm" class="gap-1" @click="openForm(project)"><Pencil class="size-4" />Edit</Button>
                        <Button v-if="project.archived_at" variant="outline" size="sm" class="gap-1" @click="setArchived(project, false)">
                            <ArchiveRestore class="size-4" />Unarchive
                        </Button>
                        <Button v-else variant="outline" size="sm" class="gap-1" @click="setArchived(project, true)">
                            <Archive class="size-4" />Archive
                        </Button>
                        <Button variant="outline" size="sm" class="gap-1 text-destructive" @click="openDelete(project)"><Trash class="size-4" />Delete</Button>
                        </template>
                    </div>
                </li>
            </ul>
        </div>

        <ProjectFormDialog v-model:open="formOpen" :project="editingProject" />
        <ProjectMembersDialog v-model:open="membersOpen" :project="membersProject" />

        <Dialog v-model:open="deleteOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Delete project</DialogTitle>
                    <DialogDescription>
                        Delete "{{ deletingProject?.name }}"? This cannot be undone. A project that still has tasks cannot be deleted, so archive it instead.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button type="button" variant="destructive" @click="confirmDelete">Delete</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
