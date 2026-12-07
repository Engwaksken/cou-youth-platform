@extends('admin.layout')
@section('title', 'Course Departments')
@section('content')
<div class="page-head">
    <div><h1><i class="fas fa-sitemap"></i> Course Departments</h1><p>Group courses by area. Choose a course's department, and its tutors, when you add or edit the course.</p></div>
    <div class="actions"><a class="btn btn-light" href="{{ route('admin.courses.index') }}#courses-list"><i class="fas fa-book-bible"></i> Courses</a></div>
</div>
@include('admin.course-departments._table')
@include('admin.course-departments._modals')
<style>.table-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;padding:16px 18px}.table-head h2{margin:0 0 4px}</style>
@endsection
