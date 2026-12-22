<?php
/**
 * Config/schema-news.php — creates the tables of the live headlines, the community and the translations when they are
 * missing (sql/news_community.sql, "CREATE TABLE IF NOT EXISTS"): a teammate who pulls the project has nothing to import.
 */
function ensureNewsSchema(PDO $db): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if ($db->query("SHOW TABLES LIKE 'translations'")->fetchColumn()) {      // last table of the file
        return;
    }
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/../sql/news_community.sql'));
    foreach (array_filter(array_map('trim', explode(";\n", str_replace("\r\n", "\n", $sql)))) as $statement) {
        $db->exec($statement);
    }
}
