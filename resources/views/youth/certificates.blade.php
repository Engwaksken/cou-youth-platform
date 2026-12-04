@extends('youth.layout')
@section('title', 'My Certificates | COU Youth')
@section('youth_content')
<section class="hero">
    <h1>Things you've <span class="scribble">finished</span></h1>
    <p>Every certificate here is a course, event or leadership track you saw through to the end. That's worth celebrating.</p>
</section>

<div class="certificate-grid">
    @forelse($certificates as $certificate)
        <article class="certificate cert-{{ $certificate->kind }}">
            <span class="seal" aria-hidden="true"><i class="fas {{ $certificate->icon }}"></i></span>
            <span class="cert-label">{{ $certificate->label }}</span>
            <h2>{{ $certificate->title }}</h2>
            <p class="cert-date">{{ $certificate->date?->format('j F Y') }}</p>
            <p class="cert-no">No. {{ $certificate->number }}</p>
            <div class="cert-actions">
                <a class="btn btn-primary" href="{{ $certificate->view }}" target="_blank" rel="noopener"><i class="fas fa-eye" aria-hidden="true"></i> View</a>
                <a class="btn btn-ghost" href="{{ $certificate->download }}"><i class="fas fa-file-pdf" aria-hidden="true"></i> PDF</a>
            </div>
            @if($certificate->link)<a class="cert-link" href="{{ $certificate->link }}">{{ $certificate->link_label }} <i class="fas fa-arrow-right"></i></a>@endif
        </article>
    @empty
        <div class="card empty-card">
            <span class="empty-emoji" aria-hidden="true"><i class="fas fa-medal"></i></span>
            <h3>Your first one is closer than you think</h3>
            <p class="muted">Finish a course, attend an event or complete a leadership track and your certificate shows up here, ready to print or share.</p>
            <a class="btn btn-primary" href="{{ route('youth.learning') }}">Back to my courses</a>
        </div>
    @endforelse
</div>

<style>
.certificate-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px}
.certificate{position:relative;display:flex;flex-direction:column;align-items:center;text-align:center;gap:4px;padding:22px 18px 18px;background:#fffdf7;border:var(--bw) solid var(--edge);border-radius:var(--r-card);box-shadow:inset 0 0 0 7px #fffdf7,inset 0 0 0 8.5px var(--sun)}
.seal{width:48px;height:48px;border-radius:50%;display:grid;place-items:center;background:var(--sun);color:var(--ink);font-size:1.6rem;border:var(--bw) solid var(--edge);margin-bottom:10px;transform:rotate(calc(-8deg * var(--tilt)))}
.cert-label{font-size:.78rem;font-weight:800;color:var(--muted);letter-spacing:.04em}
.certificate h2{font-size:1.1rem;margin:4px 0 2px}
.cert-date{margin:0;font-weight:700;color:var(--primary)}
.cert-no{margin:0 0 10px;font-size:.8rem;color:var(--muted);font-variant-numeric:tabular-nums}
.cert-actions{display:flex;gap:8px;flex-wrap:wrap;justify-content:center;margin-top:auto}.cert-link{margin-top:10px;font-size:.85rem;font-weight:700;color:var(--primary);text-decoration:none}
.empty-card{grid-column:1/-1}
@media(max-width:1000px){.certificate-grid{grid-template-columns:1fr 1fr}}
@media(max-width:620px){.certificate-grid{grid-template-columns:1fr}}
</style>
@endsection
