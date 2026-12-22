<?php
/**
 * cron/send_reminders.php — the automatic work of Win Event, for a scheduled task (Windows Task Scheduler / cron):
 *   C:\xampp\php\php.exe C:\xampp\htdocs\winwselna\cron\send_reminders.php
 * Optional: the website already does the same work by itself, every 10 minutes, while somebody uses it.
 * Set APP_URL in Config/secrets.php so that the links written in the mails are right.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Controller/EventController.php';
require_once __DIR__ . '/../Controller/event/EventTasks.php';
echo date('Y-m-d H:i') . ' ' . json_encode(EventTasks::run()) . PHP_EOL;
