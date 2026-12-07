<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseDepartment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Departments group courses, e.g. Leadership, Bible Study or Life Skills. */
final class CourseDepartmentController extends Controller
{
    public function index(): \Illuminate\View\View
    {
        return view('admin.course-departments.index', [
            'departments' => CourseDepartment::query()->ordered()->withCount('courses')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        CourseDepartment::query()->create($this->validated($request));

        return $this->back()->with('success', 'Department added.');
    }

    public function update(Request $request, CourseDepartment $courseDepartment): RedirectResponse
    {
        $courseDepartment->update($this->validated($request, $courseDepartment));

        return $this->back()->with('success', 'Department updated.');
    }

    public function destroy(CourseDepartment $courseDepartment): RedirectResponse
    {
        // Its courses stay, without a department.
        $count = $courseDepartment->courses()->count();
        $courseDepartment->delete();

        return $this->back()
            ->with('success', $count > 0 ? 'Department deleted. Its '.$count.' '.($count === 1 ? 'course is' : 'courses are').' now without a department.' : 'Department deleted.');
    }

    private function back(): RedirectResponse
    {
        $previous = url()->previous();

        return str_contains($previous, '/admin/courses')
            ? redirect()->to(route('admin.courses.index').'#courses-departments')
            : redirect()->route('admin.course-departments.index');
    }

    private function validated(Request $request, ?CourseDepartment $department = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('course_departments', 'name')->ignore($department?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ], ['name.unique' => 'There is already a department with this name.']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
