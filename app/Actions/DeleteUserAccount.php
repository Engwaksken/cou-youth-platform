<?php

declare(strict_types=1);

namespace App\Actions;

use App\Http\Controllers\Admin\GuardsSuperAdminMutations;
use App\Models\User;
use App\Support\UserProfilePhoto;
use Illuminate\Support\Facades\DB;

/**
 * Permanently deletes a member's own account (App Store / Google Play
 * self-service deletion). Related records are removed or detached by the
 * database's cascadeOnDelete / nullOnDelete foreign keys.
 */
final class DeleteUserAccount
{
    use GuardsSuperAdminMutations;

    public function __invoke(User $user): void
    {
        $this->withinSuperAdminMutationLock(function () use ($user): void {
            $user->refresh();
            $this->guardLastSuperAdminUserDeletion($user);
            $user->tokens()->delete();

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }

            $user->delete();
        });

        UserProfilePhoto::delete($user);
    }
}
