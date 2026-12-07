@extends(\App\Support\PortalLayout::layout())
@section('title', $course->title)
@section(\App\Support\PortalLayout::section())
<nav class="detail-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('public.courses') }}"><i class="fas fa-arrow-left"></i> Back to Courses</a></nav>
<section class="course-detail-layout">
<article>
@if($course->showsImage())<img class="course-hero-image" src="{{ asset('storage/'.$course->image_path) }}" alt="{{ $course->title }}">@endif
<div class="course-heading"><span class="badge">{{ ucwords(str_replace('_',' ',$course->age_category ?: 'All ages')) }}</span><h1>{{ $course->title }}</h1>@if(!empty($course->description))<p class="course-lead">{{ $course->description }}</p>@endif</div>
<section class="card course-section"><div class="section-title"><span class="section-icon"><i class="fas fa-list-check"></i></span><div><h2>Course lessons</h2><p class="muted">{{ $course->lessons->count() }} {{ $course->lessons->count() === 1 ? 'lesson' : 'lessons' }}</p></div></div>
@if($course->lessons->isNotEmpty())
<div class="lesson-list">
@foreach($course->lessons as $index=>$lesson)
<div class="lesson-row">
<span class="lesson-number">{{ $index+1 }}</span>
<div class="lesson-body"><strong>{{ $lesson->title ?? 'Lesson '.($index+1) }}</strong>@if($lesson->durationLabel())<small class="muted"> · {{ $lesson->durationLabel() }}</small>@endif</div>
<span class="lesson-lock" title="Enrol to open this lesson"><i class="fas fa-lock" aria-hidden="true"></i></span>
</div>
@endforeach
</div>
@else<p class="muted">Lessons for this course are coming soon.</p>@endif
</section>
</article>
<aside class="course-sidebar"><div class="card course-action"><span class="action-icon" aria-hidden="true"><i class="{{ $course->iconClasses() }}"></i></span><h2>Start learning</h2>
<ul class="course-facts">@if($course->department)<li><i class="fas fa-sitemap" aria-hidden="true"></i> {{ $course->department->name }}</li>@endif @if($course->tutors->isNotEmpty())<li><i class="fas fa-chalkboard-user" aria-hidden="true"></i> {{ $course->tutors->count() === 1 ? 'Tutor' : 'Tutors' }}: {{ $course->tutors->pluck('name')->join(', ', ' and ') }}</li>@endif @if($course->periodLabel())<li><i class="fas fa-calendar-days" aria-hidden="true"></i> {{ $course->periodLabel() }}</li>@endif<li><i class="fas fa-award" aria-hidden="true"></i> Certificate at {{ $course->passMark() }}% or more</li>@if($course->requiresTuition())<li><i class="fas fa-graduation-cap" aria-hidden="true"></i> Tuition {{ $course->tuitionLabel() }}: lessons are free to study, the certificate is issued once tuition is paid</li>@else<li><i class="fas fa-gift" aria-hidden="true"></i> Free course</li>@endif</ul>
@if($course->availability() === 'closed')
<p class="muted">Enrolment for this course has closed.</p><button class="btn btn-wide" type="button" disabled>Enrolment closed</button>
@else
@auth
<p class="muted">Enrol to open the lessons in your youth portal and track your progress there.</p><form method="POST" action="{{ route('youth.courses.enrol',$course) }}">@csrf<button class="btn btn-primary btn-wide" type="submit">Enrol in course</button></form>
@else
<p class="muted">Sign in and enrol to open the lessons and save your progress in your youth portal.</p><a class="btn btn-primary btn-wide" href="{{ route('login') }}">Youth Login</a><a class="btn btn-wide" href="{{ route('register') }}">Create Account</a>
@endauth
@endif
<style>.course-facts{list-style:none;margin:0 0 12px;padding:0;display:grid;gap:6px;font-size:.88rem}.course-facts li{display:flex;gap:8px;align-items:center}.course-facts i{color:var(--primary)}</style>
</div></aside>
</section>
@if($relatedCourses->isNotEmpty())<section class="related-section"><h2>More discipleship courses</h2><div class="grid">@foreach($relatedCourses as $related)<a class="card related-card" href="{{ route('public.courses.show',$related) }}"><span class="related-icon" aria-hidden="true"><i class="{{ $related->iconClasses() }}"></i></span><h3>{{ $related->title }}</h3><p class="muted">{{ \Illuminate\Support\Str::limit($related->description ?: 'Discipleship course',120) }}</p><span class="detail-link">View course <i class="fas fa-arrow-right"></i></span></a>@endforeach</div></section>@endif
<style>
.detail-breadcrumb{margin-bottom:20px}.detail-breadcrumb a{display:inline-flex;gap:8px;align-items:center;color:var(--primary);font-weight:800}.course-detail-layout{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(260px,.65fr);gap:24px;align-items:start}.course-hero-image{width:100%;max-height:440px;object-fit:cover;border-radius:10px;display:block;margin-bottom:22px}.course-heading{margin-bottom:22px}.course-heading h1{font-size:clamp(1.6rem,3.6vw,2.3rem);line-height:1.1;margin:8px 0}.course-lead{font-size:1.08rem;color:var(--muted);line-height:1.65}.course-section{padding:16px}.section-title{display:flex;gap:12px;align-items:center;margin-bottom:18px}.section-title h2,.section-title p{margin:0}.section-icon,.action-icon,.related-icon{width:46px;height:46px;min-width:46px;border-radius:10px;background:#f0ebf8;color:var(--primary);display:grid;place-items:center}.lesson-list{display:grid;gap:10px}.lesson-row{display:flex;gap:12px;align-items:flex-start;padding:14px;border:1px solid var(--border);border-radius:10px;background:#faf9fc}.lesson-complete{border-left:4px solid var(--primary)}.lesson-number{width:34px;height:34px;min-width:34px;border-radius:8px;background:var(--primary);color:#fff;display:grid;place-items:center;font-weight:900}.lesson-body{flex:1}.lesson-row p{margin:5px 0 0}.lesson-row{align-items:center}.lesson-lock{color:var(--muted)}.lesson-media{display:inline-flex;gap:6px;align-items:center;margin-top:8px;color:var(--primary);font-weight:800;font-size:.85rem}.lesson-action{white-space:nowrap}.complete-label{color:var(--primary);font-weight:800;font-size:.82rem;white-space:nowrap}.course-sidebar{position:sticky;top:92px}.course-action{text-align:center;padding:18px}.action-icon{margin:0 auto 10px;width:42px;height:42px}.course-action h2{margin:0 0 8px}.btn-wide{width:100%;margin-top:8px}.progress-value{font-size:1.5rem;font-weight:900;color:var(--primary);margin:12px 0 7px}.progress-track{height:9px;border-radius:999px;background:#e9e4ef;overflow:hidden}.progress-track span{display:block;height:100%;background:var(--primary);border-radius:999px}.related-section{margin-top:36px}.section-kicker{color:var(--primary);font-size:.72rem;font-weight:900;letter-spacing:.12em}.related-card{display:block;color:inherit}.related-icon{margin-bottom:12px}.detail-link{color:var(--primary);font-weight:800}@media(max-width:850px){.course-detail-layout{grid-template-columns:1fr}.course-sidebar{position:static}.lesson-row{flex-wrap:wrap}.lesson-action{width:100%}}
</style>
@endsection