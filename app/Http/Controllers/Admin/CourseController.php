<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\OrganisationUnit;
use App\Services\Access\HierarchyScopeService;
use App\Services\Courses\LessonMedia;
use App\Services\Insights\ProgressInsights;
use App\Services\Notifications\PlatformUpdateNotificationService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class CourseController extends Controller
{
    public function __construct(
        private PlatformUpdateNotificationService $updates,
        private HierarchyScopeService $scope,
        private LessonMedia $media,
        private ProgressInsights $insights,
        private \App\Services\Courses\LessonQuizBuilder $quizzes,
        private \App\Services\Access\CourseAccess $access,
    ) {}

    public function index(Request $request): View
    {
        $base = Course::query();
        // Admins see their hierarchy's courses; tutors also see the courses they teach.
        $this->access->scopeQuery($base, $request->user());

        $query = (clone $base)->with(['lessons.quiz', 'department:id,name', 'tutors:id,name,email'])->withCount('lessons');
        $departmentId = $request->integer('department') ?: null;
        if ($departmentId) {
            $query->where('course_department_id', $departmentId);
        }
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('age_category', 'like', "%{$search}%");
            });
        }

        if ($status === 'published') {
            $query->where('is_published', true);
        } elseif ($status === 'draft') {
            $query->where('is_published', false);
        }

        $allowedUnitIds = $this->scope->allowedUnitIds($request->user());
        $units = OrganisationUnit::query()
            ->when(! $this->scope->isSuperAdmin($request->user()), fn ($builder) => $builder->whereIn('id', $allowedUnitIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        $courseIds = (clone $base)->select('id');
        $certificates = DB::table('course_certificates')->whereIn('course_id', $courseIds);
        $enrolled = DB::table('course_enrolments')->whereIn('course_id', $courseIds)->count();
        $certTotal = (clone $certificates)->count();
        $examIds = \App\Models\CourseQuiz::query()->exams()->whereIn('course_id', $courseIds)->select('id');
        $examAttempts = DB::table('quiz_attempts')->whereIn('course_quiz_id', $examIds);
        $examTakers = (clone $examAttempts)->distinct()->count('user_id');
        $examPassers = (clone $examAttempts)->where('passed', true)->distinct()->count('user_id');

        // Tuition can be charged in UGX or any currency a payment method takes.
        $tuitionCurrencies = collect(['UGX'])
            ->merge(\Illuminate\Support\Facades\Schema::hasTable('payment_gateways')
                ? \App\Models\PaymentGateway::query()->pluck('currency')->map(fn ($c) => strtoupper((string) $c))
                : [])
            ->filter()->unique()->values();

        $courses = $query->latest()->paginate(12)->withQueryString();
        $user = $request->user();

        return view('admin.courses.index', [
            'tuitionCurrencies' => $tuitionCurrencies,
            'courses' => $courses,
            'departments' => \App\Models\CourseDepartment::query()->ordered()
                ->with(['courses' => fn ($q) => $q->orderBy('title')->select(['id', 'title', 'is_published', 'course_department_id'])])
                ->withCount('courses')->get(),
            'departmentId' => $departmentId,
            // Users with the Tutor role, offered in the course form.
            'tutorOptions' => \App\Models\User::query()
                ->whereHas('organisationRoles', fn ($q) => $q->where('is_active', true)->where('role', \App\Services\Access\CourseAccess::TUTOR_ROLE))
                ->orderBy('name')->get(['id', 'name', 'email']),
            // Tutors work on their courses' lessons and quizzes, not on the course settings.
            'isTutorOnly' => $this->access->isTutorOnly($user),
            // Departments are shared by every church: super admins and content managers.
            'canManageDepartments' => $this->scope->isSuperAdmin($user) || (bool) $user?->organisationRoles()->where('is_active', true)->where('role', 'content_manager')->exists(),
            'settingsCourseIds' => $courses->getCollection()->filter(fn (Course $c) => $this->access->canManageSettings($user, $c))->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'units' => $units,
            'stats' => [
                'total' => (clone $base)->count(),
                'published' => (clone $base)->where('is_published', true)->count(),
                'draft' => (clone $base)->where('is_published', false)->count(),
                'lessons' => Lesson::query()->whereIn('course_id', $courseIds)->count(),
            ],
            'certStats' => [
                'total' => $certTotal,
                'month' => (clone $certificates)->where('issued_at', '>=', now()->startOfMonth())->count(),
                'rate' => $enrolled > 0 ? (int) round($certTotal / $enrolled * 100) : null,
                'exam_pass' => $examTakers > 0 ? (int) round($examPassers / $examTakers * 100) : null,
            ],
            'filters' => ['q' => $search, 'status' => $status, 'department' => $departmentId],
            'charts' => [
                'enrolments' => $this->insights->monthly(DB::table('course_enrolments')->whereIn('course_id', $courseIds)),
                'completions' => $this->insights->weekly(
                    DB::table('lesson_progress')->whereNotNull('completed_at')
                        ->whereIn('lesson_id', Lesson::query()->whereIn('course_id', $courseIds)->select('id')),
                    'completed_at',
                ),
                'lessonsAdded' => $this->insights->monthly(Lesson::query()->whereIn('course_id', $courseIds)),
                'progress' => $this->insights->courseProgress($courseIds),
                'certificates' => $this->insights->monthly(clone $certificates, 'issued_at'),
                'certificatesByCourse' => DB::table('course_certificates')
                    ->join('courses', 'courses.id', '=', 'course_certificates.course_id')
                    ->whereIn('course_certificates.course_id', $courseIds)
                    ->groupBy('courses.id', 'courses.title')
                    ->orderByDesc('total')->limit(8)
                    ->get(['courses.id', 'courses.title', DB::raw('COUNT(*) as total')])
                    ->map(function ($row) {
                        $enrolledHere = DB::table('course_enrolments')->where('course_id', $row->id)->count();

                        return [
                            'label' => $row->title,
                            'value' => (int) $row->total,
                            'note' => $enrolledHere > 0 ? round($row->total / $enrolledHere * 100).'% of '.number_format($enrolledHere).' enrolled' : null,
                        ];
                    })->all(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        if (($data['visual_type'] ?? 'icon') === 'image' && ! $request->hasFile('image')) {
            throw ValidationException::withMessages(['image' => ['Upload a card image when Image is selected.']]);
        }
        $data = $this->storeVisualFiles($request, $data);
        $tutorIds = $data['tutor_ids'] ?? [];
        unset($data['tutor_ids']);
        $course = Course::create([...$data, 'is_published' => $request->boolean('is_published')]);
        // The form always sends the list (an empty one clears it); other callers leave tutors alone.
        if ($request->has('tutor_ids') || $request->boolean('sync_tutors')) {
            $course->tutors()->sync($tutorIds);
        }

        if ($course->is_published) {
            $this->updates->notifyYouth(
                'New course: '.$course->title,
                $course->description ?: 'A new learning course is available on the Church of Uganda Youth Platform.',
                route('public.courses.show', $course),
                $course->organisation_unit_id,
                $course->age_category,
                $request->user()?->id,
                'discipleship',
            );
        }

        return back()->with('success', 'Course created.');
    }

    public function update(Request $request, Course $course)
    {
        $this->authoriseUnit($request, $course->organisation_unit_id);
        $data = $this->validated($request);
        $this->authoriseUnit($request, $data['organisation_unit_id'] ?? null);

        if (($data['visual_type'] ?? 'icon') === 'image' && ! $request->hasFile('image') && ! $course->image_path) {
            throw ValidationException::withMessages(['image' => ['Upload a card image when Image is selected.']]);
        }
        $wasPublished = (bool) $course->is_published;
        $data = $this->storeVisualFiles($request, $data, $course);
        $tutorIds = $data['tutor_ids'] ?? [];
        unset($data['tutor_ids']);
        $course->update([...$data, 'is_published' => $request->boolean('is_published')]);
        // The form always sends the list (an empty one clears it); other callers leave tutors alone.
        if ($request->has('tutor_ids') || $request->boolean('sync_tutors')) {
            $course->tutors()->sync($tutorIds);
        }

        if ($course->is_published) {
            $this->updates->notifyYouth(
                $wasPublished ? 'Course updated: '.$course->title : 'New course: '.$course->title,
                $course->description ?: 'Course information has been updated on the Church of Uganda Youth Platform.',
                route('public.courses.show', $course),
                $course->organisation_unit_id,
                $course->age_category,
                $request->user()?->id,
                'discipleship',
            );
        }

        return back()->with('success', 'Course updated.');
    }

    public function destroy(Request $request, Course $course)
    {
        $this->authoriseUnit($request, $course->organisation_unit_id);

        $title = $course->title;
        $wasPublished = (bool) $course->is_published;
        $unitId = $course->organisation_unit_id;
        $ageCategory = $course->age_category;

        foreach ([$course->image_path, $course->banner_path] as $path) {
            if ($path) Storage::disk('public')->delete($path);
        }
        $course->lessons()->whereNotNull('media_path')->get()->each(fn (Lesson $lesson) => $this->media->delete($lesson));
        $course->delete();

        if ($wasPublished) {
            $this->updates->notifyYouth(
                'Course removed: '.$title,
                'This course is no longer available on the Church of Uganda Youth Platform.',
                null,
                $unitId,
                $ageCategory,
                $request->user()?->id,
                'discipleship',
            );
        }

        return back()->with('success', 'Course deleted.');
    }

    public function storeLesson(Request $request, Course $course)
    {
        $this->authoriseTeach($request, $course);

        // The form sends lessons[0..n]; a single lesson posted flat still works.
        $rows = $request->input('lessons');
        $prefix = is_array($rows) ? 'lessons.' : null;
        $rows = is_array($rows) ? $rows : [$request->except(['_token', 'media_file'])];

        $rules = [];
        $names = [];
        $position = 0;
        foreach ($rows as $index => $row) {
            $key = $prefix === null ? '' : $prefix.$index;
            $rules += $this->media->rules($key, is_array($row) ? ($row['media_type'] ?? null) : null, true);
            $names += $this->media->attributeNames($key, count($rows) > 1 ? 'lesson '.(++$position) : 'lesson');
        }
        if ($prefix !== null) {
            $rules['lessons'] = ['required', 'array', 'min:1', 'max:30'];
        }
        $validated = $request->validate($rules, $this->media->messages(), $names);
        $validatedRows = $prefix === null ? [$validated] : $validated['lessons'];

        // Check every quick quiz before saving anything.
        $quizzes = [];
        foreach ($validatedRows as $index => $row) {
            $quizzes[$index] = $this->quizzes->questions($row['quiz_questions'] ?? [], $prefix === null ? 'quiz_questions' : "lessons.{$index}.quiz_questions");
        }

        $nextPosition = (int) $course->lessons()->max('position');
        $created = collect();
        foreach ($validatedRows as $index => $row) {
            $file = $request->file($prefix === null ? 'media_file' : "lessons.{$index}.media_file");
            unset($row['quiz_questions']);
            $lesson = $course->lessons()->create([
                ...$this->media->attributes($row, $file instanceof UploadedFile ? $file : null, null, $course->id),
                'position' => $row['position'] ?? ++$nextPosition,
            ]);
            $this->quizzes->create($lesson, $quizzes[$index], (bool) $lesson->is_published);
            $created->push($lesson);
        }

        $published = $created->where('is_published', true);
        if ($course->is_published && $published->isNotEmpty()) {
            $this->updates->notifyYouth(
                $published->count() === 1 ? 'New lesson in '.$course->title : $published->count().' new lessons in '.$course->title,
                $published->count() === 1
                    ? 'A new lesson, "'.$published->first()->title.'", is now available.'
                    : 'New lessons are available: '.$published->pluck('title')->map(fn ($t) => '"'.$t.'"')->join(', ', ' and ').'.',
                route('public.courses.show', $course),
                $course->organisation_unit_id,
                $course->age_category,
                $request->user()?->id,
                'discipleship',
            );
        }

        return back()->with('success', $created->count() === 1 ? 'Lesson added.' : $created->count().' lessons added.');
    }

    public function updateLesson(Request $request, Course $course, Lesson $lesson)
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $this->authoriseTeach($request, $course);

        $type = $request->input('media_type') ?: null;
        // A new file is needed only when switching to a file type with none saved.
        $needsFile = $type !== null && $type !== 'url' && ! ($lesson->media_path && $lesson->media_type === $type);
        $data = $request->validate($this->media->rules('', $type, $needsFile), $this->media->messages(), $this->media->attributeNames('', 'lesson'));

        $questions = $this->quizzes->questions($data['quiz_questions'] ?? [], 'quiz_questions');
        unset($data['quiz_questions']);

        $file = $request->file('media_file');
        $lesson->update([
            ...$this->media->attributes($data, $file instanceof UploadedFile ? $file : null, $lesson),
            'position' => $data['position'] ?? $lesson->position,
        ]);
        $this->quizzes->create($lesson, $questions, (bool) $lesson->is_published);

        return back()->with('success', 'Lesson updated.');
    }

    public function lessonMedia(Request $request, Course $course, Lesson $lesson)
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $this->authoriseTeach($request, $course);

        return $this->media->respond($lesson);
    }

    public function destroyLesson(Request $request, Course $course, Lesson $lesson)
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $this->authoriseTeach($request, $course);
        $this->media->delete($lesson);
        $lesson->delete();
        return back()->with('success', 'Lesson deleted.');
    }

    /** Who is enrolled, how far they are, their scores, certificates and tuition. */
    public function learners(Request $request, Course $course): View
    {
        $this->authoriseTeach($request, $course);
        $search = trim((string) $request->query('q', ''));

        $enrolments = \App\Models\CourseEnrolment::query()->where('course_id', $course->id)
            ->with('user:id,name,email')
            ->when($search !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->orderByRaw('completed_at IS NULL')->orderByDesc('progress_percent')->latest()
            ->paginate(25)->withQueryString();

        $userIds = $enrolments->getCollection()->pluck('user_id');
        $lessonIds = $course->lessons()->where('is_published', true)->select('id');
        $quizIds = $course->quizzes()->select('id');
        $tuition = app(\App\Services\Courses\CourseTuition::class);

        return view('admin.courses.learners', [
            'course' => $course->load(['department:id,name', 'tutors:id,name']),
            'enrolments' => $enrolments,
            'lessonsTotal' => $course->lessons()->where('is_published', true)->count(),
            'lessonsDone' => DB::table('lesson_progress')->whereIn('lesson_id', $lessonIds)->whereIn('user_id', $userIds)->whereNotNull('completed_at')
                ->selectRaw('user_id, COUNT(*) as total')->groupBy('user_id')->pluck('total', 'user_id'),
            'bestScores' => DB::table('quiz_attempts')->whereIn('course_quiz_id', $quizIds)->whereIn('user_id', $userIds)
                ->selectRaw('user_id, MAX(percentage) as best')->groupBy('user_id')->pluck('best', 'user_id'),
            'certificates' => \App\Models\CourseCertificate::query()->where('course_id', $course->id)->whereIn('user_id', $userIds)->pluck('issued_at', 'user_id'),
            'tuition' => $course->requiresTuition()
                ? $enrolments->getCollection()->mapWithKeys(fn ($e) => [$e->user_id => $e->user ? $tuition->status($course, $e->user) : null])
                : collect(),
            'stats' => [
                'enrolled' => \App\Models\CourseEnrolment::query()->where('course_id', $course->id)->count(),
                'completed' => \App\Models\CourseEnrolment::query()->where('course_id', $course->id)->whereNotNull('completed_at')->count(),
                'certificates' => \App\Models\CourseCertificate::query()->where('course_id', $course->id)->count(),
            ],
            'search' => $search,
        ]);
    }

    /** Lessons, quizzes and learners: the course's admins and its tutors. */
    private function authoriseTeach(Request $request, Course $course): void
    {
        abort_unless($this->access->canTeach($request->user(), $course), 403);
    }

    private function authoriseUnit(Request $request, mixed $unitId): void
    {
        // Tutors never change a course's settings, whatever unit their role names.
        abort_if($this->access->isTutorOnly($request->user()), 403);
        $normalised = $unitId === null || $unitId === '' ? null : (int) $unitId;
        if (! $this->scope->canManage($request->user(), $normalised)) {
            abort(403);
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:190',
            'description' => 'nullable|string',
            'organisation_unit_id' => 'nullable|exists:organisation_units,id',
            'age_category' => 'required|in:teen,youth,young_adult,all',
            'is_published' => 'sometimes|boolean',
            'visual_type' => 'required|in:icon,image',
            'icon_class' => 'nullable|string|max:100|required_if:visual_type,icon',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'banner' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:6144',
            'remove_image' => 'sometimes|boolean',
            'remove_banner' => 'sometimes|boolean',
            'available_from' => 'nullable|date',
            'available_until' => 'nullable|date|after:available_from',
            'pass_mark' => 'nullable|integer|min:1|max:100',
            'requires_payment' => 'sometimes|boolean',
            'tuition_amount' => 'nullable|required_if:requires_payment,1|numeric|min:100|max:100000000',
            'tuition_currency' => 'nullable|string|size:3',
            'course_department_id' => 'nullable|integer|exists:course_departments,id',
            // Only users with the Tutor role can be assigned.
            'tutor_ids' => 'nullable|array|max:20',
            'tutor_ids.*' => ['integer', \Illuminate\Validation\Rule::exists('user_organisation_roles', 'user_id')->where('role', \App\Services\Access\CourseAccess::TUTOR_ROLE)->where('is_active', true)],
        ], [
            'tutor_ids.*.exists' => 'Only users with the Tutor role can be assigned to a course.',
            'available_until.after' => 'The close date must be after the open date.',
            'tuition_amount.required_if' => 'Enter the tuition amount for a paid course.',
        ], [
            'available_from' => 'opens on', 'available_until' => 'closes on', 'pass_mark' => 'pass mark',
            'tuition_amount' => 'tuition amount', 'tuition_currency' => 'currency',
            'course_department_id' => 'department',
        ]);
        $data['pass_mark'] = (int) ($data['pass_mark'] ?? 70);
        // Free or paid. A free course keeps no tuition amount.
        $data['requires_payment'] = (bool) ($data['requires_payment'] ?? false);
        $data['tuition_amount'] = $data['requires_payment'] ? $data['tuition_amount'] : null;
        $data['tuition_currency'] = strtoupper((string) ($data['tuition_currency'] ?? 'UGX')) ?: 'UGX';

        return $data;
    }

    private function storeVisualFiles(Request $request, array $data, ?Course $course = null): array
    {
        unset($data['image'], $data['banner'], $data['remove_image'], $data['remove_banner']);

        if ($request->boolean('remove_image') && $course?->image_path) {
            Storage::disk('public')->delete($course->image_path);
            $data['image_path'] = null;
        }

        if ($request->hasFile('image')) {
            if ($course?->image_path) Storage::disk('public')->delete($course->image_path);
            $data['image_path'] = $request->file('image')->store('courses/cards', 'public');
        }

        if ($request->boolean('remove_banner') && $course?->banner_path) {
            Storage::disk('public')->delete($course->banner_path);
            $data['banner_path'] = null;
        }

        if ($request->hasFile('banner')) {
            if ($course?->banner_path) Storage::disk('public')->delete($course->banner_path);
            $data['banner_path'] = $request->file('banner')->store('courses/banners', 'public');
        }

        return $data;
    }
}
