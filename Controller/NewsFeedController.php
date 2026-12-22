<?php
/**
 * Controller/NewsFeedController.php — Win News: live headlines of the press, in two sections (Tunisia / world).
 *
 * WHY RSS AND NOT A NEWS API: the free plans of the news APIs are limited (about 100 requests a day, articles delayed by
 * a day, almost no Tunisian newspaper). An RSS feed is published by the newspaper itself for this exact use: free, no key,
 * no quota, up to the minute. Only the title, a short excerpt and the link are stored: the article is read on the website
 * of the newspaper (its own content, its own copyright).
 *
 * - every feed is read at the same time (curl_multi), at most every REFRESH_MINUTES, by one visitor at a time (GET_LOCK)
 * - a feed that does not answer changes nothing: its last headlines stay
 * - to add a newspaper: one line in SOURCES
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Config/schema-news.php';
require_once __DIR__ . '/../Model/HeadlineModel.php';

class NewsFeedController
{
    /** key => [name shown, section, language of the articles, address of the RSS feed] */
    public const SOURCES = [
        'mosaique-fr' => ['Mosaïque FM', 'LOCAL', 'fr', 'https://www.mosaiquefm.net/fr/rss'],
        'mosaique-ar' => ['موزاييك أف أم', 'LOCAL', 'ar', 'https://www.mosaiquefm.net/ar/rss'],
        'babnet'      => ['باب نات', 'LOCAL', 'ar', 'https://www.babnet.net/feed.php'],
        'kapitalis'   => ['Kapitalis', 'LOCAL', 'fr', 'https://kapitalis.com/tunisie/feed/'],
        'webdo'       => ['Webdo', 'LOCAL', 'fr', 'https://www.webdo.tn/fr/feed/'],
        'lapresse'    => ['La Presse', 'LOCAL', 'fr', 'https://www.lapresse.tn/feed/'],
        'realites'    => ['Réalités', 'LOCAL', 'fr', 'https://realites.com.tn/feed/'],
        'nawaat'      => ['Nawaat', 'LOCAL', 'fr', 'https://nawaat.org/feed/'],
        'bbc-en'      => ['BBC News', 'GLOBAL', 'en', 'https://feeds.bbci.co.uk/news/world/rss.xml'],
        'f24-en'      => ['France 24', 'GLOBAL', 'en', 'https://www.france24.com/en/rss'],
        'aj-en'       => ['Al Jazeera', 'GLOBAL', 'en', 'https://www.aljazeera.com/xml/rss/all.xml'],
        'un-en'       => ['UN News', 'GLOBAL', 'en', 'https://news.un.org/feed/subscribe/en/news/all/rss.xml'],
        'f24-fr'      => ['France 24', 'GLOBAL', 'fr', 'https://www.france24.com/fr/rss'],
        'rfi-fr'      => ['RFI', 'GLOBAL', 'fr', 'https://www.rfi.fr/fr/rss'],
        'lemonde'     => ['Le Monde', 'GLOBAL', 'fr', 'https://www.lemonde.fr/international/rss_full.xml'],
        'un-fr'       => ['ONU Info', 'GLOBAL', 'fr', 'https://news.un.org/feed/subscribe/fr/news/all/rss.xml'],
        'f24-ar'      => ['فرانس 24', 'GLOBAL', 'ar', 'https://www.france24.com/ar/rss'],
        'bbc-ar'      => ['بي بي سي عربي', 'GLOBAL', 'ar', 'https://feeds.bbci.co.uk/arabic/rss.xml'],
        'un-ar'       => ['أخبار الأمم المتحدة', 'GLOBAL', 'ar', 'https://news.un.org/feed/subscribe/ar/news/all/rss.xml'],
    ];
    public const REFRESH_MINUTES = 15;
    private const KEEP_DAYS = 5;
    private const PER_SOURCE = 5;                 // most headlines of one newspaper in a list, so that no one fills it
    /** Categories of the Tunisian feeds that are not news of Tunisia. */
    private const NOT_LOCAL = '/^(international|monde|afrique|libye|maroc|people|insolite|عالمية|دولية)$/iu';

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnexion();
        ensureNewsSchema($this->db);
    }

    // ==============================================================
    // READ
    // ==============================================================
    /**
     * Latest headlines of a section. $lang = only the newspapers of that language, '' = every language (the titles in
     * another language are then translated automatically). @return HeadlineModel[]
     */
    public function getHeadlines(string $scope, string $lang = '', int $limit = 24): array
    {
        $sql = 'SELECT * FROM news_headlines WHERE scope = :s' . ($lang !== '' ? ' AND lang = :l' : '') . ' ORDER BY published_at DESC, id DESC LIMIT 200';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['s' => $scope] + ($lang !== '' ? ['l' => $lang] : []));
        $list = $seen = $count = [];
        foreach ($stmt->fetchAll() as $row) {
            $key = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $row['title']));
            if (isset($seen[$key]) || ($count[$row['source']] ?? 0) >= self::PER_SOURCE) {
                continue;
            }
            $seen[$key] = true;
            $count[$row['source']] = ($count[$row['source']] ?? 0) + 1;
            $list[] = HeadlineModel::fromArray($row);
            if (count($list) >= $limit) {
                break;
            }
        }
        // the first one is shown in big: take the most recent that has a picture (among the 6 first)
        foreach (array_slice($list, 0, 6) as $i => $h) {
            if ($h->getImageUrl()) {
                array_splice($list, $i, 1);
                array_unshift($list, $h);
                break;
            }
        }
        return $list;
    }

    /** Languages in which the section has headlines: ['ar' => 40, 'fr' => 51]. */
    public function languages(string $scope): array
    {
        $stmt = $this->db->prepare('SELECT lang, COUNT(*) FROM news_headlines WHERE scope = :s GROUP BY lang');
        $stmt->execute(['s' => $scope]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function lastRefresh(): ?string
    {
        return $this->db->query('SELECT MAX(fetched_at) FROM news_feeds')->fetchColumn() ?: null;
    }

    public function isStale(): bool
    {
        $last = $this->lastRefresh();
        return $last === null || strtotime($last) < time() - self::REFRESH_MINUTES * 60;
    }

    public static function ago(string $date): string
    {
        $s = max(0, time() - (int) strtotime($date));
        return match (true) {
            $s < 60    => 'just now',
            $s < 3600  => intdiv($s, 60) . ' min ago',
            $s < 86400 => intdiv($s, 3600) . ' h ago',
            default    => date('d M Y', (int) strtotime($date)),
        };
    }

    // ==============================================================
    // REFRESH (the RSS feeds)
    // ==============================================================
    /** Reads the feeds when they are older than REFRESH_MINUTES. Returns the number of new headlines. */
    public function refreshIfStale(): int
    {
        if (!$this->isStale() || !(int) $this->db->query("SELECT GET_LOCK('ww_news_feeds', 0)")->fetchColumn()) {
            return 0;                                      // fresh, or another visitor is already doing it
        }
        try {
            return $this->isStale() ? $this->refresh() : 0;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('ww_news_feeds')");
        }
    }

    private function refresh(): int
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach (self::SOURCES as $key => $s) {
            $c = curl_init($s[3]);
            curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10,
                CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; WinWselna/1.0; RSS reader)']);
            if (is_file(MAIL_CA_FILE)) {
                curl_setopt($c, CURLOPT_CAINFO, MAIL_CA_FILE);
            }
            curl_multi_add_handle($multi, $c);
            $handles[$key] = $c;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        $new = 0;
        $insert = $this->db->prepare('INSERT INTO news_headlines (scope, source, lang, title, excerpt, url, url_hash, image_url, published_at)
                                      VALUES (:sc, :so, :l, :t, :x, :u, :h, :i, :p)
                                      ON DUPLICATE KEY UPDATE title = VALUES(title), image_url = COALESCE(VALUES(image_url), image_url)');
        $mark = $this->db->prepare('REPLACE INTO news_feeds (source, fetched_at, items) VALUES (:s, :d, :n)');
        foreach ($handles as $key => $c) {
            [, $scope, $lang] = self::SOURCES[$key];
            $items = curl_getinfo($c, CURLINFO_HTTP_CODE) === 200 ? self::parse((string) curl_multi_getcontent($c), $scope === 'LOCAL') : [];
            foreach ($items as $it) {
                $insert->execute(['sc' => $scope, 'so' => $key, 'l' => $lang, 't' => $it['title'], 'x' => $it['excerpt'], 'u' => $it['url'],
                                  'h' => sha1($it['url']), 'i' => $it['image'], 'p' => $it['date']]);
                $new += $insert->rowCount() === 1 ? 1 : 0;
            }
            $mark->execute(['s' => $key, 'd' => date('Y-m-d H:i:s'), 'n' => count($items)]);
            curl_multi_remove_handle($multi, $c);
        }
        curl_multi_close($multi);
        $this->db->prepare('DELETE FROM news_headlines WHERE published_at < :d')->execute(['d' => date('Y-m-d H:i:s', strtotime('-' . self::KEEP_DAYS . ' days'))]);
        $this->db->prepare('DELETE FROM translations WHERE used_at < :d')->execute(['d' => date('Y-m-d H:i:s', strtotime('-90 days'))]);
        return $new;
    }

    /** RSS → [title, excerpt, url, image, date]. Everything is plain text; only https links and pictures are kept. */
    private static function parse(string $xml, bool $local): array
    {
        $before = libxml_use_internal_errors(true);
        $rss = simplexml_load_string(ltrim($xml), 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $out = [];
        foreach ($rss->channel->item ?? [] as $item) {
            $title = self::plain((string) $item->title, 300);
            $url = trim((string) $item->link);
            $time = strtotime((string) $item->pubDate);
            if (mb_strlen($title) < 12 || !preg_match('#^https://[^\s"<>]+$#', $url) || strlen($url) > 1000 || !$time || $time < strtotime('-' . self::KEEP_DAYS . ' days')) {
                continue;
            }
            $categories = array_map(fn($c) => trim((string) $c), iterator_to_array($item->category ?? [], false));
            if ($local && preg_grep(self::NOT_LOCAL, $categories)) {
                continue;
            }
            $html = (string) $item->description;
            $excerpt = self::plain($html, 260);
            $out[] = ['title' => $title, 'excerpt' => mb_strtolower($excerpt) === mb_strtolower($title) ? '' : $excerpt, 'url' => $url,
                      'image' => self::image($item, $html), 'date' => date('Y-m-d H:i:s', min($time, time()))];
        }
        return $out;
    }

    private static function plain(string $html, int $max): string
    {
        $html = preg_replace('#<p>(L’article|The post|ظهرت المقالة).*$#isu', '', $html) ?? $html;       // signature added by WordPress
        $text = html_entity_decode(strip_tags(preg_replace('/<[^>]+>/', ' $0', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, $max, '…');
    }

    private static function image(SimpleXMLElement $item, string $html): ?string
    {
        $media = $item->children('http://search.yahoo.com/mrss/');
        $urls = [];
        foreach ([$media->content ?? null, $media->group->content ?? null, $media->thumbnail ?? null] as $nodes) {
            foreach ($nodes ?? [] as $n) {
                $urls[] = (string) $n->attributes()->url;
            }
        }
        if (isset($item->enclosure) && str_starts_with((string) $item->enclosure['type'], 'image')) {
            $urls[] = (string) $item->enclosure['url'];
        }
        $body = $html . (string) $item->children('http://purl.org/rss/1.0/modules/content/')->encoded;
        if (preg_match('/<img[^>]+src=["\']([^"\']+)/i', $body, $m)) {
            $urls[] = html_entity_decode($m[1]);
        }
        foreach ($urls as $u) {
            if (preg_match('#^https://[^\s"\'<>]+$#', $u) && strlen($u) <= 600) {
                return str_replace('/ace/standard/240/', '/ace/standard/976/', $u);          // BBC: same picture, readable size
            }
        }
        return null;
    }
}
