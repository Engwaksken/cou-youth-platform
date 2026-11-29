<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Models\ChurchLocation;
use App\Models\Event;
use App\Models\MemberMessage;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\YouthProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Who a member may write to from the portal. A recipient is addressed by a key:
 * "team", "member:{user id}", "church:{church location id}" or "event:{event id}".
 *
 * Only known addresses can be reached: the portal never sends to an address the member types.
 * Member-to-member messages stay inside the portal and are only allowed between adults.
 */
class MessageRecipients
{
    /**
     * @return array{type: string, key: string, label: string, email: ?string, user_id: ?int, ref_id: ?int}|null
     */
    public function resolve(User $sender, string $key): ?array
    {
        [$type, $id] = array_pad(explode(':', trim($key), 2), 2, null);
        $id = ctype_digit((string) $id) ? (int) $id : null;

        return match ($type) {
            'team' => $this->team(),
            'member' => $id ? $this->member($sender, $id) : null,
            'church' => $id ? $this->church($id) : null,
            'event' => $id ? $this->event($id) : null,
            default => null,
        };
    }

    public function teamEmail(): ?string
    {
        $email = trim((string) config('branding.support_email'));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** Members listed in the Youth Directory: adults who chose to show their profile. */
    public function directoryProfiles(User $viewer): Builder
    {
        return YouthProfile::query()
            ->where('profile_public', true)
            ->where('age_category', '!=', 'teen')
            ->where('user_id', '!=', $viewer->id)
            ->whereNotIn('user_id', $this->blockedIds($viewer));
    }

    /** Whether the member may write to other members at all (teens may not). */
    public function canMessageMembers(User $sender): bool
    {
        $category = $sender->youthProfile?->age_category;

        return $category !== null && $category !== 'teen';
    }

    public function canMessageMember(User $sender, User $recipient): bool
    {
        if ((int) $sender->id === (int) $recipient->id || ! $this->canMessageMembers($sender)) {
            return false;
        }

        $profile = $recipient->youthProfile;
        if (! $profile || $profile->age_category === 'teen' || in_array((int) $recipient->id, $this->blockedIds($sender), true)) {
            return false;
        }

        // Listed in the directory, or replying to someone who wrote first.
        return $profile->profile_public
            || MemberMessage::query()->where('sender_id', $recipient->id)->where('recipient_user_id', $sender->id)->exists();
    }

    private function team(): ?array
    {
        $email = $this->teamEmail();

        return $email ? ['type' => 'team', 'key' => 'team', 'label' => 'Youth ministry team', 'email' => $email, 'user_id' => null, 'ref_id' => null] : null;
    }

    private function member(User $sender, int $id): ?array
    {
        $recipient = User::query()->with('youthProfile')->find($id);
        if (! $recipient || ! $this->canMessageMember($sender, $recipient)) {
            return null;
        }

        return ['type' => 'member', 'key' => 'member:'.$recipient->id, 'label' => $recipient->name, 'email' => null, 'user_id' => (int) $recipient->id, 'ref_id' => null];
    }

    /** A church from the Church Locator, reached at the address the locator shows for it. */
    private function church(int $id): ?array
    {
        $church = ChurchLocation::query()->with('organisationUnit')->find($id);
        if (! $church) {
            return null;
        }
        $email = trim((string) ($church->email ?: $church->contact_email ?: $church->organisationUnit?->email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $name = (string) ($church->name ?: $church->organisationUnit?->name ?: 'Church');

        return ['type' => 'church', 'key' => 'church:'.$church->id, 'label' => $name, 'email' => $email, 'user_id' => null, 'ref_id' => (int) $church->id];
    }

    private function event(int $id): ?array
    {
        $event = Event::query()->where('status', 'published')->find($id);
        $email = $event ? trim((string) $event->contact_email) : '';
        if (! $event || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return ['type' => 'event', 'key' => 'event:'.$event->id, 'label' => $event->title.' (organisers)', 'email' => $email, 'user_id' => null, 'ref_id' => (int) $event->id];
    }

    /** @return list<int> users this member blocked or was blocked by */
    private function blockedIds(User $user): array
    {
        if (! Schema::hasTable('user_blocks')) {
            return [];
        }

        return UserBlock::query()
            ->where('blocker_id', $user->id)->pluck('blocked_id')
            ->merge(UserBlock::query()->where('blocked_id', $user->id)->pluck('blocker_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
