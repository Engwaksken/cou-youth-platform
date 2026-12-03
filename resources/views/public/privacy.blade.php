@extends('public.layout')

@section('title', \App\Support\PageText::get('privacy.title'))

@section('content')
@php
    // Wording is edited under Admin > Page Content > Privacy Policy. These tokens
    // in the text become links, so they keep working whatever the wording says.
    $links = [
        'account_deletion_page' => new \Illuminate\Support\HtmlString('<a href="'.e(route('account.delete')).'">account deletion page</a>'),
        'support_email' => $supportEmail !== ''
            ? new \Illuminate\Support\HtmlString('<a href="mailto:'.e($supportEmail).'">'.e($supportEmail).'</a>')
            : 'the Church of Uganda Youth Ministry office',
    ];
    $sections = ['who', 'collect', 'use', 'share', 'retention', 'rights', 'delete', 'children', 'security', 'changes', 'contact'];
@endphp
<section class="hero">
    <h1>@pageText('privacy.title')</h1>
    <p>@pageText('privacy.intro')</p>
</section>

<article class="card legal">
    @foreach($sections as $section)
        <h2 @if($section === 'delete') id="delete" @endif>@pageText('privacy.'.$section.'_title')</h2>
        {{ \App\Support\PageText::rich('privacy.'.$section.'_body', $links) }}
    @endforeach
</article>

<style>.legal{max-width:820px;margin:0 auto 40px;padding:28px}.legal h2{margin:26px 0 8px}.legal h2:first-child{margin-top:0}.legal ul{padding-left:20px;display:grid;gap:6px}.legal p,.legal li{line-height:1.6}</style>
@endsection
