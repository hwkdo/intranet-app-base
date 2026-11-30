@php
    /** @var \Illuminate\Support\Collection<int, \Hwkdo\IntranetAppBase\Data\NotificationTypeDefinition> $bulkDefinitions */
    $bulkDefinitions = $bulkDefinitions ?? collect();
    $bulkAppIdentifier = $bulkAppIdentifier ?? null;
    $showEnabledActions = $showEnabledActions ?? false;
    $bulkActions = $this->channelBulkActions($bulkDefinitions);
    $bulkCount = $bulkDefinitions->count();
@endphp

@if($bulkCount > 0)
    <div class="flex flex-col gap-2">
        @if(trim($this->searchTerm) !== '')
            <p class="text-xs font-medium text-slate-600 dark:text-white/70">Für {{ $bulkCount }} Treffer</p>
        @endif

        <div class="flex flex-wrap items-center gap-1.5">
            @foreach($bulkActions as $bulkAction)
                @php
                    $bulkLabel = $bulkAction['allSet']
                        ? 'Alle '.$bulkAction['shortLabel'].' entfernen'
                        : 'Alle '.$bulkAction['shortLabel'].' setzen';
                    $bulkDisabled = $bulkAction['disabled'];
                    $bulkClasses = 'inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#073070]';
                    $bulkClasses .= $bulkDisabled
                        ? ' cursor-not-allowed bg-white/60 text-[#073070]/50 ring-1 ring-[#d0e3f9] dark:bg-white/5 dark:text-white/40 dark:ring-white/10'
                        : ' bg-white/80 text-[#073070] ring-1 ring-[#d0e3f9] hover:bg-[#073070] hover:text-white dark:bg-white/10 dark:text-white dark:ring-white/15 dark:hover:bg-white dark:hover:text-[#073070]';
                @endphp
                @if($bulkDisabled && filled($bulkAction['reason']))
                    <flux:tooltip position="top">
                        <span class="inline-flex cursor-help">
                            <button type="button" disabled class="{{ $bulkClasses }}">
                                {{ $bulkLabel }}
                            </button>
                        </span>
                        <flux:tooltip.content class="max-w-xs">
                            {{ $bulkAction['reason'] }}
                        </flux:tooltip.content>
                    </flux:tooltip>
                @else
                    <button
                        type="button"
                        wire:click="applyChannelBulk('{{ $bulkAction['key'] }}', @js($bulkAppIdentifier))"
                        wire:loading.attr="disabled"
                        wire:target="applyChannelBulk,setVisibleEnabled"
                        class="{{ $bulkClasses }}"
                    >
                        {{ $bulkLabel }}
                    </button>
                @endif
            @endforeach

            @if($showEnabledActions)
                <span class="mx-1 hidden h-6 w-px bg-[#d0e3f9] sm:block dark:bg-white/15" aria-hidden="true"></span>
                <button
                    type="button"
                    wire:click="setVisibleEnabled(true)"
                    wire:loading.attr="disabled"
                    wire:target="applyChannelBulk,setVisibleEnabled"
                    class="inline-flex items-center rounded-full bg-white/80 px-3 py-1 text-xs font-semibold text-[#073070] ring-1 ring-[#d0e3f9] transition hover:bg-[#073070] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#073070] dark:bg-white/10 dark:text-white dark:ring-white/15 dark:hover:bg-white dark:hover:text-[#073070]"
                >
                    Alle an
                </button>
                <button
                    type="button"
                    wire:click="setVisibleEnabled(false)"
                    wire:loading.attr="disabled"
                    wire:target="applyChannelBulk,setVisibleEnabled"
                    class="inline-flex items-center rounded-full bg-white/80 px-3 py-1 text-xs font-semibold text-[#073070] ring-1 ring-[#d0e3f9] transition hover:bg-[#073070] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#073070] dark:bg-white/10 dark:text-white dark:ring-white/15 dark:hover:bg-white dark:hover:text-[#073070]"
                >
                    Alle aus
                </button>
            @endif
        </div>
    </div>
@endif
