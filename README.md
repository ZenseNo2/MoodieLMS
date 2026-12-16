<img width="923" height="1008" alt="image" src="https://github.com/user-attachments/assets/8db14690-dc70-4e06-b2b8-fffee16680b0" /># Moodie

Access our website here : http://alap.taila0eec9.ts.net/login

A Moodle-like learning website for our class project: courses, materials, assignments, quizzes, grades,
a live class whiteboard and a class chat. Built with **Laravel 13**, Blade, Tailwind CSS 4 and **Laravel Reverb**
for real-time features. Interface in **Bahasa Indonesia and English**.

The full requirements are in the team PRD (FR-xx and NFR-xx numbers in code comments point to it).

## Who builds what

| Member | Modules | Status |
| --- | --- | --- |
| A | Repo, database schema for every table, login with NRP/NIP, roles, profile, password reset, ID/EN switcher, admin users + CSV import, activity log, site settings, dashboard, notifications, Reverb setup, class chat, Nginx | Done |
| B | UI kit polish, courses, enrollment, materials, announcements, forum, calendar, whiteboard | To do — see `docs/HANDOFF-member-B.md` |
| C | Assignments, submissions, grading, question bank, quizzes, gradebook, testing lead | To do |

## Requirements

- PHP 8.3+ with `pdo_sqlite` or `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `fileinfo`
- Composer 2
- Node.js 20+ and npm

## First-time setup

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite      # skip if you use MySQL (edit DB_* in .env first)
php artisan migrate:fresh --seed
php artisan storage:link
npm install
npm run build
```

The `REVERB_APP_*` values in `.env.example` work as they are on your own machine. For the demo laptop, change
`REVERB_APP_KEY` and `REVERB_APP_SECRET` to random strings.

## Run it (development)

Open three terminals:

```bash
php artisan serve                  # http://localhost:8000
php artisan reverb:start           # WebSockets on :8080 (chat + whiteboard)
npm run dev                        # live-reload CSS/JS while you edit
```

If Reverb is not running, chat still saves messages; others see them after a refresh, and the chat shows "Offline".

## Demo accounts (password: `password`)

| Role | Login (NRP/NIP) | Name |
| --- | --- | --- |
| Admin | `198001012005011001` | Admin Moodie |
| Lecturer | `198503152010121002` | Dr. Sari Wulandari (IF4101, IF4103) |
| Lecturer | `199002202015041003` | Rizky Pratama, M.Kom. (IF4102, English UI) |
| Student | `5025231001` … `5025231012` | Budi Santoso, Siti Rahmawati, … |
| Deactivated | `5025239999` | cannot log in |

## Tests

```bash
php artisan test
```

56 feature tests cover login, roles, profile, language, admin, CSV import, settings, activity log,
dashboard, notifications, chat permissions, private channels and rate limits. Run them before every pull request.

## Demo on the LAN with Nginx (Wednesday)

On the Ubuntu laptop that hosts the demo:

1. Put the project in `/var/www/moodie`, run the setup above, then
   `sudo chown -R www-data:www-data storage bootstrap/cache database`.
2. In `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=http://<laptop-IP>`, and point browsers at Nginx:
   ```
   VITE_REVERB_HOST="<laptop-IP>"
   VITE_REVERB_PORT=80
   VITE_REVERB_SCHEME=http
   ```
   Keep `REVERB_HOST="127.0.0.1"` and `REVERB_PORT=8080` (that is where Laravel itself talks to Reverb).
3. `npm run build` again (VITE_ values are baked into the JS), then `php artisan optimize`.
4. Nginx: `sudo cp deploy/nginx/moodie.conf /etc/nginx/sites-available/moodie`, link it into
   `sites-enabled`, remove the default site, `sudo nginx -t && sudo systemctl reload nginx`.
5. PHP upload limits in `/etc/php/8.3/fpm/php.ini`: `upload_max_filesize = 25M`, `post_max_size = 30M`,
   then `sudo systemctl restart php8.3-fpm`.
6. Reverb as a service: `sudo cp deploy/systemd/moodie-reverb.service /etc/systemd/system/` then
   `sudo systemctl enable --now moodie-reverb`.
7. Open `http://<laptop-IP>/` from two phones on the same Wi-Fi and send a chat message. It should appear on the other phone within a second.
   If not: `journalctl -u moodie-reverb -f` and check the browser console.

Find the laptop IP with `hostname -I`. Allow port 80 if the firewall is on: `sudo ufw allow 80`.

## Project conventions

- **Language:** wrap every UI string in `__('English text')` and add the Indonesian line to `lang/id.json`.
  Validation messages live in `lang/id/validation.php`.
- **UI kit:** use the classes in `resources/css/app.css` (`btn btn-primary`, `input`, `card`, `list-row`, `badge`, `table` …)
  and Blade components in `resources/views/components` (`x-layouts.app`, `x-page-header`, `x-field`, `x-empty`, `x-icon`, `x-avatar`).
  iOS style: system font, grey grouped background, white cards, 6–8 px corners.
- **Access checks:** `$this->authorize('view', $course)` (members + admins) and `$this->authorize('manage', $course)`
  (course lecturers + admins). Route guard by role: `->middleware('role:admin')`.
- **Times:** store UTC, show with `local_time($date)` (Asia/Jakarta).
- **Activity log:** `activity('submission.created', $submission, 'Submitted Tugas 1');`
- **Notifications:** `CourseNotifier::toStudents($course, CourseActivityNotification::newMaterial($material));`
- **Real-time:** make events `ShouldBroadcastNow` and fire them with `realtime(new MyEvent(...), toOthers: true);`
  so a stopped Reverb never breaks a request. Channels are defined in `routes/channels.php`.
- **Files:** private files on the `local` disk, served by a controller that checks access; public images on the `public` disk.
- **Git:** one branch per feature (`feature/fr-12-materials`), pull request reviewed by another member before merging to `dev`.
