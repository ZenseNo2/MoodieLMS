<?php

namespace App\Notifications;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\Material;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Submission;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One notification class for course events (FR-27). Use the named constructors:
 *
 *   CourseActivityNotification::newMaterial($material)
 *   CourseActivityNotification::newAssignment($assignment)
 *   CourseActivityNotification::newQuiz($quiz)
 *   CourseActivityNotification::gradeReleased($submission)
 *   CourseActivityNotification::quizGraded($attempt)
 *   CourseActivityNotification::newAnnouncement($announcement)
 *
 * Titles are stored as translation keys plus parameters, so each user sees them in their own language.
 */
class CourseActivityNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $kind,                 // material | assignment | quiz | grade | announcement
        public int $courseId,
        public string $courseName,
        public string $titleKey,             // English source string, translated at render time
        public array $titleParams,
        public ?string $url = null,
    ) {}

    public static function newMaterial(Material $material, ?string $url = null): self
    {
        $course = $material->section->course;

        return new self('material', $course->id, $course->name, 'New material: :title', ['title' => $material->title],
            $url ?? self::courseUrl($course));
    }

    public static function newAssignment(Assignment $assignment, ?string $url = null): self
    {
        $course = $assignment->section->course;

        return new self('assignment', $course->id, $course->name, 'New assignment: :title', ['title' => $assignment->title],
            $url ?? self::courseUrl($course));
    }

    public static function newQuiz(Quiz $quiz, ?string $url = null): self
    {
        $course = $quiz->section->course;

        return new self('quiz', $course->id, $course->name, 'New quiz: :title', ['title' => $quiz->title],
            $url ?? self::courseUrl($course));
    }

    public static function gradeReleased(Submission $submission, ?string $url = null): self
    {
        $assignment = $submission->assignment;
        $course = $assignment->section->course;

        return new self('grade', $course->id, $course->name, 'Your grade for :title is out', ['title' => $assignment->title],
            $url ?? self::courseUrl($course));
    }

    /** The lecturer finished grading the written answers of a quiz attempt (FR-19). */
    public static function quizGraded(QuizAttempt $attempt, ?string $url = null): self
    {
        $quiz = $attempt->quiz;
        $course = $quiz->section->course;

        return new self('grade', $course->id, $course->name, 'Your grade for :title is out', ['title' => $quiz->title],
            $url ?? self::courseUrl($course));
    }

    public static function newAnnouncement(Announcement $announcement, ?string $url = null): self
    {
        $course = $announcement->course;

        return new self('announcement', $course->id, $course->name, 'Announcement: :title', ['title' => $announcement->title],
            $url ?? self::courseUrl($course));
    }

    protected static function courseUrl(Course $course): string
    {
        return route('courses.show', $course);
    }

    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (config('moodie.email_notifications') && ! empty($notifiable->email)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $notifiable->locale ?? config('app.locale');
        $title = __($this->titleKey, $this->titleParams, $locale);

        return (new MailMessage)
            ->subject($this->courseName.' · '.$title)
            ->line($title)
            ->action(__('Open in Moodie', [], $locale), $this->url ?? url('/'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'course_id' => $this->courseId,
            'course_name' => $this->courseName,
            'title_key' => $this->titleKey,
            'title_params' => $this->titleParams,
            'url' => $this->url,
        ];
    }
}
