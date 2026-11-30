<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBase\Livewire;

use Flux\Flux;
use Hwkdo\IntranetAppBase\Data\NotificationTypeDefinition;
use Hwkdo\IntranetAppBase\Enums\NotificationChannelKey;
use Hwkdo\IntranetAppBase\Notifications\TestNotification;
use Hwkdo\IntranetAppBase\Services\NotificationPreferenceResolver;
use Hwkdo\IntranetAppBase\Services\NotificationTypeCatalog;
use Hwkdo\IntranetAppTeamsBot\Services\TeamsBotInstallationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use NotificationChannels\WebPush\PushSubscription;

class NotificationSettings extends Component
{
    /** @var list<string> */
    private const ALLOWED_TABS = ['apps', 'news', 'settings'];

    /**
     * Placeholder for dots in type keys so Livewire wire:model paths stay flat.
     */
    private const TYPE_KEY_DOT_PLACEHOLDER = '__';

    /**
     * Preferences keyed by wire-safe type keys (dots replaced).
     *
     * @var array<string, array{enabled: bool, channels: list<string>}>
     */
    public array $preferences = [];

    /**
     * Last persisted selection. Compared with $preferences for the save bar.
     *
     * @var array<string, array{enabled: bool, channels: list<string>}>
     */
    public array $savedPreferences = [];

    /**
     * Channel list before a wire:model update, so an already chosen but
     * unavailable channel is not stripped when another box changes.
     *
     * @var list<string>
     */
    private array $channelsBeforeUpdate = [];

    public ?string $appIdentifier = null;

    #[Url(as: 'q', except: '', history: true)]
    public string $searchTerm = '';

    #[Url(as: 'tab', except: 'apps', history: true)]
    public string $activeTab = 'apps';

    public static function toWireKey(string $typeKey): string
    {
        return str_replace('.', self::TYPE_KEY_DOT_PLACEHOLDER, $typeKey);
    }

    public static function fromWireKey(string $wireKey): string
    {
        return str_replace(self::TYPE_KEY_DOT_PLACEHOLDER, '.', $wireKey);
    }

    public function mount(
        NotificationTypeCatalog $catalog,
        NotificationPreferenceResolver $resolver,
        ?string $appIdentifier = null,
    ): void {
        $this->appIdentifier = $appIdentifier !== null && $appIdentifier !== ''
            ? $appIdentifier
            : null;

        $this->normalizeActiveTab();

        $user = Auth::user();

        if (! $user) {
            return;
        }

        foreach ($this->definitionsForScope($catalog) as $definition) {
            $resolved = $resolver->resolvePreference($user, $definition);
            $this->preferences[self::toWireKey($definition->key)] = [
                'enabled' => $resolved['enabled'],
                'channels' => $resolved['channels'],
            ];
        }

        $this->rememberSavedPreferences();
    }

    public function isAppScoped(): bool
    {
        return $this->appIdentifier !== null;
    }

    public function updatedActiveTab(string $value): void
    {
        if (! in_array($value, self::ALLOWED_TABS, true)) {
            $this->activeTab = 'apps';
        }
    }

    private function normalizeActiveTab(): void
    {
        if (! in_array($this->activeTab, self::ALLOWED_TABS, true)) {
            $this->activeTab = 'apps';
        }
    }

    #[Computed]
    public function groupedTypes(): Collection
    {
        $grouped = app(NotificationTypeCatalog::class)->groupedByApp();

        if ($this->isAppScoped()) {
            return $grouped->only([$this->appIdentifier]);
        }

        return $grouped;
    }

    #[Computed]
    public function scopedAppName(): ?string
    {
        if (! $this->isAppScoped()) {
            return null;
        }

        $types = $this->groupedTypes->get($this->appIdentifier);

        return $types?->first()?->appName;
    }

    /**
     * @return Collection<string, NotificationTypeDefinition>
     */
    private function definitionsForScope(NotificationTypeCatalog $catalog): Collection
    {
        $definitions = $catalog->all();

        if (! $this->isAppScoped()) {
            return $definitions;
        }

        return $definitions
            ->filter(
                fn (NotificationTypeDefinition $definition): bool => $definition->appIdentifier === $this->appIdentifier,
            )
            ->values()
            ->keyBy(fn (NotificationTypeDefinition $definition): string => $definition->key);
    }

