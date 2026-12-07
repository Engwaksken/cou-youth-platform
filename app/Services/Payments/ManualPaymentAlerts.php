<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Http\Middleware\EnsureCmsModuleAccess;
use App\Models\Donation;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Services\Notifications\PlatformUpdateNotificationService;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Tells the admins who can confirm payments (super admins, finance admins, donations
 * managers, or anyone given that permission) that a member sent a transaction ID for a
 * merchant code / bank transfer payment: by email and push, with a link to it.
 */
final class ManualPaymentAlerts
{
    public function __construct(
        private readonly PlatformUpdateNotificationService $notifications,
        private readonly EnsureCmsModuleAccess $access,
    ) {}

    public function submitted(Donation $donation): void
    {
        try {
            $recipients = $this->recipients();
            if ($recipients->isEmpty()) {
                return;
            }

            $donation->loadMissing(['gateway:id,name,provider', 'campaign:id,title', 'user:id,name', 'course:id,title']);
            $amount = strtoupper((string) $donation->currency).' '.number_format((float) $donation->amount, 0);
            $who = $donation->donor_name ?: $donation->user?->name ?: 'A member';
            $purpose = match (true) {
                $donation->isContribution() => 'a membership contribution',
                $donation->isTuition() => 'tuition for the course "'.($donation->course?->title ?: 'a course').'"',
                default => $donation->campaign?->title ?: 'general youth ministry support',
            };

            $this->notifications->notifyUsers(
                $recipients,
                'Payment to confirm: '.$amount,
                $who.' says they paid '.$amount.' for '.$purpose.' using '.($donation->gateway?->name ?: 'a merchant code / bank transfer')
                    .', transaction ID '.($donation->external_transaction_id ?: '(none)').'.'
                    ."\n\nCheck the statement, then confirm or reject it in Donations. Confirming emails the member a receipt.",
                route('admin.donations.index', ['search' => $donation->external_transaction_id ?: $donation->reference]).'#donations-transactions',
                null,
                null,
                'all',
            );
        } catch (Throwable $exception) {
            // An alert that fails must never undo the member's payment record.
            report($exception);
        }
    }

    /** @return Collection<int, int> */
    public function recipients(): Collection
    {
        $userIds = UserOrganisationRole::query()->where('is_active', true)->distinct()->pluck('user_id');

        return User::query()->whereIn('id', $userIds)->get()
            ->filter(fn (User $user) => $this->access->allows($user, 'admin.donations.confirm'))
            ->map(fn (User $user) => (int) $user->id)
            ->values();
    }
}
