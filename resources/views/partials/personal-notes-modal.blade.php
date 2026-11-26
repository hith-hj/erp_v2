<div x-data="personalNotes(@js(['url' => route('tenant.notes.index'), 'csrf' => csrf_token(), 'today' => \App\Support\WorkspaceTime::now()->toDateString(), 'saved' => __('Personal note saved.'), 'failed' => __('Unable to load notes. Try again.')]))" x-on:open-personal-notes.window="launch($event.detail?.id)">
<x-ui.modal name="personal-notes" :title="__('My notes')" :subtitle="__('Private notes and reminders, visible only to you in this database.')" width="sm:max-w-6xl">
    <div class="space-y-4">
        
        <div x-show="!form" class="space-y-4">
            <div class="flex flex-wrap items-end justify-around gap-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60">
                <div class="w-full sm:w-44"><x-ui.select id="personal-notes-status" :label="__('Status')" :options="['active' => __('Active'), 'completed' => __('Completed'), 'cancelled' => __('Cancelled'), 'all' => __('All')]" x-model="status" x-on:change="load(1)" x-bind:disabled="busy"/></div>
                <div class="flex gap-1 rounded-lg border border-slate-200 p-1 dark:border-slate-700" role="group" aria-label="{{ __('Notes view') }}">
                    <x-ui.button type="button" variant="ghost" x-on:click="changeView('list')" x-bind:aria-pressed="view === 'list'" x-bind:disabled="busy" x-bind:class="view === 'list' ? 'bg-primary/10 text-accent' : ''"><i class="bi bi-list-ul" aria-hidden="true"></i>{{ __('List') }}</x-ui.button>
                    <x-ui.button type="button" variant="ghost" x-on:click="changeView('calendar')" x-bind:aria-pressed="view === 'calendar'" x-bind:disabled="busy" x-bind:class="view === 'calendar' ? 'bg-primary/10 text-accent' : ''"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ __('Calendar') }}</x-ui.button>
                </div>
                <x-ui.button type="button" x-on:click="create()" x-bind:disabled="busy">{{ __('New personal note') }}</x-ui.button>
                <div>
                    <p x-show="error" x-text="error" role="alert" class="whitespace-pre-line text-sm text-red-600 dark:text-red-400"></p>
                    <p x-show="notice" x-text="notice" role="status" class="text-sm text-emerald-600"></p>
                    <p x-show="busy" role="status" class="text-sm text-slate-500">{{ __('Loading…') }}</p>
                </div>
            </div>
            <div class="grid min-h-0 gap-4" x-bind:class="view === 'calendar' ? 'md:grid-cols-2 md:h-[min(26rem,calc(100dvh-16rem))] md:min-h-80' : ''">
            <div x-show="view === 'calendar'" class="flex min-h-0 flex-col gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                <div class="flex shrink-0 items-center justify-between gap-3">
                    <x-ui.button type="button" variant="ghost" x-on:click="changeMonth(-1)" x-bind:disabled="busy">{{ __('Previous') }}</x-ui.button>
                    <h3 class="font-semibold" x-text="monthLabel"></h3>
                    <x-ui.button type="button" variant="ghost" x-on:click="changeMonth(1)" x-bind:disabled="busy">{{ __('Next') }}</x-ui.button>
                </div>
                <div class="grid min-h-0 flex-1 grid-cols-7 gap-1 text-center">
                    <template x-for="(weekday, index) in weekdays" :key="index"><span class="py-1 text-xs font-medium text-slate-500" x-text="weekday"></span></template>
                    <template x-for="day in days" :key="day.key">
                        <button type="button" x-bind:disabled="!day.date || busy" x-on:click="selectDay(day.date)" x-bind:aria-pressed="selectedDay === day.date" x-bind:aria-label="day.date" class="relative flex min-h-9 flex-col items-center justify-center rounded-lg border p-1 text-sm transition" x-bind:class="!day.date ? 'invisible' : selectedDay === day.date ? 'border-primary bg-primary text-primary-fg' : day.date === @js(\App\Support\WorkspaceTime::now()->toDateString()) ? 'border-primary bg-primary/10 font-bold' : 'border-transparent hover:bg-slate-100 dark:hover:bg-slate-800'">
                            <span x-text="day.number"></span><span x-show="calendar[day.date]" x-text="calendar[day.date]" class="rounded-full bg-slate-200 px-1.5 text-xs text-slate-700 dark:bg-slate-700 dark:text-slate-200"></span>
                        </button>
                    </template>
                </div>
                <div class="flex shrink-0 items-center justify-between gap-2 text-sm text-slate-500"><span x-text="selectedDay || monthLabel"></span><button type="button" x-show="selectedDay" x-on:click="selectDay(selectedDay)" x-bind:disabled="busy" class="text-accent underline">{{ __('Show full month') }}</button></div>
            </div>
            <div class="flex min-h-0 flex-col gap-3">
            <div class="min-h-0 space-y-3 overflow-y-auto overscroll-contain pe-1" tabindex="0" role="region" aria-label="{{ __('My notes') }}" x-bind:class="view === 'calendar' ? 'max-h-[40vh] md:max-h-none md:flex-1' : 'max-h-[50vh]'">
                <template x-for="note in records" :key="note.id">
                    <article class="flex items-start gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                        <button type="button" x-on:click="edit(note.id)" x-bind:disabled="busy" class="min-w-0 flex-1 rounded-lg p-1 text-start hover:bg-slate-50 focus-visible:outline-primary dark:hover:bg-slate-800">
                            <div class="flex items-center gap-4">
                                <span class="block wrap-break-word font-semibold" x-text="note.name" x-bind:class="note.status === 'completed' ? 'text-slate-500 line-through' : ''"></span>

                                <span class="mt-3 flex flex-wrap items-center gap-3 text-xs">
                                    <span class="inline-flex items-center gap-1 text-slate-500">
                                        <i class="bi bi-calendar-event" aria-hidden="true"></i>
                                        <span x-text="note.reminder_date"></span>
                                    </span>
                                    <span class="rounded-full px-2 py-0.5" x-bind:class="note.status === 'completed' ? 'bg-emerald-500/10 text-emerald-600' : note.status === 'cancelled' ? 'bg-slate-500/10 text-slate-500' : 'bg-primary/10 text-accent'" 
                                    x-text="@js(['active' => __('Active'), 'completed' => __('Completed'), 'cancelled' => __('Cancelled')])[note.status]"></span>
                                </span>
                            </div>
                            
                            <span class="mt-1 block line-clamp-2 whitespace-pre-wrap wrap-break-word text-sm text-slate-500" x-text="note.description"></span>
                            
                        </button>
                        <div class="flex shrink-0 flex-col gap-1 sm:flex-row">
                            <button type="button" x-show="note.status === 'active'" x-on:click="save('complete', note)" x-bind:disabled="busy" class="rounded-lg p-2 text-emerald-600 hover:bg-emerald-500/10" title="{{ __('Complete note') }}" aria-label="{{ __('Complete note') }}"><i class="bi bi-check2-circle" aria-hidden="true"></i></button>
                            <button type="button" x-on:click="deleteTarget = note" x-bind:disabled="busy" class="rounded-lg p-2 text-red-600 hover:bg-red-500/10" title="{{ __('Delete note') }}" aria-label="{{ __('Delete note') }}"><i class="bi bi-trash3" aria-hidden="true"></i></button>
                        </div>
                    </article>
                </template>
                <p x-show="!busy && !records.length" class="p-5 text-center text-sm text-slate-500">{{ __('No personal notes here yet.') }}</p>
            </div>
            <div x-show="deleteTarget" class="shrink-0 space-y-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm dark:border-red-900 dark:bg-red-950/30" role="alert">
                <p>{{ __('Delete this personal note?') }} <strong x-text="deleteTarget?.name"></strong></p>
                <div class="flex gap-2"><x-ui.button type="button" variant="danger" x-on:click="save('delete', deleteTarget)" x-bind:disabled="busy">{{ __('Delete note') }}</x-ui.button><x-ui.button type="button" variant="ghost" x-on:click="deleteTarget = null" x-bind:disabled="busy">{{ __('Cancel') }}</x-ui.button></div>
            </div>
            <div x-show="lastPage > 1" class="flex shrink-0 items-center gap-3">
                <x-ui.button type="button" variant="secondary" x-on:click="load(page - 1)" x-bind:disabled="busy || page <= 1">{{ __('Previous') }}</x-ui.button>
                <span class="text-sm" x-text="page + ' / ' + lastPage"></span>
                <x-ui.button type="button" variant="secondary" x-on:click="load(page + 1)" x-bind:disabled="busy || page >= lastPage">{{ __('Next') }}</x-ui.button>
            </div>
            </div>
            </div>
        </div>
        <template x-if="form">
            <form x-on:submit.prevent="save()" class="space-y-4">
                <x-ui.input id="personal-note-name" :label="__('Note name')" x-model="form.name" maxlength="150" required x-bind:readonly="form.status !== 'active'"/>
                <div><label for="personal-note-description" class="mb-2 block text-sm font-medium">{{ __('Description') }}</label><textarea id="personal-note-description" x-model="form.description" rows="5" maxlength="5000" required x-bind:readonly="form.status !== 'active'" class="w-full rounded-lg border border-slate-300 bg-white p-3 text-sm dark:border-slate-700 dark:bg-slate-800"></textarea></div>
                <x-ui.input id="personal-note-date" type="date" :label="__('Reminder date')" x-model="form.reminder_date" required x-bind:readonly="form.status !== 'active'"/>
                <p class="text-xs text-slate-500">{{ __('Reminder dates use the workspace timezone. Missed dates are delivered on the next scheduler run.') }} <span dir="ltr">{{ \App\Support\WorkspaceTime::zone() }}</span></p>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" x-show="form.status === 'active'" x-bind:disabled="busy">{{ __('Save note') }}</x-ui.button>
                    <x-ui.button type="button" variant="ghost" x-on:click="form = null; error = ''" x-bind:disabled="busy">{{ __('Back') }}</x-ui.button>
                </div>
            </form>
        </template>
    </div>
</x-ui.modal>
</div>
