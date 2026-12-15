<?php

namespace Tests\Feature;

use App\Events\WhiteboardChanged;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\Whiteboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Class whiteboard: save, lock, clear (FR-33 to FR-35). Live strokes are browser-to-browser whispers. */
class WhiteboardTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;

    private User $student;

    private User $outsider;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->outsider = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->create();
        Whiteboard::create(['course_id' => $this->course->id]);
    }

    private function url(string $path = ''): string
    {
        return '/courses/'.$this->course->id.'/board'.$path;
    }

    private function canvas(?array $objects = null): array
    {
        return ['canvas' => ['version' => '7.4.0', 'objects' => $objects ?? [
            ['type' => 'Path', 'id' => 'a1', 'user_id' => $this->student->id, 'user_name' => 'Budi', 'path' => [['M', 1, 1], ['L', 5, 5]]],
            ['type' => 'Textbox', 'id' => 'a2', 'user_id' => $this->student->id, 'user_name' => 'Budi', 'text' => '<script>x</script>'],
        ]]];
    }

    public function test_course_page_shows_the_board(): void
    {
        $this->actingAs($this->student)->get('/courses/'.$this->course->id)->assertOk()->assertSee('id="whiteboard"', false);
    }

    public function test_member_saves_and_reads_the_board_with_item_authors(): void
    {
        $this->actingAs($this->student)->putJson($this->url(), $this->canvas())->assertOk()->assertJsonStructure(['is_locked', 'version']);

        $board = Whiteboard::where('course_id', $this->course->id)->first();
        $this->assertSame($this->student->id, $board->updated_by);

        $this->actingAs($this->lecturer)->getJson($this->url())->assertOk()
            ->assertJsonPath('canvas.objects.0.user_id', $this->student->id)
            ->assertJsonPath('canvas.objects.1.text', '<script>x</script>')
            ->assertJsonPath('is_locked', false);
    }

    public function test_outsiders_cannot_read_or_write(): void
    {
        $this->actingAs($this->outsider)->getJson($this->url())->assertForbidden();
        $this->actingAs($this->outsider)->putJson($this->url(), $this->canvas())->assertForbidden();
    }

    public function test_unsupported_items_and_oversized_boards_are_refused(): void
    {
        $this->actingAs($this->student)->putJson($this->url(), $this->canvas([['type' => 'Image', 'src' => 'https://evil.test/x.png']]))
            ->assertUnprocessable();

        $big = [['type' => 'Path', 'path' => [['M', 0, 0]], 'pad' => str_repeat('x', 2 * 1024 * 1024)]];
        $this->actingAs($this->student)->putJson($this->url(), $this->canvas($big))->assertUnprocessable();
    }

    public function test_lecturer_locks_the_board_and_students_can_no_longer_save(): void
    {
        Event::fake([WhiteboardChanged::class]);

        $this->actingAs($this->student)->postJson($this->url('/lock'))->assertForbidden();
        $this->actingAs($this->lecturer)->postJson($this->url('/lock'))->assertOk()->assertJsonPath('is_locked', true);
        Event::assertDispatched(WhiteboardChanged::class, fn ($e) => $e->action === 'locked' && $e->board->is_locked);

        $this->actingAs($this->student)->putJson($this->url(), $this->canvas())->assertStatus(423);
        $this->actingAs($this->lecturer)->putJson($this->url(), $this->canvas())->assertOk();

        $this->actingAs($this->lecturer)->postJson($this->url('/lock'))->assertJsonPath('is_locked', false);
        $this->actingAs($this->student)->putJson($this->url(), $this->canvas())->assertOk();
    }

    public function test_lecturer_clears_the_board(): void
    {
        Event::fake([WhiteboardChanged::class]);
        $this->actingAs($this->student)->putJson($this->url(), $this->canvas());

        $this->actingAs($this->student)->postJson($this->url('/clear'))->assertForbidden();
        $this->actingAs($this->lecturer)->postJson($this->url('/clear'))->assertOk();

        $this->assertNull(Whiteboard::where('course_id', $this->course->id)->value('canvas_json'));
        Event::assertDispatched(WhiteboardChanged::class, fn ($e) => $e->action === 'cleared');
        $this->actingAs($this->student)->getJson($this->url())->assertJsonPath('canvas', null);
    }
}
