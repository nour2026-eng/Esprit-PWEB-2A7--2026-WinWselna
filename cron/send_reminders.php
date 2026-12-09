<?php
/**
 * cron/send_reminders.php — sends the reminders of the day before (Win Event, A11), from the command line.
 *
 * The reminders are ALREADY sent automatically while the site is used (index.php checks every 10 minutes),
 * and the admin has a "Send due reminders now" button (Statistics). This script is for a server where nobody
 * visits the site: run it every hour with a scheduled task.
 *   Windows (Task Scheduler) : C:\xampp\php\php.exe C:\xampp\htdocs\winwselna\cron\send_reminders.php
 *   Linux (crontab -e)       : 0 * * * * php /var/www/winwselna/cron/send_reminders.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}
require __DIR__ . '/../Controller/event/EventNotifier.php';

$count = (new EventNotifier())->sendDueReminders();
echo date('Y-m-d H:i:s') . " — $count reminder(s) sent.\n";
