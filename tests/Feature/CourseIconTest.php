<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrolment;
use App\Models\User;
use App\Models\YouthProfile;
use App\Support\FontAwesome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseIconTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_icon_names_get_the_style_class_font_awesome_needs(): void
    {
        $this->assertSame('fas fa-book-bible', FontAwesome::classes('fa-book-bible'));
        $this->assertSame('fas fa-seedling', FontAwesome::classes('seedling'));
        $this->assertSame('fas fa-cross', FontAwesome::classes('  FA-CROSS '));
        $this->assertSame('fab fa-youtube', FontAwesome::classes('fab fa-youtube'));
        $this->assertSame('fa-solid fa-hands-praying', FontAwesome::classes('fa-solid fa-hands-praying'));
        $this->assertSame('fas fa-book-bible', FontAwesome::classes(null));
        $this->assertSame('fas fa-church', FontAwesome::classes('', 'fa-church'));
        // Anything that is not a class name is dropped.
        $this->assertSame('fas fa-book-bible', FontAwesome::classes('"><script>'));
    }

    public function test_public_course_pages_show_the_chosen_icon(): void
    {
        $course = Course::query()->create(['title' => 'Prayer Basics', 'is_published' => true, 'visual_type' => 'icon', 'icon_class' => 'fa-hands-praying']);
        Course::query()->create(['title' => 'Bible Basics', 'is_published' => true, 'visual_type' => 'icon', 'icon_class' => 'fa-bible']);

        $this->get(route('public.courses'))
            ->assertOk()
            ->assertSee('<i class="fas fa-hands-praying"></i>', false)
            ->assertSee('<i class="fas fa-bible"></i>', false);

        $this->get(route('public.courses.show', $course))
            ->assertOk()
            ->assertSee('<i class="fas fa-hands-praying"></i>', false)
            ->assertSee('<i class="fas fa-bible"></i>', false); // the related course
    }

    public function test_an_image_shows_only_when_the_admin_chose_an_image(): void
    {
        Course::query()->create(['title' => 'Icon Course', 'is_published' => true, 'visual_type' => 'icon', 'icon_class' => 'fa-cross', 'image_path' => 'courses/old.jpg']);
        Course::query()->create(['title' => 'Picture Course', 'is_published' => true, 'visual_type' => 'image', 'icon_class' => 'fa-cross', 'image_path' => 'courses/new.jpg']);

        $this->get(route('public.courses'))
            ->assertOk()
            ->assertSee('courses/new.jpg', false)
            ->assertDontSee('courses/old.jpg', false)
            ->assertSee('<i class="fas fa-cross"></i>', false);
    }

    public function test_youth_learning_page_shows_course_icons(): void
    {
        $user = User::factory()->create();
        YouthProfile::query()->create(['user_id' => $user->id, 'date_of_birth' => now()->subYears(20)->toDateString(), 'age_category' => 'youth']);
        $mine = Course::query()->create(['title' => 'Prayer Basics', 'is_published' => true, 'icon_class' => 'fa-hands-praying']);
        Course::query()->create(['title' => 'Bible Basics', 'is_published' => true, 'icon_class' => 'fa-bible']);
        CourseEnrolment::query()->create(['course_id' => $mine->id, 'user_id' => $user->id, 'progress_percent' => 10]);

        $this->actingAs($user)->get(route('youth.learning'))
            ->assertOk()
            ->assertSee('<i class="fas fa-hands-praying"></i>', false)
            ->assertSee('<i class="fas fa-bible"></i>', false)
            ->assertDontSee('<i class="fa-hands-praying">', false);
    }
}
