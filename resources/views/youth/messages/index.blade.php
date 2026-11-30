@extends('youth.layout')
@section('title', ($current ? $current->subject.' | ' : '').'Messages | COU Youth')
@section('youth_content')
@php
    $me = auth()->user();
    $avatarFor = function (?string $name): string {
        return \Illuminate\Support\Str::of((string) $name)->trim()->explode(' ')->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: '?';
    };
    $typeIcons = ['team' => 'fa-people-group', 'church' => 'fa-church', 'event' => 'fa-calendar-days', 'member' => 'fa-user'];
@endphp
<div class="mail {{ $current ? 'has-reading' : '' }}">
    @include('youth.messages._rail')

    <section class="mail-list card" aria-label="{{ $folder === 'sent' ? 'Sent messages' : 'Inbox' }}">
        <form class="mail-search" method="GET" action="{{ route('youth.messages') }}" role="search">
            @if($folder === 'sent')<input type="hidden" name="folder" value="sent">@endif
            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
            <label class="sr-only" for="mail-q">Search mail</label>
            <input id="mail-q" name="q" value="{{ $search }}" maxlength="100" placeholder="Search mail">
            @if($search !== '')<a href="{{ route('youth.messages', $folder === 'sent' ? ['folder' => 'sent'] : []) }}" aria-label="Clear search"><i class="fas fa-xmark" aria-hidden="true"></i></a>@endif
        </form>
        @forelse($messages as $message)
            @php
                $incoming = (int) $message->recipient_user_id === (int) $me->id && $folder === 'inbox';
                $who = $incoming ? ($message->sender?->name ?? 'Member') : $message->recipient_label;
                $isUnread = $incoming && $message->read_at === null;
                $isCurrent = $current && $current->id === $message->id;
            @endphp
            <a class="mail-row {{ $isUnread ? 'unread' : '' }} {{ $isCurrent ? 'current' : '' }}" href="{{ route('youth.messages.show', ['message' => $message, 'folder' => $folder]) }}" @if($isCurrent) aria-current="true" @endif>
                <span class="mail-avatar" aria-hidden="true">@if(! $incoming && $message->recipient_type !== 'member')<i class="fas {{ $typeIcons[$message->recipient_type] ?? 'fa-envelope' }}"></i>@else{{ $avatarFor($who) }}@endif</span>
                <span class="mail-who">{{ $folder === 'sent' ? 'To: ' : '' }}{{ $who }}</span>
                <span class="mail-snippet"><strong>{{ $message->subject }}</strong> <span class="muted">&ndash; {{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $message->body), 90) }}</span></span>
                <time class="mail-time" datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->isToday() ? $message->created_at->format('H:i') : $message->created_at->format('d M') }}</time>
                @if($isUnread)<span class="sr-only">Unread</span>@endif
            </a>
        @empty
            <div class="mail-empty">
                <i class="fas {{ $folder === 'sent' ? 'fa-paper-plane' : 'fa-inbox' }}" aria-hidden="true"></i>
                <h2>{{ $search !== '' ? 'No messages match your search' : ($folder === 'sent' ? 'Nothing sent yet' : 'Your inbox is empty') }}</h2>
                <p class="muted">{{ $folder === 'sent' ? 'Messages you send appear here.' : 'Replies from other members appear here.' }}</p>
                <a class="btn btn-primary" href="{{ route('youth.messages.compose') }}"><i class="fas fa-pen" aria-hidden="true"></i> Write a message</a>
            </div>
        @endforelse
        @if($messages->hasPages())<div class="mail-pages">{{ $messages->links() }}</div>@endif
    </section>

    @if($current)
        @php
            $fromMe = (int) $current->sender_id === (int) $me->id;
            $fromName = $fromMe ? 'You' : ($current->sender?->name ?? 'Member');
        @endphp
        <article class="mail-read card" aria-labelledby="mail-subject">
            <div class="mail-read-tools">
                <a class="mail-back" href="{{ route('youth.messages', $folder === 'sent' ? ['folder' => 'sent'] : []) }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back</a>
                <form method="POST" action="{{ route('youth.messages.destroy', $current) }}">@csrf @method('DELETE')<button class="mail-icon-btn" type="submit" aria-label="Delete message" title="Delete"><i class="fas fa-trash-can" aria-hidden="true"></i></button></form>
            </div>
            <h1 id="mail-subject">{{ $current->subject }}</h1>
            <div class="mail-head">
                <span class="mail-avatar big" aria-hidden="true">{{ $avatarFor($fromMe ? $me->name : $fromName) }}</span>
                <div>
                    <strong>{{ $fromName }}</strong>
                    <small>to {{ (int) $current->recipient_user_id === (int) $me->id ? 'you' : $current->recipient_label }}</small>
                </div>
                <time datetime="{{ $current->created_at->toIso8601String() }}">{{ $current->created_at->format('D j M Y, H:i') }}</time>
            </div>
            <div class="mail-body">{!! nl2br(e($current->body)) !!}</div>
            @if($fromMe && $current->recipient_email)
                <p class="mail-status muted"><i class="fas {{ $current->emailed_at ? 'fa-check' : 'fa-triangle-exclamation' }}" aria-hidden="true"></i> {{ $current->emailed_at ? 'Delivered by email. Replies go to your email address.' : 'Saved, but not yet delivered by email.' }}</p>
            @endif
            @if($canReply)
                <a class="btn btn-light mail-reply" href="{{ route('youth.messages.compose', ['reply' => $current->id]) }}" data-reply-to="{{ $current->id }}"><i class="fas fa-reply" aria-hidden="true"></i> Reply</a>
            @endif
        </article>
    @endif
</div>

@include('youth.messages._styles')
@endsection
