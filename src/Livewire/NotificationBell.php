<?php

declare(strict_types=1);

namespace Hwkdo\IntranetAppBase\Livewire;

use Flux\Flux;
use Hwkdo\IntranetAppBase\Data\NotificationTypeDefinition;
use Hwkdo\IntranetAppBase\Interfaces\IntranetAppInterface;
use Hwkdo\IntranetAppBase\IntranetAppBase;
use Hwkdo\IntranetAppBase\Services\NotificationTypeCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

class NotificationBell extends Component
{
    public const FILTER_UNREAD = 'unread';

    public const FILTER_ALL = 'all';

    private const PAGE_SIZE = 10;

    private const MAX_LIMIT = 100;

    public string $filter = self::FILTER_UNREAD;

    public int $limit = self::PAGE_SIZE;

    /**
     * @var array<string, string>
     */
    private array $appIcons = [];

    public function getListeners(): array
    {
        $userId = Auth::id();

        if (! $userId) {
            return [];
        }

        return [
            "echo-private:App.Models.User.{$userId},.inbox.notification.received" => 'onNotificationReceived',
        ];
    }

    public function onNotificationReceived(array $data): void
    {
        $this->refreshList();

        Flux::toast(
            heading: $data['title'] ?? 'Neue Benachrichtigung',
            text: $data['body'] ?? '',
            variant: 'info',
        );
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter === self::FILTER_ALL ? self::FILTER_ALL : self::FILTER_UNREAD;
        $this->limit = self::PAGE_SIZE;

        $this->refreshList();
    }

    public function loadMore(): void
    {
        $this->limit = min($this->resolvedLimit() + self::PAGE_SIZE, self::MAX_LIMIT);

        $this->refreshList();
    }

    /**
     * Markiert die Benachrichtigung als gelesen und öffnet ihr Ziel, falls eines hinterlegt ist.
     */
    public function open(string $notificationId): void
    {
        $notification = $this->findNotification($notificationId);

        if (! $notification) {
            return;
        }

        $notification->markAsRead();
        $this->refreshList();

        $url = $notification->data['url'] ?? null;

        if (! is_string($url) || $url === '') {
            return;
        }

        $this->redirect($url, navigate: $this->isInternalUrl($url));
    }

    public function markAsRead(string $notificationId): void
    {
        $this->findNotification($notificationId)?->markAsRead();

        $this->refreshList();
    }

    public function markAllAsRead(): void
    {
        Auth::user()?->unreadNotifications()->update(['read_at' => now()]);

        $this->refreshList();
    }

    #[Computed]
    public function unreadCount(): int
    {
        return Auth::user()?->unreadNotifications()->count() ?? 0;
    }

    /**
     * @return Collection<int, DatabaseNotification>
     */
    #[Computed]
    public function recentNotifications(): Collection
    {
        $user = Auth::user();

        if (! $user) {
            return collect();
        }

        $query = $this->filter === self::FILTER_ALL
            ? $user->notifications()
            : $user->unreadNotifications();

        return $query->limit($this->resolvedLimit())->get();
    }

    #[Computed]
    public function hasMore(): bool
    {
        $limit = $this->resolvedLimit();

        if ($limit >= self::MAX_LIMIT) {
            return false;
        }

        if ($this->filter === self::FILTER_UNREAD) {
            return $this->unreadCount > $limit;
        }

        return (Auth::user()?->notifications()->count() ?? 0) > $limit;
    }

    /**
     * Benachrichtigungen für die Anzeige, gruppiert nach „Heute“, „Gestern“ und „Früher“.
     *
     * @return array<string, list<array{
     *     id: string,
     *     title: string,
     *     body: string,
     *     url: ?string,
     *     appName: string,
     *     icon: string,
     *     unread: bool,
     *     time: string,
     *     timeExact: string,
     * }>>
     */
    #[Computed]
    public function notificationGroups(): array
    {
        $notifications = $this->recentNotifications;

        if ($notifications->isEmpty()) {
            return [];
        }

        $definitions = app(NotificationTypeCatalog::class)->all();
        $groups = [];

        foreach ($notifications as $notification) {
            $data = is_array($notification->data) ? $notification->data : [];
            $typeKey = (string) ($data['type_key'] ?? '');
            $definition = $definitions->get($typeKey);
            $appIdentifier = (string) ($data['app_identifier'] ?? $definition?->appIdentifier ?? '');
            $createdAt = $notification->created_at;

            $group = match (true) {
                $createdAt?->isToday() => 'Heute',
                $createdAt?->isYesterday() => 'Gestern',
                default => 'Früher',
            };

            $groups[$group][] = [
                'id' => (string) $notification->id,
                'title' => (string) ($data['title'] ?? 'Benachrichtigung'),
                'body' => (string) ($data['body'] ?? ''),
                'url' => isset($data['url']) && is_string($data['url']) && $data['url'] !== '' ? $data['url'] : null,
                'appName' => $this->appNameFor($definition, $appIdentifier),
                'icon' => $this->iconFor($typeKey, $appIdentifier),
                'unread' => $notification->read_at === null,
                'time' => $createdAt?->diffForHumans() ?? '',
                'timeExact' => $createdAt?->format('d.m.Y H:i') ?? '',
            ];
        }

        return $groups;
    }

    public function render(): View
    {
        return view('intranet-app-base::livewire.notification-bell');
    }

    private function refreshList(): void
    {
        unset(
            $this->unreadCount,
            $this->recentNotifications,
            $this->hasMore,
            $this->notificationGroups,
        );
    }

    private function resolvedLimit(): int
    {
        return max(self::PAGE_SIZE, min($this->limit, self::MAX_LIMIT));
    }

    private function findNotification(string $notificationId): ?DatabaseNotification
    {
        /** @var DatabaseNotification|null $notification */
        $notification = Auth::user()?->notifications()->where('id', $notificationId)->first();

        return $notification;
    }

    private function isInternalUrl(string $url): bool
    {
        if (Str::startsWith($url, '/') && ! Str::startsWith($url, '//')) {
            return true;
        }

        return parse_url($url, PHP_URL_HOST) === request()->getHost();
    }

    private function appNameFor(?NotificationTypeDefinition $definition, string $appIdentifier): string
    {
        if ($definition) {
            return $definition->appName;
        }

        if ($appIdentifier === '' || $appIdentifier === 'intranet') {
            return 'Intranet';
        }

        return IntranetAppBase::displayNameForAppIdentifier($appIdentifier);
    }

    private function iconFor(string $typeKey, string $appIdentifier): string
    {
        if (Str::startsWith($typeKey, 'news.')) {
            return 'newspaper';
        }

        if ($appIdentifier === '' || $appIdentifier === 'intranet') {
            return 'bell';
        }

        return $this->appIcons[$appIdentifier] ??= $this->resolveAppIcon($appIdentifier);
    }

    private function resolveAppIcon(string $appIdentifier): string
    {
        $appClass = IntranetAppBase::getAppClass(IntranetAppBase::packageNameForIdentifier($appIdentifier));

        if ($appClass && class_exists($appClass) && is_subclass_of($appClass, IntranetAppInterface::class)) {
            return $appClass::app_icon() ?: 'bell';
        }

        return 'bell';
    }
}
