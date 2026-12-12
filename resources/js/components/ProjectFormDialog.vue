<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Project } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps<{
    project?: Project | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm({ name: '', description: '' });

const isEditMode = computed(() => !!props.project);

watch(open, (isOpen) => {
    if (isOpen) {
        form.defaults({ name: props.project?.name ?? '', description: props.project?.description ?? '' }).reset();
        form.clearErrors();
    }
});

function submit() {
    if (!form.name.trim()) {
        form.setError('name', 'Project name is required.');

        return;
    }

    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };

    if (props.project) {
        form.put(route('projects.update', { project: props.project.id }), options);
    } else {
        form.post(route('projects.store'), options);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <form class="space-y-6" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{ isEditMode ? 'Edit Project' : 'New Project' }}</DialogTitle>
                    <DialogDescription>
                        {{ isEditMode ? 'Update the project details.' : 'Create a project, then add members and assign tasks to it.' }}
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="project_name">Project Name</Label>
                    <Input id="project_name" v-model="form.name" placeholder="e.g. Website relaunch" />
                    <InputError :message="form.errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="project_description">Description</Label>
                    <textarea
                        id="project_description"
                        v-model="form.description"
                        rows="4"
                        placeholder="What is this project about?"
                        class="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                    />
                    <InputError :message="form.errors.description" />
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button type="submit" :disabled="form.processing">{{ isEditMode ? 'Save Changes' : 'Create Project' }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
