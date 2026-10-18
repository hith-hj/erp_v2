<dialog data-confirmation-dialog aria-labelledby="confirmation-title" aria-describedby="confirmation-message"
        class="m-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
    <h2 id="confirmation-title" class="text-lg font-semibold">{{ __('Confirm action') }}</h2>
    <p id="confirmation-message" data-confirmation-message class="mt-3 text-sm text-slate-600 dark:text-slate-300"></p>
    <div class="mt-6 flex justify-end gap-3">
        <x-ui.button type="button" variant="secondary" data-confirmation-cancel autofocus>{{ __('Cancel') }}</x-ui.button>
        <x-ui.button type="button" variant="danger" data-confirmation-accept>{{ __('Confirm') }}</x-ui.button>
    </div>
</dialog>