    #[Computed]
    public function filteredGroupedTypes(): Collection
    {
        $term = trim(mb_strtolower($this->searchTerm));

        if ($term === '') {
            return $this->groupedTypes;
        }

        $result = collect();

        foreach ($this->groupedTypes as $appIdentifier => $types) {
            $appName = $types->first()?->appName ?? '';

            $filtered = $types->filter(function (NotificationTypeDefinition $definition) use ($term, $appIdentifier, $appName): bool {
                $haystack = mb_strtolower(implode(' ', [
                    $definition->key,
                    $definition->label,
                    $definition->description ?? '',
                    $appIdentifier,
                    $appName,
                ]));

                return str_contains($haystack, $term);
            })->values();

            if ($filtered->isNotEmpty()) {
                $result->put($appIdentifier, $filtered);
            }
        }

        return $result;
    }

    #[Computed]
    public function appsGroupedTypes(): Collection
    {
        $result = collect();

        foreach ($this->filteredGroupedTypes as $appIdentifier => $types) {
            $filtered = $types->filter(
                static fn (NotificationTypeDefinition $definition): bool => ! str_starts_with($definition->key, 'news.category.'),
            )->values();

            if ($filtered->isNotEmpty()) {
                $result->put($appIdentifier, $filtered);
            }
        }

        return $result;
    }

    #[Computed]
    public function newsGroupedTypes(): Collection
    {
        $result = collect();

        foreach ($this->filteredGroupedTypes as $appIdentifier => $types) {
            $filtered = $types->filter(
                static fn (NotificationTypeDefinition $definition): bool => str_starts_with($definition->key, 'news.category.'),
            )->values();

            if ($filtered->isNotEmpty()) {
                $result->put($appIdentifier, $filtered);
            }
        }

        return $result;
    }

    #[Computed]
    public function newsDefinitions(): Collection
    {
        return $this->newsGroupedTypes
            ->flatten(1)
            ->values();
    }

    #[Computed]
    public function channelOptions(): array
    {
        return collect(NotificationChannelKey::cases())
            ->mapWithKeys(fn (NotificationChannelKey $channel): array => [
                $channel->value => $channel->label(),
            ])
            ->all();
    }

    #[Computed]
    public function pushSubscriptions(): Collection
    {
        $user = Auth::user();

        if (! $user || ! method_exists($user, 'pushSubscriptions')) {
            return collect();
        }

        return $user->pushSubscriptions()->latest()->get();
    }

    #[Computed]
    public function teamsAvailable(): bool
    {
        $user = Auth::user();

        return $user
            ? app(NotificationPreferenceResolver::class)->teamsAvailableFor($user)
            : false;
    }

    #[Computed]
    public function teamsBotEnabled(): bool
    {
        return (bool) config('intranet-app-teams-bot.bot.enabled', false)
            && class_exists(TeamsBotInstallationService::class);
    }

    #[Computed]
    public function teamsHasMicrosoftLogin(): bool
    {
        $user = Auth::user();

        return $user && filled($user->socialite_id ?? null);
    }

    #[Computed]
    public function teamsNeedsSetup(): bool
    {
        return $this->teamsBotEnabled
            && $this->teamsHasMicrosoftLogin
            && ! $this->teamsAvailable;
    }

