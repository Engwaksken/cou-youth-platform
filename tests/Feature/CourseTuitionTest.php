<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\Donation;
use App\Models\Lesson;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\UserOrganisationRole;
use App\Models\YouthProfile;
use App\Services\Courses\CourseProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CourseTuitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sets_a_course_free_or_paid(): void
    {
        $admin = $this->admin();
        $base = ['age_category' => 'all', 'visual_type' => 'icon', 'icon_class' => 'fa-book', 'pass_mark' => 70];

        $this->actingAs($admin)->post(route('admin.courses.store'), [...$base, 'title' => 'Leadership', 'requires_payment' => '1', 'tuition_amount' => '50000', 'tuition_currency' => 'ugx'])
            ->assertSessionHasNoErrors();
        $paid = Course::query()->where('title', 'Leadership')->sole();
        $this->assertTrue($paid->requiresTuition());
        $this->assertSame('UGX 50,000', $paid->tuitionLabel());

        // A paid course needs an amount.
        $this->actingAs($admin)->post(route('admin.courses.store'), [...$base, 'title' => 'No amount', 'requires_payment' => '1'])
            ->assertSessionHasErrors('tuition_amount');

        // Switching back to free clears the tuition.
        $this->actingAs($admin)->put(route('admin.courses.update', $paid), [...$base, 'title' => 'Leadership', 'requires_payment' => '0', 'tuition_amount' => '50000'])
            ->assertSessionHasNoErrors();
        $paid->refresh();
        $this->assertFalse($paid->requiresTuition());
        $this->assertNull($paid->tuition_amount);
        $this->assertSame('Free', $paid->tuitionLabel());
    }

    public function test_free_course_still_issues_the_certificate(): void
    {
        [$course, $lesson] = $this->course(paid: false);
        $youth = $this->youth();

        $summary = app(CourseProgress::class)->markLessonComplete($lesson, $youth);

        $this->assertTrue($summary['certificate_issued']);
        $this->assertFalse($summary['certificate_awaiting_payment']);
    }

    public function test_unpaid_learner_finishes_but_gets_no_certificate_until_payment_is_confirmed(): void
    {
        [$course, $lesson] = $this->course();
        $youth = $this->youth();

        $summary = app(CourseProgress::class)->markLessonComplete($lesson, $youth);
        $this->assertTrue($summary['completed']);
        $this->assertTrue($summary['certificate_awaiting_payment']);
        $this->assertFalse($summary['certificate_issued']);
        $this->assertFalse(CourseCertificate::query()->exists());

        $this->actingAs($youth)->get(route('youth.courses.show', $course))->assertOk()
            ->assertSee('Course complete! Pay tuition to get your certificate')
            ->assertDontSee('View certificate');

        // A pending payment is not enough.
        $donation = $this->tuitionPayment($course, $youth, 'pending');
        $this->assertFalse(CourseCertificate::query()->exists());

        // Confirming it (callback, status check or an admin) issues the certificate.
        $donation->update(['status' => 'successful', 'paid_at' => now()]);
        $this->assertTrue(CourseCertificate::query()->where('course_id', $course->id)->where('user_id', $youth->id)->exists());
    }

    public function test_paying_first_issues_the_certificate_on_completion(): void
    {
        [$course, $lesson] = $this->course();
        $youth = $this->youth();
        app(CourseProgress::class)->refresh($course, $youth); // enrolled, nothing done
        $this->tuitionPayment($course, $youth, 'successful');
        $this->assertFalse(CourseCertificate::query()->exists());

        $summary = app(CourseProgress::class)->markLessonComplete($lesson, $youth);

        $this->assertTrue($summary['certificate_issued']);
    }

    public function test_tuition_payment_is_checked_against_the_course(): void
    {
        [$course] = $this->course();
        [$free] = $this->course(paid: false);
        $youth = $this->youth();
        $gateway = $this->gateway();
        Sanctum::actingAs($youth);

        $this->postJson('/api/v1/donations', ['course_id' => $course->id, 'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX'])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson('/api/v1/donations', ['course_id' => $free->id, 'payment_gateway_id' => $gateway->id, 'amount' => 20000, 'currency' => 'UGX'])
            ->assertStatus(422)->assertJsonValidationErrors('course_id');

        $this->tuitionPayment($course, $youth, 'successful');
        $this->postJson('/api/v1/donations', ['course_id' => $course->id, 'payment_gateway_id' => $gateway->id, 'amount' => 50000, 'currency' => 'UGX'])
            ->assertStatus(422)->assertJsonValidationErrors('course_id');
    }

    public function test_portal_starts_a_tuition_payment_linked_to_the_course(): void
    {
        [$course] = $this->course();
        $youth = $this->youth();
        $gateway = $this->gateway();

        $this->actingAs($youth)->get(route('youth.donations', ['course' => $course->id]))->assertOk()
            ->assertSee('Pay course tuition')->assertSee('UGX 50,000');

        $this->actingAs($youth)->post(route('youth.donations.store'), [
            '_form' => 'tuition', 'course_id' => $course->id, 'payment_gateway_id' => $gateway->id,
            'amount' => 50000, 'currency' => 'UGX', 'payer_reference' => 'TX123456789', 'is_anonymous' => '1',
        ]);

        $donation = Donation::query()->sole();
        $this->assertSame($course->id, (int) $donation->course_id);
        $this->assertFalse($donation->is_anonymous);
        $this->assertNull($donation->campaign_id);
        // Tuition is not counted as a gift.
        $this->assertSame(0, Donation::query()->gifts()->count());
        $this->assertSame(1, Donation::query()->tuition()->count());
    }

    public function test_app_sees_the_tuition_on_the_course(): void
    {
        [$course, $lesson] = $this->course();
        $youth = $this->youth();
        app(CourseProgress::class)->markLessonComplete($lesson, $youth);
        Sanctum::actingAs($youth);

        $this->getJson('/api/v1/courses/'.$course->id)->assertOk()
            ->assertJsonPath('tuition.required', true)
            ->assertJsonPath('tuition.label', 'UGX 50,000')
            ->assertJsonPath('tuition.settled', false)
            ->assertJsonPath('progress.certificate_awaiting_payment', true)
            ->assertJsonPath('certificate', null);
        $this->getJson('/api/v1/courses')->assertOk()->assertJsonPath('data.0.tuition_label', 'UGX 50,000');
    }

    /** @return array{0: Course, 1: Lesson} */
    private function course(bool $paid = true): array
    {
        $course = Course::query()->create([
            'title' => $paid ? 'Paid course' : 'Free course', 'is_published' => true, 'age_category' => 'all',
            'requires_payment' => $paid, 'tuition_amount' => $paid ? 50000 : null, 'tuition_currency' => 'UGX',
        ]);
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'Only lesson', 'position' => 1, 'is_published' => true]);

        return [$course, $lesson];
    }

    private function tuitionPayment(Course $course, User $youth, string $status): Donation
    {
        return Donation::query()->create([
            'reference' => (string) Str::uuid(), 'course_id' => $course->id, 'user_id' => $youth->id,
            'payment_gateway_id' => $this->gateway()->id, 'amount' => 50000, 'currency' => 'UGX', 'status' => $status,
            'paid_at' => $status === 'successful' ? now() : null,
        ]);
    }

    private function gateway(): PaymentGateway
    {
        return PaymentGateway::query()->firstOrCreate(['slug' => 'momopay-bank'], [
            'name' => 'MoMoPay & bank', 'provider' => 'manual', 'currency' => 'UGX',
            'settings' => ['merchant_network' => 'MTN MoMoPay', 'merchant_code' => '123456'],
            'is_test_mode' => false, 'is_enabled' => true,
        ]);
    }

    private function youth(): User
    {
        $user = User::factory()->create();
        YouthProfile::query()->create(['user_id' => $user->id, 'date_of_birth' => now()->subYears(20)->toDateString(), 'age_category' => 'young_adult']);

        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        UserOrganisationRole::query()->create(['user_id' => $user->id, 'role' => 'super_admin', 'is_active' => true]);

        return $user;
    }
}
