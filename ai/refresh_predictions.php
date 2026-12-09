<?php
/**
 * ai/refresh_predictions.php — refreshes the stored delay predictions of ALL projects (only the ones whose data
 * changed or whose day changed are sent to the model). The site already does this on its own when a project or a
 * milestone changes and when project pages are opened; this script is optional, e.g. once a day:
 *
 *   C:\xampp\php\php.exe C:\xampp\htdocs\winwselna\ai\refresh_predictions.php
 *
 * (Windows Task Scheduler → Create Basic Task → Daily → Start a program: the line above). The AI service must be running.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
$_SERVER['SCRIPT_NAME'] = '/winwselna/index.php';
require dirname(__DIR__) . '/Config/database.php';
require dirname(__DIR__) . '/Controller/ProjectAiController.php';

$ai = new ProjectAiController();
$ok = $ai->refresh(null);
echo $ok ? "All project predictions are up to date.\n" : "The AI service is not running (start ai/start-ai.bat): nothing was refreshed.\n";
exit($ok ? 0 : 1);
