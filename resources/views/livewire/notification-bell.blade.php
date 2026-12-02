@php
    $unreadCount = $this->unreadCount;
    $groups = $this->notificationGroups;
    $showsAll = $filter === \Hwkdo\IntranetAppBase\Livewire\NotificationBell::FILTER_ALL;

    $pillBase = 'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#073070] dark:focus-visible:outline-white';
    $pillActive = 'bg-[#073070] text-white shadow-md shadow-[#073070]/25';
    $pillInactive = 'bg-white/80 text-[#073070] ring-1 ring-[#d0e3f9] hover:bg-[#d0e3f9]/60 dark:bg-white/10 dark:text-white dark:ring-white/15 dark:hover:bg-white/20';
@endphp

<div>
    <flux:dropdown position="bottom" align="end">
        <flux:button
            variant="subtle"
            square
            aria-label="Benachrichtigungen{{ $unreadCount > 0 ? ' ('.$unreadCount.' ungelesen)' : '' }}"
            class="relative text-[#073070]! dark:text-white!"
        >
            <flux:icon.bell variant="mini" />
            @if ($unreadCount > 0)
                <span class="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-semibold text-white ring-2 ring-[#a0c7f2] dark:ring-[#073070]">
                    {{ $unreadCount > 9 ? '9+' : $unreadCount }}
                </span>
            @endif
        </flux:button>

        <flux:popover class="w-[26rem] max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-2xl! border-[#d0e3f9]! bg-white! p-0 shadow-xl! shadow-[#073070]/20! dark:border-white/10! dark:bg-[#04214e]!">
            <div class="flex max-h-[min(36rem,calc(100vh-6rem))] flex-col">
                <div class="hwk-hero relative shrink-0 overflow-hidden px-4 py-3.5 text-white">
                    <div class="pointer-events-none absolute -top-10 -right-8 size-28 rounded-full bg-[#a0c7f2]/40 blur-2xl"></div>
                    <div class="relative flex items-center gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/15">
                            <flux:icon.bell variant="mini" class="size-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="text-base font-semibold">Benachrichtigungen</div>
                            <div class="text-xs text-[#d0e3f9]/90">
                                @if ($unreadCount === 0)
                                    Sie sind auf dem neuesten Stand.
                                @elseif ($unreadCount === 1)
                                    1 ungelesene Benachrichtigung
                                @else
                                    {{ $unreadCount }} ungelesene Benachrichtigungen
                                @endif
                            </div>
                        </div>
                        <a
                            href="{{ route('settings.notifications') }}"
                            wire:navigate
                            title="Benachrichtigungen einstellen"
                            aria-label="Benachrichtigungen einstellen"
                            class="flex size-8 shrink-0 items-center justify-center rounded-lg text-[#d0e3f9] transition hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-white"
                        >
                            <flux:icon.cog-6-tooth variant="mini" class="size-5" />
                        </a>
                    </div>
                </div>

                <div class="flex shrink-0 items-center justify-between gap-2 border-b border-[#d0e3f9] px-4 py-2.5 dark:border-white/10">
                    <div class="flex items-center gap-1.5" role="group" aria-label="Anzeige filtern">
                        <button
                            type="button"
                            wire:click="setFilter('unread')"
                            aria-pressed="{{ $showsAll ? 'false' : 'true' }}"
                            class="{{ $pillBase }} {{ $showsAll ? $pillInactive : $pillActive }}"
                        >
                            Ungelesen
                            @if ($unreadCount > 0)
                                <span class="rounded-full px-1.5 text-[10px] leading-4 {{ $showsAll ? 'bg-[#073070]/10 dark:bg-white/15' : 'bg-white/20' }}">
                                    {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                                </span>
                            @endif
                        </button>
                        <button
                            type="button"
                            wire:click="setFilter('all')"
                            aria-pressed="{{ $showsAll ? 'true' : 'false' }}"
                            class="{{ $pillBase }} {{ $showsAll ? $pillActive : $pillInactive }}"
                        >
                            Alle
                        </button>
                    </div>

                    @if ($unreadCount > 0)
                        <button
                            type="button"
                            wire:click="markAllAsRead"
                            wire:loading.attr="disabled"
                            wire:target="markAllAsRead"
                            class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-[#073070] transition hover:bg-[#d0e3f9]/60 disabled:opacity-50 dark:text-[#d0e3f9] dark:hover:bg-white/10"
                        >
                            <flux:icon.check variant="micro" />
                            Alle gelesen
                        </button>
                    @endif
                </div>

                <div
                    class="min-h-0 flex-1 overflow-y-auto overscroll-contain transition-opacity"
                    wire:loading.class="opacity-60"
                    wire:target="setFilter, loadMore, markAllAsRead"
                >
                    @forelse ($groups as $groupLabel => $items)
                        <div wire:key="notification-group-{{ $groupLabel }}">
                            <div class="sticky top-0 z-10 bg-white/95 px-4 py-1.5 text-[11px] font-semibold tracking-[0.15em] text-[#456494] uppercase backdrop-blur dark:bg-[#04214e]/95 dark:text-[#d0e3f9]/70">
                                {{ $groupLabel }}
                            </div>

                            <ul class="divide-y divide-[#d0e3f9]/70 dark:divide-white/10">
                                @foreach ($items as $item)
                                    <li
                                        wire:key="notification-{{ $item['id'] }}"
                                        class="group relative flex items-start gap-1 pe-2 transition hover:bg-[#d0e3f9]/40 dark:hover:bg-white/5 {{ $item['unread'] ? 'bg-[#d0e3f9]/20 dark:bg-white/[0.04]' : '' }}"
                                    >
                                        <a
                                            href="{{ $item['url'] ?? '#' }}"
                                            wire:click.prevent="open('{{ $item['id'] }}')"
                                            class="flex min-w-0 flex-1 items-start gap-3 py-3 ps-4 pe-1 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#073070] dark:focus-visible:outline-white"
                                        >
                                            <span class="relative flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#073070]/10 text-[#073070] dark:bg-white/10 dark:text-white">
                                                <flux:icon :name="$item['icon']" variant="mini" class="size-5" />
                                                @if ($item['unread'])
                                                    <span class="absolute -top-0.5 -right-0.5 size-2.5 rounded-full bg-red-500 ring-2 ring-white dark:ring-[#04214e]"></span>
                                                @endif
                                            </span>

                                            <span class="min-w-0 flex-1">
                                                <span class="flex items-baseline justify-between gap-2 text-[11px] text-slate-500 dark:text-white/55">
                                                    <span class="truncate font-medium">{{ $item['appName'] }}</span>
                                                    <time class="shrink-0" title="{{ $item['timeExact'] }}">{{ $item['time'] }}</time>
                                                </span>
                                                <span class="mt-0.5 block text-sm leading-snug text-[#073070] dark:text-white {{ $item['unread'] ? 'font-semibold' : 'font-medium opacity-80' }}">
                                                    {{ $item['title'] }}
                                                </span>
                                                @if ($item['body'] !== '')
                                                    <span class="mt-0.5 line-clamp-2 text-xs leading-relaxed text-slate-600 dark:text-white/70">
                                                        {{ $item['body'] }}
                                                    </span>
                                                @endif
                                            </span>
                                        </a>

                                        @if ($item['unread'])
                                            <button
                                                type="button"
                                                wire:click="markAsRead('{{ $item['id'] }}')"
                                                title="Als gelesen markieren"
                                                aria-label="Als gelesen markieren"
                                                class="mt-3 flex size-7 shrink-0 items-center justify-center rounded-full text-[#456494] ring-1 ring-[#d0e3f9] transition hover:bg-[#073070] hover:text-white hover:ring-[#073070] focus-visible:outline-2 focus-visible:outline-[#073070] dark:text-[#d0e3f9] dark:ring-white/15 dark:hover:bg-white dark:hover:text-[#073070] dark:focus-visible:outline-white"
                                            >
                                                <flux:icon.check variant="micro" />
                                            </button>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @empty
                        <div class="flex flex-col items-center px-6 py-10 text-center">
                            <span class="flex size-12 items-center justify-center rounded-xl bg-[#073070]/10 text-[#073070] dark:bg-white/10 dark:text-white">
                                <flux:icon :name="$showsAll ? 'bell-slash' : 'check-circle'" class="size-6" />
                            </span>
                            <div class="mt-3 text-sm font-semibold text-[#073070] dark:text-white">
                                {{ $showsAll ? 'Noch nichts eingegangen' : 'Alles erledigt' }}
                            </div>
                            <p class="mt-1 text-sm text-slate-600 dark:text-white/70">
                                {{ $showsAll ? 'Sie haben noch keine Benachrichtigungen erhalten.' : 'Keine ungelesenen Benachrichtigungen.' }}
                            </p>
                            @unless ($showsAll)
                                <button
                                    type="button"
                                    wire:click="setFilter('all')"
                                    class="mt-4 {{ $pillBase }} {{ $pillInactive }}"
                                >
                                    Bereits gelesene anzeigen
                                </button>
                            @endunless
                        </div>
                    @endforelse

                    @if ($this->hasMore)
                        <div class="border-t border-[#d0e3f9]/70 p-2 dark:border-white/10">
                            <button
                                type="button"
                                wire:click="loadMore"
                                wire:loading.attr="disabled"
                                wire:target="loadMore"
                                class="flex w-full items-center justify-center gap-1.5 rounded-lg py-2 text-xs font-semibold text-[#073070] transition hover:bg-[#d0e3f9]/60 disabled:opacity-50 dark:text-[#d0e3f9] dark:hover:bg-white/10"
                            >
                                <flux:icon.chevron-down variant="micro" />
                                Weitere anzeigen
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </flux:popover>
    </flux:dropdown>
</div>
