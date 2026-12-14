<script lang="ts" setup>
import { PageHeader } from '@/Components/ui-custom/page-header'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select'
import { Switch } from '@/Components/ui/switch'
import { Head, router, useForm } from '@inertiajs/vue3'
import { AlarmClockCheck, LockKeyhole, MousePointerClick, TimerReset } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import moment from 'moment/min/moment-with-locales'
import { ref, watch } from 'vue'

const props = defineProps<{
    stopBreakAutomatic?: string
    stopBreakAutomaticActivationTime?: string
    stopWorkTimeReset?: number
    stopBreakTimeReset?: number
    automaticTimer: boolean
    automaticTimerIdleMinutes: number
    automaticTimerApps: Record<string, string>
    apps: { identifier: string; name: string }[]
}>()

const form = useForm({
    stopBreakAutomatic: props.stopBreakAutomatic ?? '',
    stopBreakAutomaticActivationTime: props.stopBreakAutomaticActivationTime ?? '',
    stopWorkTimeReset: props.stopWorkTimeReset?.toString() ?? '0',
    stopBreakTimeReset: props.stopBreakTimeReset?.toString() ?? '0',
    automaticTimer: props.automaticTimer,
    automaticTimerIdleMinutes: props.automaticTimerIdleMinutes.toString(),
    automaticTimerApps: { ...props.automaticTimerApps }
})

// Enabled apps first; the order stays fixed while the page is open
const sortedApps = [...props.apps].sort(
    (a, b) => Number(b.identifier in props.automaticTimerApps) - Number(a.identifier in props.automaticTimerApps)
)

const setAppMode = (identifier: string, mode: string) => {
    const apps = { ...form.automaticTimerApps }
    if (mode === 'off') {
        delete apps[identifier]
    } else {
        apps[identifier] = mode
    }
    form.automaticTimerApps = apps
}

const submit = () => {
    router.flushAll()
    form.patch(route('settings.start-stop.update'), {
        preserveScroll: true,
        preserveState: true
    })
}

const stopBreakAutomatikCheck = ref(props.stopBreakAutomatic !== null)
const stopBreakAutomatikActivationCheck = ref(props.stopBreakAutomaticActivationTime !== null)
const stopTimeResetCheck = ref(!!(props.stopWorkTimeReset || props.stopBreakTimeReset))

const debouncedSubmit = useDebounceFn(submit, 500)
watch(
    () => [
        form.stopBreakTimeReset,
        form.stopBreakAutomatic,
        form.stopBreakAutomaticActivationTime,
        form.stopWorkTimeReset,
        form.automaticTimer,
        form.automaticTimerIdleMinutes,
        form.automaticTimerApps
    ],
    debouncedSubmit,
    { deep: true }
)
watch(stopBreakAutomatikCheck, () => {
    if (stopBreakAutomatikCheck.value === false) {
        form.stopBreakAutomatic = ''
        stopBreakAutomatikActivationCheck.value = false
    }
})
watch(stopBreakAutomatikActivationCheck, () => {
    if (stopBreakAutomatikActivationCheck.value === false) {
        form.stopBreakAutomaticActivationTime = ''
    }
})
watch(stopTimeResetCheck, () => {
    if (stopTimeResetCheck.value === false) {
        form.stopWorkTimeReset = '0'
        form.stopBreakTimeReset = '0'
    }
})
</script>

