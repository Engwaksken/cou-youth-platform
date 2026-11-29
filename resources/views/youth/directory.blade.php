@extends('youth.layout')
@section('title', 'Youth Directory | COU Youth')
@section('youth_content')
<section class="hero">
    <span class="section-kicker">COMING SOON</span>
    <h1>Youth <span class="scribble">Directory</span></h1>
    <p>A safe way to find and connect with other young people in your parish, archdeaconry and diocese.</p>
</section>

<div class="card soon-card">
    <div class="soon-icon" aria-hidden="true"><i class="fas fa-address-book"></i></div>
    <div>
        <h2>We're still building this</h2>
        <p class="muted">The Youth Directory isn't open yet. When it opens:</p>
        <ul class="soon-points">
            <li><i class="fas fa-user-check" aria-hidden="true"></i> You choose whether to be listed, and what others can see.</li>
            <li><i class="fas fa-shield-halved" aria-hidden="true"></i> Contact details are never shown publicly, and members under 18 are protected by safeguarding rules.</li>
            <li><i class="fas fa-church" aria-hidden="true"></i> You can find members by church, fellowship or interest.</li>
        </ul>
        <p class="muted">In the meantime, you can meet people through a life group or your local fellowship.</p>
        <div class="soon-actions">
            <a class="btn btn-primary" href="{{ route('youth.life-groups') }}"><i class="fas fa-people-group" aria-hidden="true"></i> Find a life group</a>
            <a class="btn btn-light" href="{{ route('public.churches', ['type' => 'fellowship']) }}"><i class="fas fa-people-roof" aria-hidden="true"></i> Fellowships</a>
        </div>
    </div>
</div>

<style>
.soon-card{display:flex;gap:18px;align-items:flex-start;max-width:46rem;padding:24px}
.soon-card h2{margin:0 0 6px}
.soon-icon{width:52px;height:52px;min-width:52px;border-radius:14px;display:grid;place-items:center;background:var(--primary-soft,#f4f1fa);color:var(--primary);font-size:1.3rem}
.soon-points{list-style:none;margin:12px 0;padding:0;display:grid;gap:10px}
.soon-points li{display:flex;gap:10px;align-items:flex-start}
.soon-points i{width:18px;margin-top:4px;color:var(--primary)}
.soon-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px}
@media(max-width:640px){.soon-card{flex-direction:column}.soon-actions .btn{flex:1}}
</style>
@endsection
