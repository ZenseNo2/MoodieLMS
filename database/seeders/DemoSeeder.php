<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\ChatMessage;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Material;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Whiteboard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data for the final presentation. Every account's password is "password".
 *
 *   Admin     NIP 198001012005011001
 *   Lecturer  NIP 198503152010121002 (Dr. Sari Wulandari)
 *   Lecturer  NIP 199002202015041003 (Rizky Pratama, M.Kom.)
 *   Student   NRP 5025231001 (Budi Santoso) … 5025231012
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        Setting::put('site_name', 'Moodie');
        Setting::put('current_semester', 'Gasal 2026/2027');

        User::create([
            'name' => 'Admin Moodie', 'nrp_nip' => '198001012005011001', 'email' => 'admin@moodie.test',
            'role' => User::ROLE_ADMIN, 'password' => $password, 'locale' => 'id',
        ]);

        $sari = User::create([
            'name' => 'Dr. Sari Wulandari', 'nrp_nip' => '198503152010121002', 'email' => 'sari@moodie.test',
            'role' => User::ROLE_LECTURER, 'password' => $password, 'locale' => 'id',
        ]);
        $rizky = User::create([
            'name' => 'Rizky Pratama, M.Kom.', 'nrp_nip' => '199002202015041003', 'email' => 'rizky@moodie.test',
            'role' => User::ROLE_LECTURER, 'password' => $password, 'locale' => 'en',
        ]);

        $names = ['Budi Santoso', 'Siti Rahmawati', 'Andi Wijaya', 'Dewi Lestari', 'Fajar Nugroho', 'Putri Ayu Kusuma',
            'Rangga Saputra', 'Nadia Kurniawan', 'Yoga Prasetyo', 'Intan Permatasari', 'Bayu Setiawan', 'Maya Anggraini'];

        $students = collect($names)->map(fn ($name, $i) => User::create([
            'name' => $name,
            'nrp_nip' => '50252310'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
            'email' => $i < 4 ? strtolower(explode(' ', $name)[0]).'@moodie.test' : null,
            'role' => User::ROLE_STUDENT,
            'password' => $password,
            'locale' => 'id',
        ]));

        User::create([
            'name' => 'Akun Nonaktif', 'nrp_nip' => '5025239999', 'role' => User::ROLE_STUDENT,
            'password' => $password, 'is_active' => false,
        ]);

        $courses = [
            ['code' => 'IF4101', 'name' => 'Pemrograman Web', 'lecturer' => $sari, 'students' => $students->slice(0, 10),
                'sections' => ['Minggu 1: HTML & CSS', 'Minggu 2: PHP Dasar', 'Minggu 3: Laravel Routing', 'Minggu 4: Eloquent ORM']],
            ['code' => 'IF4102', 'name' => 'Basis Data', 'lecturer' => $rizky, 'students' => $students->slice(2, 10),
                'sections' => ['Minggu 1: Model Relasional', 'Minggu 2: SQL', 'Minggu 3: Normalisasi']],
            ['code' => 'IF4103', 'name' => 'Rekayasa Perangkat Lunak', 'lecturer' => $sari, 'students' => $students->slice(0, 6),
                'sections' => ['Minggu 1: SDLC', 'Minggu 2: Kebutuhan Perangkat Lunak (PRD)']],
        ];

        foreach ($courses as $c) {
            $course = Course::create([
                'code' => $c['code'], 'name' => $c['name'], 'semester' => 'Gasal 2026/2027',
                'description' => 'Mata kuliah '.$c['name'].' semester gasal.',
                'enrollment_key' => strtolower($c['code']).'-2026', 'created_by' => $c['lecturer']->id,
            ]);

            $course->members()->attach($c['lecturer']->id, ['role_in_course' => Enrollment::ROLE_LECTURER, 'enrolled_at' => now()]);
            foreach ($c['students'] as $s) {
                $course->members()->attach($s->id, ['role_in_course' => Enrollment::ROLE_STUDENT, 'enrolled_at' => now()]);
            }

            foreach ($c['sections'] as $i => $title) {
                $section = Section::create(['course_id' => $course->id, 'title' => $title, 'position' => $i]);
                Material::create(['section_id' => $section->id, 'type' => Material::TYPE_LINK, 'title' => 'Slide '.$title,
                    'url' => 'https://example.com/slides', 'position' => 0]);
            }

            $last = $course->sections()->get()->last();
            Assignment::create([
                'section_id' => $last->id, 'title' => 'Tugas '.$course->code, 'instructions' => 'Kumpulkan dalam format PDF.',
                'open_at' => now()->subDays(3), 'due_at' => $this->wib(2, 23, 59), 'max_score' => 100, 'allowed_types' => 'pdf',
            ]);

            $quiz = Quiz::create([
                'section_id' => $last->id, 'title' => 'Kuis '.$course->code, 'time_limit_min' => 20,
                'open_at' => now()->subDay(), 'close_at' => $this->wib(4, 21, 0), 'max_attempts' => 1,
            ]);
            $q = Question::create(['course_id' => $course->id, 'type' => Question::TYPE_TF, 'text' => 'Laravel adalah framework PHP.', 'points' => 1]);
            $q->options()->createMany([['text' => 'Benar', 'is_correct' => true], ['text' => 'Salah', 'is_correct' => false]]);
            $quiz->questions()->attach($q->id, ['position' => 0]);

            Announcement::create([
                'course_id' => $course->id, 'user_id' => $c['lecturer']->id, 'title' => 'Selamat datang di '.$course->name,
                'body' => 'Silakan cek materi minggu pertama dan bergabung di chat kelas.',
            ]);

            Whiteboard::create(['course_id' => $course->id]);

            $first = $c['students']->first();
            $chat = [
                [$c['lecturer'], 'Halo semua, selamat datang di chat kelas '.$course->code.'.'],
                [$first, 'Halo Bu/Pak! Untuk tugas pertama dikumpulkan lewat Moodie ya?'],
                [$c['lecturer'], 'Betul, unggah di bagian Tugas. Batasnya lihat di dashboard.'],
            ];
            foreach ($chat as $i => [$author, $body]) {
                $m = ChatMessage::create(['course_id' => $course->id, 'user_id' => $author->id, 'body' => $body]);
                $m->forceFill(['created_at' => now()->subMinutes(30 - $i * 5)])->save();
            }
        }
    }

    /** A time N days from now in Jakarta time, stored as UTC (NFR-11). */
    private function wib(int $days, int $hour, int $minute): \Illuminate\Support\Carbon
    {
        return now(config('moodie.display_timezone'))->addDays($days)->setTime($hour, $minute)->utc();
    }
}
