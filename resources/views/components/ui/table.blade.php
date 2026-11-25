{{--
    Table frame: a card surface that scrolls sideways on narrow screens.

      <x-ui.table>
          <x-slot:head>
              <tr>
                  <x-ui.table.heading>{{ __('Name') }}</x-ui.table.heading>
              </tr>
          </x-slot:head>

          <x-ui.table.row>
              <x-ui.table.cell>…</x-ui.table.cell>
          </x-ui.table.row>
      </x-ui.table>
--}}
@props(['stickyHead' => false, 'stacked' => false, 'label' => null])

<div {{ $attributes->class(['ui-table rounded-xl bg-white ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800', 'ui-table-stacked' => $stacked]) }}>
    @isset($toolbar)
        <div class="border-b border-slate-200 dark:border-slate-800">{{ $toolbar }}</div>
    @endisset
    <div @class(['ui-table-scroll overflow-x-auto', 'rounded-[inherit]' => !isset($toolbar) && !isset($footer)])>
    <table role="table" @if($label) aria-label="{{ $label }}" @endif class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
        @isset($head)
            <thead @class([
                'bg-slate-50 text-start text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-800/60 dark:text-slate-400',
                'sticky top-0 z-10' => $stickyHead,
            ]) role="rowgroup">
                {{ $head }}
            </thead>
        @endisset

        <tbody role="rowgroup" class="divide-y divide-slate-100 dark:divide-slate-800">
            {{ $slot }}
        </tbody>
    </table>
    </div>
    @isset($footer)
        <div class="border-t border-slate-200 px-3 py-2 dark:border-slate-800 print:hidden">{{ $footer }}</div>
    @endisset
</div>
