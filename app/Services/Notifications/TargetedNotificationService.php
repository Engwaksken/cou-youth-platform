<?php

namespace App\Services\Notifications;

use App\Models\NotificationPreference;
use App\Models\OrganisationUnit;
use App\Models\PlatformNotification;
use App\Models\PlatformNotificationReceipt;
use App\Models\YouthProfile;
use App\Services\Access\HierarchyScopeService;
use Illuminate\Support\Collection;

class TargetedNotificationService
{
    public function __construct(private HierarchyScopeService $scope, private NotificationDeliveryService $delivery) {}

    public function dispatch(PlatformNotification $notification): int
    {
        // Direct notifications are delivered when created; never broadcast them to an audience.
        if ($notification->audience === 'direct') {
            return 0;
        }

        $q = YouthProfile::query();
        if ($notification->organisation_unit_id) {
            $q->whereIn('organisation_unit_id', $this->descendantsOf($notification->organisation_unit_id));
        }
        if ($notification->age_category !== 'all') {
            $q->where('age_category', $notification->age_category);
        }

        // A broadcast without a topic is a general update, which members can switch off as "General news".
        $ids = $this->withoutOptedOut($q->pluck('user_id')->unique(), $notification->topic ?? 'general');
        $this->deliverTo($notification, $ids);
        $notification->update(['sent_at' => now()]);

        return $ids->count();
    }

    /**
     * Sends to named members only (for example, a mission team member whose story was reviewed).
     *
     * @param  iterable<int>  $userIds
     */
    public function dispatchToUsers(PlatformNotification $notification, iterable $userIds): int
    {
        $ids = $this->withoutOptedOut(collect($userIds)->filter()->map(fn ($id) => (int) $id)->unique()->values(), $notification->topic);
        $this->deliverTo($notification, $ids);
        $notification->update(['sent_at' => now()]);

        return $ids->count();
    }

    /**
     * Drops members who switched this topic off. Members without saved preferences get everything.
     * Personal updates sent to named members with no topic always arrive.
     */
    private function withoutOptedOut(Collection $ids, ?string $topic): Collection
    {
        $known = $topic === 'general' ? NotificationPreference::hasPersonalSettings() : array_key_exists((string) $topic, PlatformNotification::TOPICS);
        if ($topic === null || ! $known || $ids->isEmpty()) {
            return $ids->values();
        }

        $optedOut = NotificationPreference::query()
            ->whereIn('user_id', $ids)
            ->where($topic, false)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id);

        return $ids->map(fn ($id) => (int) $id)->diff($optedOut)->values();
    }

    private function deliverTo(PlatformNotification $notification, Collection $ids): void
    {
        foreach ($ids as $id) {
            $receipt = PlatformNotificationReceipt::firstOrCreate(['platform_notification_id' => $notification->id, 'user_id' => $id]);
            try {
                $this->delivery->deliver($notification, $receipt);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function descendantsOf(int $unitId): Collection
    {
        $ids = collect([$unitId]);
        $frontier = collect([$unitId]);
        while ($frontier->isNotEmpty()) {
            $children = OrganisationUnit::whereIn('parent_id', $frontier)->pluck('id');
            $new = $children->diff($ids);
            if ($new->isEmpty()) {
                break;
            }
            $ids = $ids->merge($new)->unique();
            $frontier = $new;
        }

        return $ids;
    }
}