    public function setupTeamsBot(): void
    {
        $user = Auth::user();

        if (! $user) {
            return;
        }

        if (! $this->teamsBotEnabled) {
            Flux::toast(
                heading: 'Teams nicht verfügbar',
                text: 'Der Teams-Bot ist serverseitig deaktiviert.',
                variant: 'warning',
            );

            return;
        }

        $azureUserId = $user->socialite_id ?? null;

        if (! is_string($azureUserId) || $azureUserId === '') {
            Flux::toast(
                heading: 'Microsoft-Anmeldung fehlt',
                text: 'Bitte melden Sie sich einmal mit Microsoft an, bevor Teams eingerichtet werden kann.',
                variant: 'warning',
            );

            return;
        }

        $upn = method_exists($user, 'getAttribute') && filled($user->upn ?? null)
            ? (string) $user->upn
            : (string) ($user->email ?? '');

        if ($upn === '') {
            Flux::toast(
                heading: 'UPN fehlt',
                text: 'Für Ihr Konto konnte keine E-Mail/UPN ermittelt werden.',
                variant: 'warning',
            );

            return;
        }

        try {
            app(TeamsBotInstallationService::class)
                ->installForUserSync(
                    strtolower($azureUserId),
                    $upn,
                    is_string($user->name ?? null) ? $user->name : null,
                );

            unset($this->teamsAvailable, $this->teamsNeedsSetup);

            if (app(NotificationPreferenceResolver::class)->teamsAvailableFor($user)) {
                Flux::toast(
                    heading: 'Teams eingerichtet',
                    text: 'Der Teams-Bot ist aktiv. Sie können den Kanal Teams jetzt in den Benachrichtigungen aktivieren.',
                    variant: 'success',
                );

                return;
            }

            Flux::toast(
                heading: 'Teams-Installation gestartet',
                text: 'Bitte öffnen Sie kurz den Bot-Chat in Teams und kehren Sie danach hierher zurück.',
                variant: 'success',
            );
        } catch (\Throwable $exception) {
            Flux::toast(
                heading: 'Teams-Einrichtung fehlgeschlagen',
                text: $exception->getMessage(),
                variant: 'danger',
            );
        }
    }

    #[Computed]
    public function webPushAvailable(): bool
    {
        $user = Auth::user();

        return $user
            ? app(NotificationPreferenceResolver::class)->webPushAvailableFor($user)
            : false;
    }

    #[Computed]
    public function webPushConfigured(): bool
    {
        return filled(config('webpush.vapid.public_key'));
    }

