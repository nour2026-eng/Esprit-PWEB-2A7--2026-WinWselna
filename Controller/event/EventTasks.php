<?php
/**
 * Controller/event/EventTasks.php — the automatic work of Win Event, run by the website itself (at most every 10 minutes,
 * EventTasks::runIfDue called by index.php) or by a scheduled task (cron/send_reminders.php):
 *   weather 48 h / 24 h before (A4) → reminders of the day before (P-A11) → proposals without enough votes (A3.5)
 *   → absent citizens (A5) → old conversations of 3am Win (A6.8)
 * Each step is independent: an error in one is logged and never stops the others, nor the page.
 */
require_once __DIR__ . '/../../Config/schema-event.php';
require_once __DIR__ . '/EventNotifier.php';
require_once __DIR__ . '/WeatherService.php';
require_once __DIR__ . '/../ProposalController.php';
require_once __DIR__ . '/../PointsController.php';

class EventTasks
{
    private const THROTTLE_FILE = __DIR__ . '/../../storage/reminders.last';
    private const THROTTLE_SECONDS = 600;
    private const CHAT_DAYS = 30;

    /** @return array<string,int|string> what was done by each step */
    public static function run(): array
    {
        ensureEventSchema(Database::getConnexion());
        $steps = [
            'weather'   => function (): int {
                $r = WeatherService::checkDue();
                foreach ($r['risk'] as $event) {
                    (new EventNotifier())->weatherRisk($event);                     // A4.4
                }
                return $r['checked'];
            },
            'reminders' => fn(): int => (new EventNotifier())->sendDueReminders(),
            'expired'   => fn(): int => (new ProposalController())->expireOld(),
            'absent'    => fn(): int => (new PointsController())->penalizeAbsent(),
            'chat'      => fn(): int => (int) Database::getConnexion()->exec('DELETE FROM chat_conversations WHERE created_at < NOW() - INTERVAL ' . self::CHAT_DAYS . ' DAY'),
        ];
        $done = [];
        foreach ($steps as $name => $step) {
            try {
                $done[$name] = $step();
            } catch (Throwable $e) {
                error_log('[EventTasks] ' . $name . ': ' . $e->getMessage());
                $done[$name] = 'error';
            }
        }
        return $done;
    }

    public static function runIfDue(): void
    {
        $file = self::THROTTLE_FILE;
        if (is_file($file) && filemtime($file) > time() - self::THROTTLE_SECONDS) {
            return;
        }
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        @touch($file);
        self::run();
    }
}
