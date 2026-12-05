<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BirthdayGreeting;
use App\Models\SiteSetting;
use App\Models\YouthProfile;
use App\Services\Access\HierarchyScopeService;
use App\Services\Birthdays\BirthdayGreetings;
use App\Services\Notifications\FcmSender;
use App\Services\Sms\SmsSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Birthdays: upcoming birthdays for leaders to follow up (day and month only, within their own
 * churches), the log of greetings sent with how each was delivered, and, for platform admins,
 * the greeting settings.
 */
final class BirthdayController extends Controller
{
    public function __construct(private HierarchyScopeService $scope, private BirthdayGreetings $birthdays) {}

    public function index(Request $request, SmsSender $sms, FcmSender $fcm): View
    {
        $user = $request->user();
        $profiles = YouthProfile::query();
        $this->scope->scopeQuery($profiles, $user);

        $days = in_array((int) $request->query('days'), [7, 30], true) ? (int) $request->query('days') : 7;
        $upcoming = $this->birthdays->upcoming($profiles, $days);

        $year = $this->birthdays->today()->year;
        $log = BirthdayGreeting::query()->with(['user:id,name', 'organisationUnit:id,name'])->where('year', $year);
        $this->scope->scopeQuery($log, $user);
        $status = (string) $request->query('status', '');
        $stats = [
            'sent' => (clone $log)->where('status', 'sent')->count(),
            'app_only' => (clone $log)->where('status', 'app_only')->count(),
            'failed' => (clone $log)->where('status', 'failed')->count(),
        ];
        if (in_array($status, ['sent', 'app_only', 'failed'], true)) {
            $log->where('status', $status);
        }

        $log = $log->latest('sent_at')->paginate(20, ['*'], 'log_page')->withQueryString();

        return view('admin.birthdays.index', [
            'today' => $this->birthdays->today(),
            'days' => $days,
            'upcoming' => $upcoming,
            'log' => $log,
            'profileIds' => YouthProfile::query()->whereIn('user_id', $log->pluck('user_id'))->pluck('id', 'user_id'),
            'stats' => $stats,
            'status' => $status,
            'canConfigure' => $this->scope->isSuperAdmin($user),
            'settings' => [
                'enabled' => $this->birthdays->enabled(),
                'sms' => $this->birthdays->smsEnabled(),
                'message' => $this->birthdays->messageTemplate(),
                'smsReady' => $sms->isConfigured(),
                'pushReady' => $fcm->isConfigured() || filled(config('services.cou_push.bridge_url')),
            ],
        ]);
    }

    /** Send (or send again) one member's greeting now, e.g. after a failure. */
    public function resend(Request $request, YouthProfile $profile): RedirectResponse
    {
        abort_unless($this->scope->canManage($request->user(), $profile->organisation_unit_id), 403);
        abort_unless($profile->user && $profile->date_of_birth, 404);

        $today = $this->birthdays->today();
        $next = $this->birthdays->nextBirthday($profile->date_of_birth, $today->copy()->subDays(7));
        abort_unless($next->lte($today), 422, 'Greetings can be sent on the birthday or in the week after it.');

        $greeting = $this->birthdays->greet($profile->loadMissing('user'), $next, $request->user());

        return back()->with($greeting->status === 'failed' ? 'error' : 'success', match ($greeting->status) {
            'sent' => 'Birthday greeting sent to '.$profile->user->name.' ('.implode(', ', $greeting->channels()).').',
            'app_only' => 'Greeting saved in '.$profile->user->name."'s app notifications. They have no verified phone or email to reach them outside the app.",
            default => 'The greeting could not be sent: '.$greeting->error,
        });
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless($this->scope->isSuperAdmin($request->user()), 403);

        $data = $request->validate([
            'message' => 'required|string|min:10|max:480',
        ], ['message.max' => 'Keep the greeting under 480 characters so it fits in a few SMS.']);

        SiteSetting::set('birthday_greetings_enabled', $request->boolean('enabled') ? '1' : '0');
        SiteSetting::set('birthday_sms_enabled', $request->boolean('sms') ? '1' : '0');
        SiteSetting::set('birthday_message', trim($data['message']));

        return back()->with('success', 'Birthday greeting settings saved.');
    }
}