    #[Computed]
    public function vapidPublicKey(): ?string
    {
        $key = config('webpush.vapid.public_key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function save(): void
    {
        $user = Auth::user();

        if (! $user) {
            return;
        }

        $catalog = app(NotificationTypeCatalog::class);
        $resolver = app(NotificationPreferenceResolver::class);

        foreach ($this->preferences as $wireKey => $preference) {
            $typeKey = self::fromWireKey($wireKey);
            $definition = $catalog->find($typeKey);

            if ($definition === null) {
                continue;
            }

            if ($this->isAppScoped() && $definition->appIdentifier !== $this->appIdentifier) {
                continue;
            }

            $resolver->savePreference(
                $user,
                $definition,
                (bool) ($preference['enabled'] ?? $definition->defaultEnabled),
                $preference['channels'] ?? [],
            );
        }

        $this->rememberSavedPreferences();

        Flux::toast(
            heading: 'Benachrichtigungen gespeichert',
            text: 'Ihre Benachrichtigungseinstellungen wurden aktualisiert.',
            variant: 'success',
        );
    }

    public function discard(): void
    {
        $this->preferences = $this->savedPreferences;

        Flux::toast(
            heading: 'Änderungen verworfen',
            text: 'Die Auswahl entspricht wieder dem gespeicherten Stand.',
            variant: 'success',
        );
    }

    public function preferencesDirty(): bool
    {
        return $this->preferenceSignature($this->preferences) !== $this->preferenceSignature($this->savedPreferences);
    }

    public function updatingPreferences(mixed $value, string $key): void
    {
        if (! str_ends_with($key, '.channels')) {
            return;
        }

        $wireKey = substr($key, 0, -strlen('.channels'));
        $this->channelsBeforeUpdate = array_values(array_map(
            strval(...),
            $this->preferences[$wireKey]['channels'] ?? [],
        ));
    }

    public function updatedPreferences(mixed $value, string $key): void
    {
        if (! str_ends_with($key, '.channels') || ! is_array($value)) {
            return;
        }

        $wireKey = substr($key, 0, -strlen('.channels'));
        $definition = app(NotificationTypeCatalog::class)->find(self::fromWireKey($wireKey));

        if ($definition === null || ! isset($this->preferences[$wireKey])) {
            return;
        }

        if ($this->isAppScoped() && $definition->appIdentifier !== $this->appIdentifier) {
            return;
        }

        $available = $definition->resolvedAvailableChannels();
        $previous = $this->channelsBeforeUpdate;
        $channels = array_values(array_unique(array_filter(
            array_map(strval(...), $value),
            fn (string $channel): bool => in_array($channel, $available, true)
                && (
                    $definition->channelIsRequired($channel)
                    || ! $this->channelDisabledForUser($channel)
                    || in_array($channel, $previous, true)
                ),
        )));

        $restoredRequired = false;

        foreach ($definition->requiredChannels as $requiredChannel) {
            if (! in_array($requiredChannel, $available, true) || in_array($requiredChannel, $channels, true)) {
                continue;
            }

            $channels[] = $requiredChannel;
            $restoredRequired = true;
        }

        $restoredMandatory = false;

        if ($definition->mandatory && $channels === []) {
            foreach ([NotificationChannelKey::Inbox->value, NotificationChannelKey::Mail->value] as $fallback) {
                if (in_array($fallback, $available, true)) {
                    $channels = [$fallback];
                    $restoredMandatory = true;

                    break;
                }
            }
        }

        $current = array_values(array_map(strval(...), $this->preferences[$wireKey]['channels'] ?? []));

        if ($this->sortedChannels($current) === $this->sortedChannels($channels)) {
            return;
        }

        $this->preferences[$wireKey]['channels'] = array_values($channels);

        if ($restoredRequired) {
            Flux::toast(
                heading: 'Pflicht-Kanal',
                text: 'Dieser Kanal ist verpflichtend und kann nicht abgewählt werden.',
                variant: 'warning',
            );
        } elseif ($restoredMandatory) {
            Flux::toast(
                heading: 'Pflicht-Benachrichtigung',
                text: 'Bei Pflicht-Benachrichtigungen muss mindestens ein Kanal aktiv bleiben.',
                variant: 'warning',
            );
        }
    }

    /**
     * @param  Collection<int, NotificationTypeDefinition>  $definitions
     * @return list<array{key: string, shortLabel: string, allSet: bool, disabled: bool, reason: ?string}>
     */
    public function channelBulkActions(Collection $definitions): array
    {
        $actions = [];

        foreach (NotificationChannelKey::cases() as $channel) {
            $disabled = $this->channelDisabledForUser($channel->value);

            $actions[] = [
                'key' => $channel->value,
                'shortLabel' => $channel->shortLabel(),
                'allSet' => $this->channelCoversAll($definitions, $channel->value),
                'disabled' => $disabled,
                'reason' => $disabled ? $this->channelDisabledReason($channel->value) : null,
            ];
        }

        return $actions;
    }

    public function applyChannelBulk(string $channelKey, ?string $appIdentifier = null): void
    {
        $channel = NotificationChannelKey::tryFrom($channelKey);

        if ($channel === null || $this->isAppScoped()) {
            return;
        }

        if ($this->channelDisabledForUser($channelKey)) {
            Flux::toast(
                heading: 'Kanal nicht verfügbar',
                text: $this->channelDisabledReason($channelKey) ?? 'Dieser Kanal ist für Ihr Konto nicht verfügbar.',
                variant: 'warning',
            );

            return;
        }

        $definitions = $this->definitionsForBulk($appIdentifier);
        $enable = ! $this->channelCoversAll($definitions, $channelKey);
        $changed = 0;
        $skipped = 0;

        foreach ($definitions as $definition) {
            if (! in_array($channelKey, $definition->resolvedAvailableChannels(), true)) {
                continue;
            }

            $wireKey = self::toWireKey($definition->key);

            if (! isset($this->preferences[$wireKey])) {
                continue;
            }

            $channels = $this->preferences[$wireKey]['channels'] ?? [];
            $selected = in_array($channelKey, $channels, true);

            if ($enable) {
                if ($selected) {
                    continue;
                }

                $channels[] = $channelKey;
                $this->preferences[$wireKey]['channels'] = array_values(array_unique($channels));
                $changed++;

                continue;
            }

            if (! $selected) {
                continue;
            }

            if ($definition->channelIsRequired($channelKey)) {
                $skipped++;

                continue;
            }

            $remaining = array_values(array_filter(
                $channels,
                fn (string $selectedChannel): bool => $selectedChannel !== $channelKey,
            ));

            if ($definition->mandatory && $remaining === []) {
                $skipped++;

                continue;
            }

            $this->preferences[$wireKey]['channels'] = $remaining;
            $changed++;
        }

        $this->toastChannelBulk($channel->shortLabel(), $enable, $changed, $skipped);
    }

    public function setVisibleEnabled(bool $enabled): void
    {
        if ($this->isAppScoped()) {
            return;
        }

        $changed = 0;
        $skipped = 0;

        foreach ($this->definitionsForBulk(null) as $definition) {
            $wireKey = self::toWireKey($definition->key);

            if (! isset($this->preferences[$wireKey])) {
                continue;
            }

            if ($definition->mandatory) {
                if (! $enabled) {
                    $skipped++;
                }

                continue;
            }

            $currentlyEnabled = (bool) ($this->preferences[$wireKey]['enabled'] ?? false);

            if ($currentlyEnabled === $enabled) {
                continue;
            }

            $this->preferences[$wireKey]['enabled'] = $enabled;

            if ($enabled && ($this->preferences[$wireKey]['channels'] ?? []) === []) {
                $this->preferences[$wireKey]['channels'] = $definition->defaultChannels !== []
                    ? $definition->defaultChannels
                    : [NotificationChannelKey::Inbox->value];
            }

            $changed++;
        }

        if ($changed === 0 && $skipped === 0) {
            Flux::toast(
                heading: 'Keine Änderung',
                text: 'Die Auswahl ist bereits so gesetzt.',
                variant: 'warning',
            );

            return;
        }

        if ($changed === 0) {
            $text = $skipped.' '.($skipped === 1 ? 'Pflicht-Benachrichtigung bleibt an.' : 'Pflicht-Benachrichtigungen bleiben an.');
        } else {
            $text = $enabled
                ? $changed.' '.($changed === 1 ? 'Benachrichtigung wurde aktiviert.' : 'Benachrichtigungen wurden aktiviert.')
                : $changed.' '.($changed === 1 ? 'Benachrichtigung wurde deaktiviert.' : 'Benachrichtigungen wurden deaktiviert.');

            if ($skipped > 0) {
                $text .= ' '.$skipped.' '.($skipped === 1 ? 'Pflicht-Benachrichtigung bleibt an.' : 'Pflicht-Benachrichtigungen bleiben an.');
            }
        }

        Flux::toast(
            heading: 'Benachrichtigungen angepasst',
            text: $text,
            variant: $changed > 0 ? 'success' : 'warning',
        );
    }

    public function toggleEnabled(string $typeKey): void
    {
        $definition = app(NotificationTypeCatalog::class)->find($typeKey);

        if ($definition === null || $definition->mandatory) {
            return;
        }

        if ($this->isAppScoped() && $definition->appIdentifier !== $this->appIdentifier) {
            return;
        }

        $wireKey = self::toWireKey($typeKey);

        if (! isset($this->preferences[$wireKey])) {
            return;
        }

        $enabled = ! (bool) ($this->preferences[$wireKey]['enabled'] ?? false);
        $this->preferences[$wireKey]['enabled'] = $enabled;

        if ($enabled && ($this->preferences[$wireKey]['channels'] ?? []) === []) {
            $this->preferences[$wireKey]['channels'] = $definition->defaultChannels !== []
                ? $definition->defaultChannels
                : ['inbox'];
        }
    }

    public function toggleChannel(string $typeKey, string $channelKey): void
    {
        $definition = app(NotificationTypeCatalog::class)->find($typeKey);

        if ($definition === null) {
            return;
        }

        if ($this->isAppScoped() && $definition->appIdentifier !== $this->appIdentifier) {
            return;
        }

        $wireKey = self::toWireKey($typeKey);
        $channels = $this->preferences[$wireKey]['channels'] ?? [];
        $available = $definition->resolvedAvailableChannels();

        if (! in_array($channelKey, $available, true)) {
            return;
        }

        $isSelected = in_array($channelKey, $channels, true);

        if (! $isSelected && $this->channelDisabledForUser($channelKey)) {
            return;
        }

        if ($isSelected) {
            if ($definition->channelIsRequired($channelKey)) {
                Flux::toast(
                    heading: 'Pflicht-Kanal',
                    text: 'Dieser Kanal ist verpflichtend und kann nicht abgewählt werden.',
                    variant: 'warning',
                );

                return;
            }

            $channels = array_values(array_filter(
                $channels,
                fn (string $channel): bool => $channel !== $channelKey,
            ));

            if ($definition->mandatory && $channels === []) {
                Flux::toast(
                    heading: 'Pflicht-Benachrichtigung',
                    text: 'Bei Pflicht-Benachrichtigungen muss mindestens ein Kanal aktiv bleiben.',
                    variant: 'warning',
                );

                return;
            }
        } else {
            $channels[] = $channelKey;
        }

        $this->preferences[$wireKey]['channels'] = $channels;
    }

    public function registerPushSubscription(
        string $endpoint,
        ?string $key = null,
        ?string $token = null,
        ?string $contentEncoding = null,
    ): void {
        $user = Auth::user();

        if (! $user || ! method_exists($user, 'updatePushSubscription')) {
            return;
        }

        $user->updatePushSubscription($endpoint, $key, $token, $contentEncoding);

        unset($this->pushSubscriptions, $this->webPushAvailable);

        Flux::toast(
            heading: 'Web-Push aktiviert',
            text: 'Dieser Browser empfängt ab sofort Web-Push-Benachrichtigungen.',
            variant: 'success',
        );
    }

    public function deletePushSubscription(string $endpoint): void
    {
        $user = Auth::user();

        if (! $user || ! method_exists($user, 'deletePushSubscription')) {
            return;
        }

        $user->deletePushSubscription($endpoint);

        unset($this->pushSubscriptions, $this->webPushAvailable);

        Flux::toast(
            heading: 'Gerät entfernt',
            text: 'Die Web-Push-Registrierung wurde gelöscht.',
            variant: 'success',
        );
    }

    public function deleteAllPushSubscriptions(): void
    {
        $user = Auth::user();

        if (! $user || ! method_exists($user, 'pushSubscriptions')) {
            return;
        }

        $user->pushSubscriptions()->each(function (PushSubscription $subscription): void {
            if (method_exists($user = Auth::user(), 'deletePushSubscription')) {
                $user->deletePushSubscription($subscription->endpoint);
            }
        });

        unset($this->pushSubscriptions, $this->webPushAvailable);

        Flux::toast(
            heading: 'Alle Geräte entfernt',
            text: 'Alle Web-Push-Registrierungen wurden gelöscht.',
            variant: 'success',
        );
    }

    public function sendTestNotification(string $channelKey): void
    {
        $user = Auth::user();

        if (! $user) {
            return;
        }

        $label = NotificationChannelKey::tryFrom($channelKey)?->label() ?? $channelKey;

        if ($this->channelDisabledForUser($channelKey)) {
            Flux::toast(
                heading: 'Kanal nicht verfügbar',
                text: "{$label} ist für Ihr Konto nicht verfügbar.",
                variant: 'warning',
            );

            return;
        }

        try {
            $user->notifyNow(new TestNotification([$channelKey]));

            Flux::toast(
                heading: 'Testbenachrichtigung gesendet',
                text: "Eine Testbenachrichtigung wurde über {$label} versendet.",
                variant: 'success',
            );
        } catch (\Throwable $e) {
            report($e);

            Flux::toast(
                heading: 'Fehler',
                text: "Testbenachrichtigung über {$label} fehlgeschlagen: {$e->getMessage()}",
                variant: 'danger',
            );
        }
    }

    public function channelDisabledForUser(string $channelKey): bool
    {
        $user = Auth::user();

        if (! $user) {
            return true;
        }

        return match ($channelKey) {
            NotificationChannelKey::Teams->value => ! $this->teamsAvailable,
            NotificationChannelKey::WebPush->value => ! $this->webPushAvailable,
            default => false,
        };
    }

    public function channelDisabledReason(string $channelKey): ?string
    {
        if (! $this->channelDisabledForUser($channelKey)) {
            return null;
        }

        return match ($channelKey) {
            NotificationChannelKey::Teams->value => $this->teamsDisabledReason(),
            NotificationChannelKey::WebPush->value => $this->webPushDisabledReason(),
            default => 'Dieser Kanal ist für Ihr Konto nicht verfügbar.',
        };
    }

    private function teamsDisabledReason(): string
    {
        if (! $this->teamsBotEnabled) {
            return 'Der Teams-Bot ist serverseitig deaktiviert.';
        }

        if (! $this->teamsHasMicrosoftLogin) {
            return 'Bitte melden Sie sich einmal mit Microsoft an, bevor Teams aktiviert werden kann.';
        }

        return 'Teams ist noch nicht eingerichtet. Bitte unter „Einstellungen“ den Punkt „Teams einrichten“ ausführen.';
    }

    private function webPushDisabledReason(): string
    {
        if (! $this->webPushConfigured) {
            return 'Web-Push ist serverseitig noch nicht konfiguriert (VAPID-Schlüssel fehlen).';
        }

        return 'Für dieses Konto ist kein Browser registriert. Bitte unter „Einstellungen“ einen Browser für Web-Push aktivieren.';
    }

    /**
     * @return Collection<int, NotificationTypeDefinition>
     */
    private function definitionsForBulk(?string $appIdentifier): Collection
    {
        if ($this->isAppScoped()) {
            return collect();
        }

        if (is_string($appIdentifier) && $appIdentifier !== '') {
            $types = $this->appsGroupedTypes->get($appIdentifier, collect());

            return $types->values();
        }

        if ($this->activeTab === 'news') {
            return $this->newsDefinitions;
        }

        if ($this->activeTab === 'apps') {
            return $this->appsGroupedTypes->flatten(1)->values();
        }

        return collect();
    }

    /**
     * @param  Collection<int, NotificationTypeDefinition>  $definitions
     */
    private function channelCoversAll(Collection $definitions, string $channelKey): bool
    {
        $relevant = $definitions->filter(
            fn (NotificationTypeDefinition $definition): bool => in_array($channelKey, $definition->resolvedAvailableChannels(), true),
        );

        if ($relevant->isEmpty()) {
            return false;
        }

        foreach ($relevant as $definition) {
            $channels = $this->preferences[self::toWireKey($definition->key)]['channels'] ?? [];

            if (! in_array($channelKey, $channels, true)) {
                return false;
            }
        }

        return true;
    }

    private function toastChannelBulk(string $shortLabel, bool $enable, int $changed, int $skipped): void
    {
        if ($changed === 0 && $skipped === 0) {
            Flux::toast(
                heading: 'Keine Änderung',
                text: 'Die Auswahl ist bereits so gesetzt.',
                variant: 'warning',
            );

            return;
        }

        if ($changed === 0) {
            $text = $skipped.' '.($skipped === 1 ? 'Pflicht-Kanal bleibt aktiv.' : 'Pflicht-Kanäle bleiben aktiv.');
        } else {
            $entryLabel = $changed === 1 ? 'Eintrag' : 'Einträgen';
            $text = $enable
                ? $shortLabel.' wurde bei '.$changed.' '.$entryLabel.' gesetzt.'
                : $shortLabel.' wurde bei '.$changed.' '.$entryLabel.' entfernt.';

            if ($skipped > 0) {
                $text .= ' '.$skipped.' '.($skipped === 1 ? 'Pflicht-Kanal bleibt aktiv.' : 'Pflicht-Kanäle bleiben aktiv.');
            }
        }

        Flux::toast(
            heading: $changed > 0 ? 'Kanäle angepasst' : 'Pflicht-Kanäle',
            text: $text,
            variant: $changed > 0 ? 'success' : 'warning',
        );
    }

    private function rememberSavedPreferences(): void
    {
        $this->savedPreferences = $this->preferences;
    }

    /**
     * @param  list<string>  $channels
     * @return list<string>
     */
    private function sortedChannels(array $channels): array
    {
        $channels = array_values(array_unique($channels));
        sort($channels);

        return $channels;
    }

    /**
     * @param  array<string, array{enabled: bool, channels: list<string>}>  $preferences
     */
    private function preferenceSignature(array $preferences): string
    {
        $normalized = [];

        foreach ($preferences as $key => $preference) {
            $channels = array_values(array_unique(array_map(
                strval(...),
                $preference['channels'] ?? [],
            )));
            sort($channels);

            $normalized[(string) $key] = [
                'enabled' => (bool) ($preference['enabled'] ?? false),
                'channels' => $channels,
            ];
        }

        ksort($normalized);

        return json_encode($normalized) ?: '';
    }

    public function render()
    {
        return view('intranet-app-base::livewire.notification-settings');
    }
}
