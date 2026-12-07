@extends('admin.layout')
@section('title', 'Course Departments')
@section('content')
<div class="page-head">
    <div><h1><i class="fas fa-sitemap"></i> Course Departments</h1><p>Group courses by area. Choose a course's department, and its tutors, when you add or edit the course.</p></div>
    <div class="actions"><a class="btn btn-light" href="{{ route('admin.courses.index') }}#courses-list"><i class="fas fa-book-bible"></i> Courses</a></div>
</div>
<nav class="tabs" aria-label="Filter departments">
    <a class="tab {{ $status === null ? 'active' : '' }}" href="{{ route('admin.course-departments.index') }}">All <span class="tab-count">{{ $counts['all'] }}</span></a>
    <a class="tab {{ $status === 'active' ? 'active' : '' }}" href="{{ route('admin.course-departments.index', ['status' => 'active']) }}">Active <span class="tab-count">{{ $counts['active'] }}</span></a>
    <a class="tab {{ $status === 'hidden' ? 'active' : '' }}" href="{{ route('admin.course-departments.index', ['status' => 'hidden']) }}">Hidden <span class="tab-count">{{ $counts['hidden'] }}</span></a>
</nav>
@if($status === 'hidden')<p class="muted">Hidden departments are not offered to learners as a filter. Their courses keep the department and stay visible if published.</p>@endif
@include('admin.course-departments._table')
@include('admin.course-departments._modals')
<style>.table-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;padding:16px 18px}.table-head h2{margin:0 0 4px}.department-courses{margin:6px 0 0;padding-left:18px;font-size:.85rem}.department-courses li{margin:2px 0}</style>
@endsection
