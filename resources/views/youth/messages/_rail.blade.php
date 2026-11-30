{{-- Mailbox folders. Expects $folder ('inbox', 'sent' or 'compose'), $unread, $sentCount and optional $composing. --}}
<aside class="mail-rail" aria-label="Mail folders">
        <a class="mail-compose {{ ($composing ?? false) ? 'active' : '' }}" href="{{ route('youth.messages.compose') }}" @if($composing ?? false) aria-current="page" @endif><i class="fas fa-pen" aria-hidden="true"></i> Compose</a>
        <nav class="mail-folders">
            <a href="{{ route('youth.messages') }}" class="{{ $folder === 'inbox' ? 'active' : '' }}" @if($folder === 'inbox') aria-current="page" @endif><i class="fas fa-inbox" aria-hidden="true"></i> Inbox @if($unread)<span class="mail-count">{{ $unread }}</span>@endif</a>
            <a href="{{ route('youth.messages', ['folder' => 'sent']) }}" class="{{ $folder === 'sent' ? 'active' : '' }}" @if($folder === 'sent') aria-current="page" @endif><i class="fas fa-paper-plane" aria-hidden="true"></i> Sent <span class="mail-total">{{ $sentCount }}</span></a>
        </nav>
        <p class="mail-rail-note muted"><i class="fas fa-shield-halved" aria-hidden="true"></i> Messages to the team, churches and event organisers are delivered by email. Messages between members stay in the portal.</p>
    </aside>
