<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MemberMessage;
use App\Models\User;
use App\Services\Branding\BrandingService;
use App\Services\Messaging\MessageRecipients;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The member's messages: an inbox, sent items and a Gmail-style compose page, instead of mailto links. */
class MessageController extends Controller
{
    public function __construct(private readonly MessageRecipients $recipients)
    {
    }

    public function index(Request $request): View
    {
        return $this->mailbox($request, null);
    }

    public function show(Request $request, MemberMessage $message): View
    {
        abort_unless($message->isVisibleTo($request->user()), 404);

        if ((int) $message->recipient_user_id === (int) $request->user()->id && $message->read_at === null) {
            $message->forceFill(['read_at' => now()])->save();
        }

        return $this->mailbox($request, $message);
    }

    /**
     * Full-page compose, laid out like Gmail. ?to=team|member:5|church:3|event:9 fixes the recipient,
     * ?subject= prefills the subject and ?reply={message id} answers a message the member received.
     */
    public function compose(Request $request): View
    {
        $user = $request->user();
        $replyTo = null;
        $recipient = null;

        if ($request->filled('reply')) {
            $replyTo = MemberMessage::query()->with('sender')->find((int) $request->query('reply'));
            $canReply = $replyTo
                && $replyTo->isVisibleTo($user)
                && (int) $replyTo->recipient_user_id === (int) $user->id
                && $replyTo->sender instanceof User
                && $this->recipients->canMessageMember($user, $replyTo->sender);
            if (! $canReply) {
                $replyTo = null;
            } else {
                $recipient = $this->recipients->resolve($user, 'member:'.$replyTo->sender_id);
            }
        }

        if ($recipient === null && $request->filled('to')) {
            $recipient = $this->recipients->resolve($user, (string) $request->query('to'));
        }

        $subject = $replyTo
            ? (str_starts_with($replyTo->subject, 'Re: ') ? $replyTo->subject : 'Re: '.$replyTo->subject)
            : mb_substr(trim((string) $request->query('subject', '')), 0, 190);

        return view('youth.messages.compose', [
            'folder' => 'compose',
            'composing' => true,
            'recipient' => $recipient,
            'teamAvailable' => $this->recipients->teamEmail() !== null,
            'subject' => $subject,
            'replyTo' => $replyTo,
            'unread' => MemberMessage::query()->inboxOf($user)->whereNull('read_at')->count(),
            'sentCount' => MemberMessage::query()->sentBy($user)->count(),
        ]);
    }

    public function store(Request $request, BrandingService $branding): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', 'string', 'max:40'],
            'subject' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:10000'],
            'reply_to_id' => ['nullable', 'integer'],
        ], [], ['to' => 'recipient', 'body' => 'message']);

        $sender = $request->user();
        $recipient = $this->recipients->resolve($sender, $data['to']);
        if ($recipient === null) {
            throw ValidationException::withMessages(['to' => "You can't send a message to that recipient. Choose someone from the list."]);
        }

        $replyTo = null;
        if (! empty($data['reply_to_id'])) {
            $replyTo = MemberMessage::query()->find($data['reply_to_id']);
            if (! $replyTo || ! $replyTo->isVisibleTo($sender)) {
                $replyTo = null;
            }
        }

        $message = MemberMessage::query()->create([
            'sender_id' => $sender->id,
            'recipient_type' => $recipient['type'],
            'recipient_user_id' => $recipient['user_id'],
            'recipient_ref_id' => $recipient['ref_id'],
            'recipient_label' => $recipient['label'],
            'recipient_email' => $recipient['email'],
            'reply_to_id' => $replyTo?->id,
            'subject' => trim($data['subject']),
            'body' => trim($data['body']),
        ]);

        if ($recipient['email']) {
            $brand = $branding->data();
            try {
                Mail::send('emails.branded-message', [
                    'brand' => $brand,
                    'subjectLine' => $message->subject,
                    'heading' => $message->subject,
                    'recipientName' => $recipient['label'],
                    'messageBody' => 'From '.$sender->name.($sender->email ? ' ('.$sender->email.')' : '')." via the youth portal:\n\n".$message->body,
                    'actionUrl' => null,
                    'actionLabel' => null,
                ], function ($mail) use ($recipient, $message, $sender, $brand): void {
                    $mail->to($recipient['email'], $recipient['label'])
                        ->subject($message->subject.' | '.($brand['short_name'] ?? 'COU Youth Platform'));
                    if ($sender->email) {
                        $mail->replyTo($sender->email, $sender->name);
                    }
                });
                $message->forceFill(['emailed_at' => now()])->save();
            } catch (\Throwable $e) {
                Log::warning('Member message could not be emailed.', ['message_id' => $message->id, 'error' => $e->getMessage()]);

                return redirect()->route('youth.messages', ['folder' => 'sent'])
                    ->with('error', 'Your message is saved in Sent, but the email to '.$recipient['label'].' could not be delivered right now. Please try again later.');
            }
        }

        return redirect()->route('youth.messages', ['folder' => 'sent'])->with('success', 'Message sent to '.$recipient['label'].'.');
    }

    public function destroy(Request $request, MemberMessage $message): RedirectResponse
    {
        $user = $request->user();
        abort_unless($message->isVisibleTo($user), 404);

        $folder = 'sent';
        if ((int) $message->sender_id === (int) $user->id) {
            $message->sender_deleted_at = now();
        }
        if ((int) $message->recipient_user_id === (int) $user->id) {
            $message->recipient_deleted_at = now();
            $folder = 'inbox';
        }
        $message->save();

        return redirect()->route('youth.messages', ['folder' => $folder])->with('success', 'Message deleted.');
    }

    private function mailbox(Request $request, ?MemberMessage $current): View
    {
        $user = $request->user();
        $folder = $request->query('folder') === 'sent' ? 'sent' : 'inbox';
        if ($current !== null && $request->query('folder') === null) {
            $folder = (int) $current->recipient_user_id === (int) $user->id ? 'inbox' : 'sent';
        }
        $search = trim((string) $request->query('q', ''));

        $messages = MemberMessage::query()
            ->with(['sender:id,name,profile_photo', 'recipient:id,name'])
            ->when($folder === 'sent', fn ($q) => $q->sentBy($user), fn ($q) => $q->inboxOf($user))
            ->when($search !== '', fn ($q) => $q->where(fn ($b) => $b
                ->where('subject', 'like', "%{$search}%")
                ->orWhere('body', 'like', "%{$search}%")
                ->orWhere('recipient_label', 'like', "%{$search}%")))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        // Prefill the compose window from ?compose=church:4&subject=... links elsewhere in the portal.
        $prefill = null;
        if ($request->filled('compose')) {
            $prefill = $this->recipients->resolve($user, (string) $request->query('compose'));
            if ($prefill) {
                $prefill['subject'] = mb_substr(trim((string) $request->query('subject', '')), 0, 190);
            }
        }

        return view('youth.messages.index', [
            'folder' => $folder,
            'search' => $search,
            'messages' => $messages,
            'current' => $current?->loadMissing(['sender', 'recipient']),
            'unread' => MemberMessage::query()->inboxOf($user)->whereNull('read_at')->count(),
            'sentCount' => MemberMessage::query()->sentBy($user)->count(),
            'prefill' => $prefill,
            'canReply' => $current !== null
                && (int) $current->recipient_user_id === (int) $user->id
                && $current->sender instanceof User
                && $this->recipients->canMessageMember($user, $current->sender),
        ]);
    }
}
