<?php

return [

    /*
    | Deadlines are stored in UTC and shown in this timezone (NFR-11).
    */
    'display_timezone' => env('MOODIE_DISPLAY_TIMEZONE', 'Asia/Jakarta'),

    /*
    | Interface languages (FR-32). The first one is the default for new users.
    */
    'locales' => [
        'id' => 'Bahasa Indonesia',
        'en' => 'English',
    ],

    /*
    | Class chat (FR-36 to FR-38, NFR-16).
    */
    'chat' => [
        'max_file_kb' => (int) env('MOODIE_CHAT_MAX_FILE_KB', 10240),          // 10 MB
        'allowed_mimes' => 'jpg,jpeg,png,gif,webp,pdf,doc,docx,ppt,pptx,xls,xlsx,zip,txt',
        'messages_per_minute' => (int) env('MOODIE_CHAT_PER_MINUTE', 20),
        'page_size' => 50,
    ],

    /*
    | Profile photos (FR-04).
    */
    'avatar_max_kb' => 2048,

    /*
    | Send course notifications by email too, for users who have an email (FR-27).
    */
    'email_notifications' => (bool) env('MOODIE_EMAIL_NOTIFICATIONS', false),

    /*
    | Assignments (FR-14 to FR-16). Lecturers pick the allowed file types per assignment from this list.
    */
    'assignments' => [
        'file_types' => ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'zip', 'rar', 'txt', 'jpg', 'png'],
        'max_file_kb' => (int) env('MOODIE_SUBMISSION_MAX_FILE_KB', 20480),   // 20 MB, below the 25 MB PHP limit
        'max_score' => 1000,
    ],

];
