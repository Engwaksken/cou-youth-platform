<?php

declare(strict_types=1);

namespace App\Services\Courses;

use App\Models\Course;
use App\Models\Donation;
use App\Models\User;
use App\Services\Payments\DonationReceipts;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Tuition for paid courses. Lessons and quizzes stay open to everyone; the
 * certificate is issued only once the learner's confirmed payments for the
 * course cover the tuition. Payments are donations rows linked by course_id.
 */
final class CourseTuition
{
    private static ?bool $tracked = null;

    /** False until the migration that links payments to courses has run. */
    public static function tracked(): bool
    {
        if (self::$tracked === null) {
            try {
                self::$tracked = Schema::hasColumn('donations', 'course_id');
            } catch (\Throwable) {
                return false;
            }
        }

        return self::$tracked;
    }

    /** Confirmed tuition paid by the learner for this course, in the course currency. */
    public function paid(Course $course, User $user): float
    {
        if (! self::tracked()) {
            return 0.0;
        }

        return (float) Donation::query()
            ->where('course_id', $course->id)
            ->where('user_id', $user->id)
            ->where('currency', $course->tuitionCurrency())
            ->whereIn('status', DonationReceipts::PAID)
            ->sum('amount');
    }

    /** What is left to pay; 0 for a free course. */
    public function balance(Course $course, User $user): float
    {
        if (! $course->requiresTuition()) {
            return 0.0;
        }

        return max(0.0, round((float) $course->tuition_amount - $this->paid($course, $user), 2));
    }

    /** Whether the learner may receive the certificate as far as payment goes. */
    public function isSettled(Course $course, User $user): bool
    {
        return $this->balance($course, $user) <= 0;
    }

    /** A payment sent but not yet confirmed (mobile money prompt, or a transfer an admin must check). */
    public function hasPendingPayment(Course $course, User $user): bool
    {
        return self::tracked() && Donation::query()
            ->where('course_id', $course->id)
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->exists();
    }

    /**
     * What the member sees about tuition on the course page and in the app.
     *
     * @return array{required: bool, amount: ?float, currency: string, label: string, paid: float, balance: float, settled: bool, pending: bool}
     */
    public function status(Course $course, ?User $user): array
    {
        $required = $course->requiresTuition();
        $paid = $required && $user ? $this->paid($course, $user) : 0.0;
        $balance = $required ? ($user ? $this->balance($course, $user) : (float) $course->tuition_amount) : 0.0;

        return [
            'required' => $required,
            'amount' => $required ? (float) $course->tuition_amount : null,
            'currency' => $course->tuitionCurrency(),
            'label' => $course->tuitionLabel(),
            'paid' => $paid,
            'balance' => $balance,
            'settled' => $balance <= 0,
            'pending' => $required && $user !== null && $balance > 0 && $this->hasPendingPayment($course, $user),
        ];
    }

    /**
     * Checks a tuition payment before it starts. The member pays the whole balance at once.
     *
     * @throws ValidationException
     */
    public function checkPayment(User $user, int $courseId, float $amount, string $currency): Course
    {
        $course = Course::query()->whereKey($courseId)->where('is_published', true)->first();

        if (! $course || ! $course->requiresTuition() || ! self::tracked()) {
            throw ValidationException::withMessages([
                'course_id' => 'This course has no tuition to pay.',
            ]);
        }

        $balance = $this->balance($course, $user);
        if ($balance <= 0) {
            throw ValidationException::withMessages([
                'course_id' => 'You have already paid the tuition for this course. Thank you.',
            ]);
        }

        if (strtoupper($currency) !== $course->tuitionCurrency()) {
            throw ValidationException::withMessages([
                'currency' => sprintf('Tuition for this course is paid in %s.', $course->tuitionCurrency()),
            ]);
        }

        if (abs($amount - $balance) > 0.009) {
            throw ValidationException::withMessages([
                'amount' => sprintf('The tuition to pay is %s %s.', $course->tuitionCurrency(), number_format($balance)),
            ]);
        }

        return $course;
    }

    /** Once a tuition payment is confirmed, issue the certificate if the course is already finished. */
    public function paymentConfirmed(Donation $donation): void
    {
        if (! $donation->course_id || ! $donation->user_id || ! DonationReceipts::isPaid($donation)) {
            return;
        }

        $course = Course::query()->find($donation->course_id);
        $user = User::query()->find($donation->user_id);
        $enrolled = $course && $user && \App\Models\CourseEnrolment::query()
            ->where('course_id', $course->id)->where('user_id', $user->id)->exists();
        if ($enrolled && $this->isSettled($course, $user)) {
            app(CourseProgress::class)->refresh($course, $user);
        }
    }
}
