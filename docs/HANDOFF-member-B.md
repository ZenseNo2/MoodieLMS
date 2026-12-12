# Moodie — handoff notes for Member B

Member A's part is finished and tested (56 feature tests, plus a two-browser live chat check).
Everything you need to start is already in the repo: every database table and model, the layout and UI kit,
access rules, and a live channel for the whiteboard. You own 13 requirements: FR-07 to FR-13, FR-25, FR-26, FR-29
and FR-33 to FR-35. Feature freeze is Monday night; the demo is Wednesday, December 16.

## 1. Get it running (about 15 minutes)

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed && php artisan storage:link
npm install && npm run build
```

Then three terminals: `php artisan serve`, `php artisan reverb:start`, `npm run dev`.
Log in as lecturer `198503152010121002` or student `5025231001` (password `password`). Run `php artisan test` to see everything green.

## 2. What is already built for you

| Piece | Where | Use it for |
| --- | --- | --- |
| Your tables | `courses`, `enrollments`, `sections`, `materials`, `announcements`, `forum_posts`, `whiteboards` (migration `2026_12_12_000001`, `…000003`) | No new migrations needed unless you add a column |
| Models and relations | `app/Models/Course.php`, `Section`, `Material`, `Announcement`, `ForumPost`, `Whiteboard` | `$course->sections`, `->students`, `->lecturers`, `->members`, `->announcements`, `->forumPosts`, `->whiteboard`; `$user->courses`, `->teachingCourses` |
| Access rules | `app/Policies/CoursePolicy.php` | `$this->authorize('view', $course)` = members + admins; `'manage'` = course lecturers + admins; `'create'` = lecturers + admins |
| Starter course pages | `CourseController@index/show`, `resources/views/courses/` | Extend these; the course home has a dashed placeholder where the whiteboard goes |
| Layout and UI kit | `resources/views/components/`, `resources/css/app.css` | `<x-layouts.app>`, `<x-page-header>`, `<x-field>`, `<x-empty>`, `<x-icon>`, classes `btn btn-primary`, `input`, `card`, `list-row`, `badge`, `table` |
| Notifications | `App\Support\CourseNotifier`, `App\Notifications\CourseActivityNotification` | One line per event (see section 4) |
| Activity log | `activity()` helper in `app/helpers.php` | `activity('material.created', $material, 'Added Slide 1')` |
| Whiteboard channel | `routes/channels.php`: presence channel `course.{id}.board` | Live strokes with Echo `whisper()`; who-is-online list |
| Safe broadcasting | `realtime()` helper | Fires a `ShouldBroadcastNow` event; never breaks the request if Reverb is down |
| Demo data | `database/seeders/DemoSeeder.php` | 3 courses with sections, a link material each, announcements and an empty whiteboard row |
| Chat (reference) | `ChatController`, `resources/js/chat.js` | Copy patterns: private file download, JSON + Echo listener, escaping user text |

## 3. Your tasks in build order

| Task | FR | Day | Done when |
| --- | --- | --- | --- |
| Review the UI kit and adjust colours/spacing if needed | NFR-07 | Sat Dec 12 | Every page you add uses the shared classes |
| Create and edit courses; enroll creator as lecturer; create the whiteboard row | FR-07, FR-09 | Sat Dec 12 | Lecturer creates a course in under 5 minutes |
| Sections: add, rename, reorder | FR-08 | Sat Dec 12 | Order survives a reload |
| Join with enrollment key; lecturer adds/removes students; participant list | FR-10, FR-11 | Sat Dec 12 | Student joins IF4102 with `if4102-2026` |
| Materials: file upload, links, YouTube, private download | FR-12 | Sun Dec 13 | Outsiders get 403 on a file URL |
| Rich-text pages | FR-13 | Sun Dec 13 | Page body cannot run scripts |
| Whiteboard on the course page | FR-33, FR-34, FR-35 | Sun Dec 13 to Mon Dec 14 | Two browsers see each other's strokes live; lecturer can lock, clear and export PNG |
| Announcements with notification | FR-25 | Mon Dec 14 | Shows on course page and dashboard; students get a notification |
| Forum threads and replies | FR-26 | Mon Dec 14 | Members post; lecturer can delete |
| ~~Calendar of due dates and quiz windows~~ — done by Member A on the dashboard | FR-29 | – | Already in `resources/js/calendar.js` |
| Two-browser live test with Member A; translations; bug fixes | – | Tue Dec 15 | No English left on your screens in ID mode |

## 4. How to build each part

### Courses and enrollment (FR-07 to FR-11)

- Add routes inside the `auth` group in `routes/web.php`. Put `/courses/create` and `POST /courses/join` **above** `/courses/{course}` so they are not caught as a course id.
- On create: `$course->members()->attach($user->id, ['role_in_course' => 'lecturer', 'enrolled_at' => now()])` and `Whiteboard::create(['course_id' => $course->id])`.
- Joining: compare keys with `hash_equals($course->enrollment_key, $request->key)`; skip if already a member; refuse archived or hidden courses.
- Hiding and archiving use `is_visible` and `archived_at`. The dashboard already leaves archived courses out.

### Materials (FR-12, FR-13)

- Store files on the private disk: `$file->store('materials/'.$course->id, 'local')`. Serve them through a controller that calls `$this->authorize('view', $course)` and `Storage::disk('local')->download(...)` — copy `ChatController@file`.
- Validation: `mimes:pdf,ppt,pptx,doc,docx,zip|max:20480`.
- After saving: `CourseNotifier::toStudents($course, CourseActivityNotification::newMaterial($material, route('your.material.route', $material)));`
- Rich-text pages: keep it safe and simple with Markdown. Save the raw text and render with `Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false])`. Never echo user HTML with `{!! !!}` unless it went through that.

### Announcements and forum (FR-25, FR-26)

- Only `manage` may post announcements. After saving: `CourseNotifier::toStudents($course, CourseActivityNotification::newAnnouncement($announcement));`
- Forum: `ForumPost::threads()` for starters, `$post->replies` for answers. Members post; authors and lecturers delete.

### Calendar (FR-29) — already done

- Member A built the deadline calendar on the dashboard (`resources/js/calendar.js`, `GET /calendar/events?month=YYYY-MM`, `App\Services\DeadlineService`). Nothing to build; reuse `DeadlineService` if you need deadlines elsewhere.

### Whiteboard (FR-33 to FR-35)

1. `npm install fabric`, create `resources/js/whiteboard.js`, add it to the `input` list in `vite.config.ts`, and load it on the course page with `@vite('resources/js/whiteboard.js')` inside `<x-slot:head>`.
2. Routes (in the `auth` group): `GET /courses/{course}/board` returns `canvas_json` and `is_locked`; `PUT /courses/{course}/board` saves; `POST /courses/{course}/board/lock` and `/clear` for lecturers.
3. Server rules: `authorize('view')` to read and save; refuse saves while `is_locked` unless `authorize('manage')`; cap the JSON at about 2 MB (`max:2000000`).
4. Live drawing: `Echo.join('course.' + id + '.board')` gives `.here()`, `.joining()`, `.leaving()` for an online list. Send changes with `.whisper('change', {action, object})` on Fabric's `object:added`, `object:modified`, `object:removed`, and apply them in `.listenForWhisper('change', …)`. Give every object an `id` (`crypto.randomUUID()`) and a `user_id` so you can find it on other screens and show who drew it.
5. Whispers are not saved. Persist with a debounced `PUT` (every 2 seconds after the last change) of `canvas.toJSON(['id', 'user_id'])`.
6. Lock and clear: create `App\Events\WhiteboardChanged` (`ShouldBroadcastNow`, `PresenceChannel('course.'.$id.'.board')`) and fire it with `realtime(new WhiteboardChanged(...))` so every open board updates.
7. Export: `canvas.toDataURL({ format: 'png' })` into a download link.
8. Reverb already allows whispers from channel members (`REVERB_APP_ACCEPT_CLIENT_EVENTS_FROM=members`).

## 5. Rules that keep the app consistent

- Every UI string goes through `__('English text')`, with the Indonesian line added to `lang/id.json`.
- Use the shared CSS classes and components; corners stay 6–8 px.
- Check access in every controller action with `authorize`.
- Store times in UTC; show them with `local_time()`.
- Add a feature test per module in `tests/Feature` and run `php artisan test` before each pull request.
- Branch per feature (`feature/fr-12-materials`); Member A reviews your pull requests into `dev`.

## 6. Notes from Member A

- Notifications link to the course home by default. Pass a specific URL as the second argument once your material and announcement pages exist.
- The data model gained two tables the PRD did not list: `activity_logs` (FR-30) and `settings` (FR-31).
- Message me on anything in `ChatController` or `routes/channels.php` before changing it; the whiteboard channel is shared with my tests.