<template>
    <Head title="Settings - Start/Stop" />
    <PageHeader :title="$t('app.auto start/break')" />
    <div>
        <div class="mb-4 flex items-start gap-x-4 border-b py-4 pb-8" v-if="$page.props.environment === 'Darwin'">
            <MousePointerClick />
            <div class="flex-1 space-y-1">
                <div class="flex items-center gap-10">
                    <div class="flex-1 space-y-1">
                        <p class="text-sm leading-none font-medium">
                            {{ $t('app.automatic timer') }}
                        </p>
                        <p class="text-muted-foreground text-sm">
                            {{
                                $t(
                                    'app.starts a break when you lock the computer or stop using keyboard and mouse, and resumes work when you return.'
                                )
                            }}
                        </p>
                    </div>
                    <Switch v-model="form.automaticTimer" />
                </div>
                <template v-if="form.automaticTimer">
                    <div class="mt-4 flex items-center justify-between gap-4">
                        <p class="text-sm leading-none">{{ $t('app.start break without activity after:') }}</p>
                        <Select v-model="form.automaticTimerIdleMinutes">
                            <SelectTrigger class="w-1/2">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    :key="minutes"
                                    :value="minutes.toString()"
                                    v-for="minutes in [5, 10, 15, 20, 30, 45, 60]"
                                >
                                    {{ minutes }} {{ $t('app.minutes') }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <p class="text-muted-foreground pt-4 text-xs italic">
                        {{ $t('app.choose which apps start your day and which only resume work after a break.') }}
                    </p>
                    <div class="max-h-72 space-y-2 overflow-y-auto pt-2">
                        <div
                            :key="app.identifier"
                            class="flex items-center justify-between gap-4"
                            v-for="app in sortedApps"
                        >
                            <bdi class="truncate text-sm">{{ app.name }}</bdi>
                            <Select
                                :model-value="form.automaticTimerApps[app.identifier] ?? 'off'"
                                @update:model-value="setAppMode(app.identifier, String($event))"
                            >
                                <SelectTrigger class="w-1/2 shrink-0">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="off">{{ $t('app.ignore') }}</SelectItem>
                                    <SelectItem value="start">{{ $t('app.start and resume') }}</SelectItem>
                                    <SelectItem value="resume">{{ $t('app.only resume') }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </template>
            </div>
        </div>
        <div class="flex items-start gap-x-4 py-4" v-if="!form.automaticTimer">
            <LockKeyhole />
            <div class="flex-1 space-y-1">
                <div class="flex items-center gap-10">
                    <div class="flex-1 space-y-1">
                        <p class="text-sm leading-none font-medium">
                            {{ $t('app.auto start/break') }}
                        </p>
                        <p class="text-muted-foreground text-sm">
                            {{
                                $t(
                                    'app.when the computer is locked, the working time can be automatically stopped, or the break can be started.'
                                )
                            }}
                        </p>
                    </div>
                    <Switch v-model="stopBreakAutomatikCheck" />
                </div>

                <Select v-if="stopBreakAutomatikCheck" v-model="form.stopBreakAutomatic">
                    <SelectTrigger class="ms-auto mt-4 w-1/2">
                        <SelectValue :placeholder="$t('app.action')" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="stop">
                            {{ $t('app.stop working time') }}
                        </SelectItem>
                        <SelectItem value="break">
                            {{ $t('app.start break') }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </div>
        <div class="flex items-start gap-x-4 py-4" v-if="stopBreakAutomatikCheck && !form.automaticTimer">
            <AlarmClockCheck />
            <div class="flex-1 space-y-1">
                <div class="flex items-center gap-10">
                    <div class="flex-1 space-y-1">
                        <p class="text-sm leading-none font-medium">
                            {{ $t('app.activate based on time') }}
                        </p>
                        <p class="text-muted-foreground text-sm">
                            {{ $t('app.the auto start/break feature will only be activated at a specified time.') }}
                        </p>
                    </div>
                    <Switch v-model="stopBreakAutomatikActivationCheck" />
                </div>

                <Select v-model="form.stopBreakAutomaticActivationTime">
                    <SelectTrigger class="ms-auto mt-4 w-1/2" v-if="stopBreakAutomatikActivationCheck">
                        <SelectValue :placeholder="$t('app.time')" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :key="hour" :value="`${hour + 12}`" v-for="hour in 11">
                            {{
                                $t('app.from :time', {
                                    time: moment(hour + 12, 'HH').format('LT')
                                })
                            }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <div
                    class="text-muted-foreground ms-auto w-1/2 text-xs italic"
                    v-if="stopBreakAutomatikActivationCheck && form.stopBreakAutomaticActivationTime"
                >
                    {{
                        $t('app.the automatic system is active until :time on the following day.', {
                            time: moment(5, 'H').format('LT')
                        })
                    }}
                </div>
            </div>
        </div>
        <div class="mt-4 flex items-start gap-x-4 border-t py-4 pt-8">
            <TimerReset class="rtl:-scale-x-100" />
            <div class="flex-1 space-y-1">
                <div class="flex items-center gap-10">
                    <div class="flex-1 space-y-1">
                        <p class="text-sm leading-none font-medium">
                            {{ $t('app.forgotten stop') }}
                        </p>
                        <p class="text-muted-foreground text-sm">
                            {{
                                $t(
                                    'app.if you forget to stop the working or break time, it will be automatically stopped retroactively.'
                                )
                            }}
                        </p>
                    </div>
                    <Switch v-model="stopTimeResetCheck" />
                </div>
                <p class="text-muted-foreground my-2 text-xs italic">
                    {{
                        $t(
                            'app.if an absence exceeds the configured time, the working or break time will be stopped retroactively.'
                        )
                    }}
                </p>
                <div class="mt-4 flex gap-4" v-if="stopTimeResetCheck">
                    <div class="flex-1">
                        <p class="mb-2 text-sm leading-none">
                            {{ $t('app.stop working time after:') }}
                        </p>
                        <Select v-model="form.stopWorkTimeReset">
                            <SelectTrigger class="w-full">
                                <SelectValue placeholder="Zeit" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="0">
                                    {{ $t('app.never') }}
                                </SelectItem>
                                <SelectItem value="5">
                                    5
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="10">
                                    10
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="20">
                                    20
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="30">
                                    30
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="40">
                                    40
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="50">
                                    50
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="60">
                                    1:00
                                    {{ $t('app.hour') }}
                                </SelectItem>
                                <SelectItem value="90">
                                    1:30
                                    {{ $t('app.hour') }}
                                </SelectItem>
                                <SelectItem value="120">
                                    2:00
                                    {{ $t('app.hours') }}
                                </SelectItem>
                                <SelectItem value="150">
                                    2:30
                                    {{ $t('app.hours') }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="flex-1">
                        <p class="mb-2 text-sm leading-none">
                            {{ $t('app.stop break time after:') }}
                        </p>
                        <Select v-model="form.stopBreakTimeReset">
                            <SelectTrigger class="w-full">
                                <SelectValue placeholder="Zeit" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="0">
                                    {{ $t('app.never') }}
                                </SelectItem>
                                <SelectItem value="5">
                                    5
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="10">
                                    10
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="20">
                                    20
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="30">
                                    30
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="40">
                                    40
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="50">
                                    50
                                    {{ $t('app.minutes') }}
                                </SelectItem>
                                <SelectItem value="60">
                                    1:00
                                    {{ $t('app.hour') }}
                                </SelectItem>
                                <SelectItem value="90">
                                    1:30
                                    {{ $t('app.hour') }}
                                </SelectItem>
                                <SelectItem value="120">
                                    2:00
                                    {{ $t('app.hours') }}
                                </SelectItem>
                                <SelectItem value="150">
                                    2:30
                                    {{ $t('app.hours') }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
