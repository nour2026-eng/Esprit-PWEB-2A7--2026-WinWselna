<?php
/**
 * Config/schema-event.php — adds the columns and tables of the Win Event advanced features when they are missing
 * (sql/event_advanced.sql, "IF NOT EXISTS"): a teammate who pulls the project has nothing to import.
 */
function ensureEventSchema(PDO $db): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if ($db->query("SHOW TABLES LIKE 'chat_messages'")->fetchColumn()) {      // last table of the file
        return;
    }
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/../sql/event_advanced.sql'));
    foreach (array_filter(array_map('trim', explode(";\n", str_replace("\r\n", "\n", $sql)))) as $statement) {
        $db->exec($statement);
    }
}
