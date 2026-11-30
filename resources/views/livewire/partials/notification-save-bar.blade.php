<div class="glass-card sticky bottom-4 z-20 flex flex-wrap items-center justify-between gap-3 px-4 py-3 shadow-lg shadow-[#073070]/10" style="--glass-opacity: 0.92">
    <div class="flex items-center gap-2.5">
        @if ($this->preferencesDirty())
            <span class="size-2.5 shrink-0 rounded-full bg-[#073070] dark:bg-[#d0e3f9]"></span>
            <span class="text-sm font-medium text-[#073070] dark:text-white">Ungespeicherte Änderungen</span>
        @else
            <flux:icon icon="check-circle" variant="mini" class="text-[#073070] dark:text-[#d0e3f9]" />
            <span class="text-sm text-slate-600 dark:text-white/70">Alle Änderungen sind gespeichert.</span>
        @endif
    </div>

    <div class="flex items-center gap-2">
        @if ($this->preferencesDirty())
            <flux:button variant="ghost" size="sm" wire:click="discard">Verwerfen</flux:button>
        @endif
        <flux:button variant="primary" size="sm" icon="check" kbd="Strg+S" wire:click="save" :disabled="! $this->preferencesDirty()">
            Speichern
        </flux:button>
    </div>
</div>
