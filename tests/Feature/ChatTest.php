<?php

namespace Tests\Feature;

use App\Events\ChatMessageBroadcast;
use App\Models\ChatMessage;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private User $lecturer;
    private User $student;
    private User $classmate;
    private User $outsider;
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lecturer = User::factory()->lecturer()->create();
        $this->student = User::factory()->create();
        $this->classmate = User::factory()->create();
        $this->outsider = User::factory()->create();
        $this->course = Course::factory()
            ->withMember($this->lecturer, Enrollment::ROLE_LECTURER)
            ->withMember($this->student)
            ->withMember($this->classmate)
            ->create();
    }

    private function url(string $path = ''): string
    {
        return "/courses/{$this->course->id}/chat".$path;
    }

    public function test_members_and_admins_open_the_chat_outsiders_do_not(): void
    {
        $this->actingAs($this->student)->get($this->url())->assertOk();
        $this->actingAs($this->lecturer)->get($this->url())->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get($this->url())->assertOk();
        $this->actingAs($this->outsider)->get($this->url())->assertForbidden();
        $this->actingAs($this->outsider)->postJson($this->url(), ['body' => 'hi'])->assertForbidden();
    }

    public function test_member_sends_a_message_and_it_is_broadcast(): void
    {
        Event::fake([ChatMessageBroadcast::class]);

        $response = $this->actingAs($this->student)->postJson($this->url(), ['body' => '  Halo kelas  '])
            ->assertCreated()
            ->assertJsonPath('message.body', 'Halo kelas')
            ->assertJsonPath('message.user.id', $this->student->id);

        $id = $response->json('message.id');
        Event::assertDispatched(ChatMessageBroadcast::class, fn ($e) => $e->message->id === $id && $e->action === 'created'
            && $e->broadcastOn()[0]->name === "private-course.{$this->course->id}.chat");
    }

    public function test_message_needs_text_or_a_file(): void
    {
        $this->actingAs($this->student)->postJson($this->url(), ['body' => ''])->assertUnprocessable();
        $this->actingAs($this->student)->postJson($this->url(), ['body' => str_repeat('a', 2001)])->assertUnprocessable();
    }

    public function test_message_text_is_not_rendered_as_html(): void
    {
        $this->actingAs($this->student)->postJson($this->url(), ['body' => '<script>alert(1)</script>'])->assertCreated();

        $this->actingAs($this->classmate)->get($this->url())
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee(trim(json_encode('<script>', JSON_HEX_TAG), '"'), false); // JSON-escaped in the data block
    }

    public function test_files_are_private_to_the_course(): void
    {
        Storage::fake('local');

        $id = $this->actingAs($this->student)->post($this->url(), [
            'file' => UploadedFile::fake()->create('catatan.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('message.id');

        $message = ChatMessage::findOrFail($id);
        Storage::disk('local')->assertExists($message->file_path);
        $this->assertStringStartsWith('chat/'.$this->course->id.'/', $message->file_path);

        $this->actingAs($this->classmate)->get($this->url("/{$id}/file"))->assertOk()->assertDownload('catatan.pdf');
        $this->actingAs($this->outsider)->get($this->url("/{$id}/file"))->assertForbidden();
    }

    public function test_disallowed_file_types_are_rejected(): void
    {
        $this->actingAs($this->student)->post($this->url(), [
            'file' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_members_edit_only_their_own_messages(): void
    {
        $message = ChatMessage::create(['course_id' => $this->course->id, 'user_id' => $this->student->id, 'body' => 'typo']);

        $this->actingAs($this->classmate)->patchJson($this->url("/{$message->id}"), ['body' => 'hacked'])->assertForbidden();
        $this->actingAs($this->lecturer)->patchJson($this->url("/{$message->id}"), ['body' => 'hacked'])->assertForbidden();

        $this->actingAs($this->student)->patchJson($this->url("/{$message->id}"), ['body' => 'fixed'])
            ->assertOk()->assertJsonPath('message.edited', true);
        $this->assertSame('fixed', $message->fresh()->body);
    }

    public function test_lecturer_pins_and_removes_any_message_students_cannot(): void
    {
        $message = ChatMessage::create(['course_id' => $this->course->id, 'user_id' => $this->student->id, 'body' => 'penting']);

        $this->actingAs($this->classmate)->postJson($this->url("/{$message->id}/pin"))->assertForbidden();
        $this->actingAs($this->classmate)->deleteJson($this->url("/{$message->id}"))->assertForbidden();

        $this->actingAs($this->lecturer)->postJson($this->url("/{$message->id}/pin"))->assertOk()->assertJsonPath('message.is_pinned', true);
        $this->actingAs($this->lecturer)->deleteJson($this->url("/{$message->id}"))->assertOk()->assertJsonPath('message.is_deleted', true);

        $this->assertSoftDeleted($message);
        $this->assertDatabaseHas('activity_logs', ['action' => 'chat.message_removed', 'subject_id' => $message->id]);
    }

    public function test_member_deletes_own_message_and_others_see_a_placeholder(): void
    {
        $message = ChatMessage::create(['course_id' => $this->course->id, 'user_id' => $this->student->id, 'body' => 'oops secret']);

        $this->actingAs($this->student)->deleteJson($this->url("/{$message->id}"))->assertOk();

        $this->actingAs($this->classmate)->get($this->url())->assertOk()->assertDontSee('oops secret');
        $this->actingAs($this->student)->patchJson($this->url("/{$message->id}"), ['body' => 'again'])->assertNotFound();
    }

    public function test_message_ids_are_scoped_to_their_course(): void
    {
        $other = Course::factory()->withMember($this->student)->create();
        $foreign = ChatMessage::create(['course_id' => $other->id, 'user_id' => $this->student->id, 'body' => 'x']);

        $this->actingAs($this->student)->patchJson($this->url("/{$foreign->id}"), ['body' => 'y'])->assertNotFound();
    }

    public function test_unread_counts_and_read_marker(): void
    {
        ChatMessage::create(['course_id' => $this->course->id, 'user_id' => $this->lecturer->id, 'body' => '1']);
        ChatMessage::create(['course_id' => $this->course->id, 'user_id' => $this->lecturer->id, 'body' => '2']);
        ChatMessage::create(['course_id' => $this->course->id, 'user_id' => $this->student->id, 'body' => 'mine']);

        $this->assertSame(2, $this->course->unreadChatCountFor($this->student));

        $this->actingAs($this->student)->get($this->url()); // opening the chat marks it read
        $this->assertSame(0, $this->course->unreadChatCountFor($this->student));

        ChatMessage::create(['course_id' => $this->course->id, 'user_id' => $this->lecturer->id, 'body' => '3']);
        $this->assertSame(1, $this->course->unreadChatCountFor($this->student));

        $this->actingAs($this->student)->postJson($this->url('/read'))->assertOk();
        $this->assertSame(0, $this->course->unreadChatCountFor($this->student));
    }

    public function test_older_messages_page(): void
    {
        foreach (range(1, 60) as $i) {
            ChatMessage::create(['course_id' => $this->course->id, 'user_id' => $this->student->id, 'body' => "msg {$i}"]);
        }
        $firstShown = ChatMessage::orderByDesc('id')->skip(49)->value('id');

        $response = $this->actingAs($this->student)->getJson($this->url('/messages?before='.$firstShown))->assertOk();

        $this->assertCount(10, $response->json('messages'));
        $this->assertFalse($response->json('has_more'));
        $this->assertSame('msg 1', $response->json('messages.0.body'));
    }

    public function test_chat_is_rate_limited(): void
    {
        config(['moodie.chat.messages_per_minute' => 3]);

        foreach (range(1, 3) as $i) {
            $this->actingAs($this->student)->postJson($this->url(), ['body' => "spam {$i}"])->assertCreated();
        }
        $this->actingAs($this->student)->postJson($this->url(), ['body' => 'spam 4'])->assertTooManyRequests();
    }

    public function test_private_channels_admit_members_only(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        Broadcast::purge();
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        $payload = fn ($channel) => ['socket_id' => '1234.5678', 'channel_name' => $channel];
        $chat = "private-course.{$this->course->id}.chat";
        $board = "presence-course.{$this->course->id}.board";

        $this->actingAs($this->student)->post('/broadcasting/auth', $payload($chat))->assertOk()->assertJsonStructure(['auth']);
        $this->actingAs($this->outsider)->post('/broadcasting/auth', $payload($chat))->assertForbidden();

        $this->actingAs($this->lecturer)->post('/broadcasting/auth', $payload($board))->assertOk()->assertJsonStructure(['auth', 'channel_data']);
        $this->actingAs($this->outsider)->post('/broadcasting/auth', $payload($board))->assertForbidden();
    }

    public function test_chat_still_saves_when_reverb_is_down(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's',
            'broadcasting.connections.reverb.app_id' => 'a',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1, // nothing listens here
        ]);
        Broadcast::purge();
        Broadcast::forgetDrivers();

        $this->actingAs($this->student)->postJson($this->url(), ['body' => 'still works'])->assertCreated();
        $this->assertDatabaseHas('chat_messages', ['body' => 'still works']);
    }
}
