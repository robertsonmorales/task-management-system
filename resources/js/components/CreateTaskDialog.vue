<script setup lang="ts">
import AssigneeSearchSelect from '@/components/AssigneeSearchSelect.vue';
import InputError from '@/components/InputError.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import TagInput from '@/components/TagInput.vue';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PRIORITY_OPTIONS, priorityColorClass } from '@/lib/priority';
import { STATUS_OPTIONS, statusBadgeClass } from '@/lib/status';
import type { AssigneeOption, Priority, ProjectOption, SharedData, Status, Task } from '@/types';
import { ChevronDown, Flag, FolderKanban } from 'lucide-vue-next';
import { computed, reactive, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';

export interface NewTaskPayload {
    task_name: string;
    task_description: string;
    due_date: string;
    priority: Priority;
    status: Status;
    assign_to?: number;
    project_id: number | null;
    tags: string[];
}

export interface UpdateTaskPayload extends NewTaskPayload {
    id: number;
}

const props = defineProps<{
    task?: Task | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{
    created: [payload: NewTaskPayload];
    updated: [payload: UpdateTaskPayload];
}>();

interface FormState {
    task_name: string;
    task_description: string;
    due_date: string | undefined;
    priority: Priority;
    status: Status;
    assignee: AssigneeOption | null;
    project: ProjectOption | null;
    tags: string[];
}

function defaultForm(): FormState {
    return {
        task_name: '',
        task_description: '',
        due_date: undefined,
        priority: 'Normal',
        status: 'Pending',
        assignee: null,
        project: null,
        tags: [],
    };
}

// TaskController@index currently returns due_date as 'MM/DD/YYYY'; the date picker needs ISO 'YYYY-MM-DD'.
function mdyToIso(mdy: string | null): string | undefined {
    const [month, day, year] = (mdy ?? '').split('/');

    return month && day && year ? `${year}-${month.padStart(2, '0')}-${day.padStart(2, '0')}` : undefined;
}

function formStateFromTask(task: Task): FormState {
    return {
        task_name: task.task_name,
        task_description: task.task_description,
        due_date: mdyToIso(task.due_date),
        priority: task.priority,
        status: task.status,
        assignee: task.assign_to ? { id: task.assign_to.id, name: task.assign_to.name, email: '' } : null,
        project: task.project ? projectOptionFor(task) : null,
        tags: [...(task.tags ?? [])],
    };
}

/**
 * The task's own project, even when it is archived and so missing from the open project options.
 * Its only known member then is the current assignee, which keeps the task editable.
 */
function projectOptionFor(task: Task): ProjectOption | null {
    if (!task.project) {
        return null;
    }

    return (
        page.props.projectOptions.find((option) => option.id === task.project?.id) ?? {
            id: task.project.id,
            name: task.project.name,
            members: task.assign_to ? [{ id: task.assign_to.id, name: task.assign_to.name, email: '' }] : [],
        }
    );
}

const isEditMode = computed(() => !!props.task?.id);

const page = usePage<SharedData>();
const isAdmin = computed(() => page.props.auth.user.user_role_id === 1);
const projectChoices = computed(() => {
    const current = form.project;

    return current && !page.props.projectOptions.some((option) => option.id === current.id)
        ? [current, ...page.props.projectOptions]
        : page.props.projectOptions;
});
const needsAssignee = computed(() => isAdmin.value || !!form.project);

/**
 * Pick a project, or none. The assignee must be one of its members, so default it to the current user when
 * they are a member and clear it otherwise.
 */
function selectProject(project: ProjectOption | null) {
    form.project = project;

    if (!project || project.members.some((member) => member.id === form.assignee?.id)) {
        return;
    }

    form.assignee = project.members.find((member) => member.id === page.props.auth.user.id) ?? null;
}

const form = reactive<FormState>(defaultForm());
const errors = reactive<Partial<Record<keyof FormState, string>>>({});

function clearErrors() {
    (Object.keys(errors) as (keyof FormState)[]).forEach((key) => delete errors[key]);
}

watch(open, (isOpen) => {
    if (isOpen) {
        Object.assign(form, props.task ? formStateFromTask(props.task) : defaultForm());
        clearErrors();
    }
});

function stripHtml(html: string): string {
    return html.replace(/<[^>]*>/g, '').trim();
}

function validate(): boolean {
    errors.task_name = form.task_name.trim() ? undefined : 'Task name is required.';
    errors.task_description = stripHtml(form.task_description) ? undefined : 'Task description is required.';
    errors.due_date = form.due_date ? undefined : 'Due date is required.';
    errors.priority = form.priority ? undefined : 'Priority is required.';
    errors.assignee = !needsAssignee.value || form.assignee ? undefined : 'Assignee is required.';

    return !Object.values(errors).some(Boolean);
}

function submitTask() {
    if (!validate() || !form.due_date) {
        return;
    }

    const basePayload: NewTaskPayload = {
        task_name: form.task_name.trim(),
        task_description: form.task_description,
        due_date: form.due_date,
        priority: form.priority,
        status: form.status,
        project_id: form.project?.id ?? null,
        tags: form.tags,
        ...(needsAssignee.value && form.assignee ? { assign_to: form.assignee.id } : {}),
    };

    if (isEditMode.value && props.task) {
        const payload: UpdateTaskPayload = { ...basePayload, id: props.task.id };

        useForm(payload as Record<string, any>).put(route('tasks.update', String(payload.id)));

        emit('updated', payload);
    } else {
        useForm(basePayload as Record<string, any>).post(route('tasks.store'))

        emit('created', basePayload);
    }

    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="h-[100dvh] max-h-[100dvh] content-start overflow-y-auto sm:h-auto sm:max-h-[90vh] sm:max-w-lg">
            <form class="space-y-6" @submit.prevent="submitTask">
                <DialogHeader>
                    <DialogTitle>{{ isEditMode ? 'Edit Task' : 'Create Task' }}</DialogTitle>
                    <DialogDescription>
                        {{
                            isEditMode
                                ? 'Update the details below and save your changes.'
                                : 'Fill out the details below to add a new task to your list.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="task_name">Task Name</Label>
                    <Input id="task_name" v-model="form.task_name" placeholder="e.g. Write project proposal" />
                    <InputError :message="errors.task_name" />
                </div>

                <div class="grid gap-2">
                    <Label for="task_description">Task Description</Label>
                    <RichTextEditor id="task_description" v-model="form.task_description" placeholder="Add more details..." />
                    <InputError :message="errors.task_description" />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label>Due Date</Label>
                        <DatePicker v-model="form.due_date" />
                        <InputError :message="errors.due_date" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Priority Level</Label>
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button type="button" variant="outline" class="w-full justify-between">
                                    <span class="flex items-center gap-x-2">
                                        <Flag :class="`${priorityColorClass(form.priority)} size-4`" />
                                        {{ form.priority }}
                                    </span>
                                    <ChevronDown class="size-4 opacity-50" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent class="w-[--radix-dropdown-menu-trigger-width]" align="start">
                                <DropdownMenuRadioGroup
                                    :model-value="form.priority"
                                    @update:model-value="(value) => (form.priority = value as Priority)"
                                >
                                    <DropdownMenuRadioItem v-for="option in PRIORITY_OPTIONS" :key="option" :value="option">
                                        <Flag :class="`${priorityColorClass(option)} mr-2 size-4`" />
                                        {{ option }}
                                    </DropdownMenuRadioItem>
                                </DropdownMenuRadioGroup>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <InputError :message="errors.priority" />
                    </div>
                </div>

                <div v-if="projectChoices.length || form.project" class="grid gap-2">
                    <Label>Project</Label>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button type="button" variant="outline" class="w-full justify-between">
                                <span class="flex items-center gap-x-2">
                                    <FolderKanban class="size-4" />
                                    {{ form.project?.name ?? 'No project' }}
                                </span>
                                <ChevronDown class="size-4 opacity-50" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent class="w-[--radix-dropdown-menu-trigger-width]" align="start">
                            <DropdownMenuRadioGroup
                                :model-value="form.project ? String(form.project.id) : 'none'"
                                @update:model-value="(value) => selectProject(projectChoices.find((option) => String(option.id) === value) ?? null)"
                            >
                                <DropdownMenuRadioItem value="none">No project</DropdownMenuRadioItem>
                                <DropdownMenuRadioItem v-for="option in projectChoices" :key="option.id" :value="String(option.id)">
                                    {{ option.name }}
                                </DropdownMenuRadioItem>
                            </DropdownMenuRadioGroup>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <div class="grid gap-2">
                    <Label>Tags</Label>
                    <TagInput v-model="form.tags" :suggestions="page.props.tagOptions" />
                </div>

                <div v-if="needsAssignee" class="grid gap-2">
                    <Label>Assign To</Label>
                    <DropdownMenu v-if="form.project">
                        <DropdownMenuTrigger as-child>
                            <Button type="button" variant="outline" class="w-full justify-between font-normal">
                                <span :class="form.assignee ? '' : 'text-muted-foreground'">{{ form.assignee?.name ?? 'Select a member' }}</span>
                                <ChevronDown class="size-4 opacity-50" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent class="w-[--radix-dropdown-menu-trigger-width]" align="start">
                            <DropdownMenuRadioGroup
                                :model-value="form.assignee ? String(form.assignee.id) : ''"
                                @update:model-value="(value) => (form.assignee = form.project?.members.find((member) => String(member.id) === value) ?? null)"
                            >
                                <DropdownMenuRadioItem v-for="member in form.project.members" :key="member.id" :value="String(member.id)">
                                    {{ member.name }}
                                </DropdownMenuRadioItem>
                            </DropdownMenuRadioGroup>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <AssigneeSearchSelect v-else v-model="form.assignee" />
                    <InputError :message="errors.assignee" />
                </div>

                <div class="grid gap-2">
                    <Label>Status</Label>
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button type="button" variant="outline" class="w-full justify-between">
                                <span :class="statusBadgeClass(form.status)">{{ form.status }}</span>
                                <ChevronDown class="size-4 opacity-50" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent class="w-[--radix-dropdown-menu-trigger-width]" align="start">
                            <DropdownMenuRadioGroup :model-value="form.status" @update:model-value="(value) => (form.status = value as Status)">
                                <DropdownMenuRadioItem v-for="option in STATUS_OPTIONS" :key="option" :value="option">
                                    <span :class="statusBadgeClass(option)">{{ option }}</span>
                                </DropdownMenuRadioItem>
                            </DropdownMenuRadioGroup>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">Cancel</Button>
                    </DialogClose>
                    <Button type="submit">{{ isEditMode ? 'Save Changes' : 'Create Task' }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
