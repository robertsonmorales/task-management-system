<script setup lang="ts">
import AssigneeSearchSelect from '@/components/AssigneeSearchSelect.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import type { AssigneeOption, Project } from '@/types';
import { router } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import { ref, watch } from 'vue';

const props = defineProps<{
    project: Project | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const newMember = ref<AssigneeOption | null>(null);

watch(newMember, (member) => {
    if (member && props.project) {
        router.post(route('projects.members.store', { project: props.project.id }), { user_id: member.id }, { preserveScroll: true });
        newMember.value = null;
    }
});

function removeMember(userId: number) {
    if (props.project) {
        router.delete(route('projects.members.destroy', { project: props.project.id, user: userId }), { preserveScroll: true });
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent v-if="project" class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Members of {{ project.name }}</DialogTitle>
                <DialogDescription>Members see every task in this project. Admins always see all projects.</DialogDescription>
            </DialogHeader>

            <ul class="divide-y rounded-md border">
                <li v-for="member in project.members" :key="member.id" class="flex items-center justify-between px-3 py-2 text-sm">
                    <span class="flex flex-col">
                        <span>{{ member.name }}<span v-if="member.id === project.owner?.id" class="ml-2 text-xs text-muted-foreground">Owner</span></span>
                        <span class="text-xs text-muted-foreground">{{ member.email }}</span>
                    </span>
                    <Button
                        v-if="member.id !== project.owner?.id"
                        type="button"
                        variant="ghost"
                        size="icon"
                        :aria-label="`Remove ${member.name}`"
                        @click="removeMember(member.id)"
                    >
                        <X class="size-4" />
                    </Button>
                </li>
            </ul>

            <div class="grid gap-2">
                <Label>Add a member</Label>
                <AssigneeSearchSelect v-model="newMember" />
            </div>
        </DialogContent>
    </Dialog>
</template>
