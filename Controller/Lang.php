<?php
/**
 * Controller/Lang.php — the website in English, French and Arabic (right to left), on EVERY page, without touching the views.
 *
 * The views stay written in English. Just before a page leaves the server, its HTML goes through Lang::render():
 *  1. INTERFACE (buttons, menus, titles, messages): each text is looked up in the dictionary lang/strings.tsv
 *     (one line = English ⇥ French ⇥ Arabic). A text that is not in the file stays in English: add a line to translate it.
 *     The texts written later by JavaScript use the same dictionary (View/js/i18n.js + ?action=lang_js).
 *  2. PUBLIC CONTENT printed inside an element with data-mt (headline, article, project title, approved post…):
 *     automatic translation (TranslationController), always marked as such, with the original one click away.
 *  3. Never touched: elements with translate="no", what people typed, JSON / PDF / images.
 *
 * Dictionary keys: {n} = any number · {d} = a date such as "22 Dec 2026" · {s} = any text ("Hello {s}, …").
 * Several placeholders are filled in order; write {n2}, {s1}… when the translation needs another order.
 */
require_once __DIR__ . '/../Config/database.php';

class Lang
{
    /** code => [name in that language, short label of the switch, direction] */
    public const LANGS = ['en' => ['English', 'EN', 'ltr'], 'fr' => ['Français', 'FR', 'ltr'], 'ar' => ['العربية', 'ع', 'rtl']];
    private const COOKIE = 'ww_lang';
    private const FILE = __DIR__ . '/../lang/strings.tsv';
    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    private const MONTHS_IN = [
        'fr' => ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'],
        'ar' => ['جانفي', 'فيفري', 'مارس', 'أفريل', 'ماي', 'جوان', 'جويلية', 'أوت', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'],   // names used in Tunisia
    ];
    private const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    private const DAYS_IN = [
        'fr' => ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'],
        'ar' => ['الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد'],
    ];
    /** The same expression is in View/js/i18n.js: dates first, then numbers. */
    private const TOKENS = '/(?:\b(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*,? )?\b\d{1,2} (?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\b(?: \d{4})?|\b(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]* \d{4}\b|\d+(?:[.,:]\d+)*/u';
    private const ATTRS = ['placeholder', 'title', 'aria-label', 'alt', 'label', 'data-title', 'data-title-add', 'data-title-edit'];
    private const VOID = ['input', 'br', 'img', 'hr', 'meta', 'link', 'source', 'use', 'path', 'circle', 'line', 'rect', 'col', 'wbr', 'area', 'base', 'embed', 'track'];

    private static string $lang = 'en';
    private static ?array $exact = null;
    private static array $patterns = [];
    private static array $cache = [];

    public static function current(): string
    {
        return self::$lang;
    }

    public static function isRtl(): bool
    {
        return self::LANGS[self::$lang][2] === 'rtl';
    }

    /** Called once by index.php before anything is printed: chooses the language and catches the page. */
    public static function boot(): void
    {
        $asked = $_GET['lang'] ?? null;
        if (is_string($asked) && isset(self::LANGS[$asked]) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['action'] ?? '') !== 'lang_js') {
            setcookie(self::COOKIE, $asked, ['expires' => time() + 365 * 86400, 'path' => BASE_URL, 'httponly' => true, 'samesite' => 'Lax']);
            $params = array_filter(array_diff_key($_GET, ['lang' => 1]), 'is_string');
            header('Location: ' . BASE_URL . 'index.php' . ($params ? '?' . http_build_query($params) : ''));
            exit;
        }
        $kept = $_COOKIE[self::COOKIE] ?? 'en';
        self::$lang = is_string($kept) && isset(self::LANGS[$kept]) ? $kept : 'en';
        ob_start([self::class, 'onOutput']);
        register_shutdown_function(static function (): void {                 // while the database connection still exists
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
        });
    }

    /** Address of the current page in another language (used by the switch). */
    public static function switchUrl(string $lang): string
    {
        $params = array_filter($_GET, 'is_string');
        // a page shown after a form (POST only route) cannot be asked again with GET: back to the home page
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' && preg_match('/_(save|delete|update|send)$/', (string) ($params['action'] ?? ''))) {
            $params = ['action' => 'home'];
        }
        return BASE_URL . 'index.php?' . http_build_query(['action' => $params['action'] ?? 'home'] + $params + ['lang' => $lang]);
    }

    /** EN · FR · ع — in the top strip of the website and in the top bar of the back office. */
    public static function switcher(): string
    {
        $html = '<div class="lang" role="group" aria-label="Language" translate="no">';
        foreach (self::LANGS as $code => [$name, $short]) {
            $on = $code === self::$lang;
            $html .= '<a href="' . e(self::switchUrl($code)) . '" hreflang="' . $code . '" lang="' . $code . '" title="' . e($name) . '"'
                   . ($on ? ' class="active" aria-current="true"' : '') . ' rel="nofollow">' . e($short) . '</a>';
        }
        return $html . '</div>';
    }

    // ==============================================================
    // THE PAGE
    // ==============================================================
    public static function onOutput(string $html): string
    {
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) {
                return $html;                                                 // JSON, PDF, photo…: untouched
            }
        }
        if ($html === '') {
            return $html;
        }
        try {
            return self::render($html);
        } catch (Throwable $e) {
            error_log('Lang: ' . $e->getMessage());
            return $html;                                                     // a problem here never breaks a page
        }
    }

    /** Translates a page, or a piece of page sent inside a JSON answer. */
    public static function render(string $html): string
    {
        $isPage = stripos($html, '<html') !== false;
        if ($isPage) {
            $v = (int) @filemtime(self::FILE);
            $js = __DIR__ . '/../View/js/i18n.js';
            $html = preg_replace('/<html lang="en">/', '<html lang="' . self::$lang . '" dir="' . self::LANGS[self::$lang][2] . '">', $html, 1);
            $html = str_replace('</head>', '<script defer src="' . e(url('lang_js', ['l' => self::$lang, 'v' => $v])) . '"></script>'
                . '<script defer src="js/i18n.js?v=' . (int) @filemtime($js) . '" data-url="' . e(url('translate')) . '" data-csrf="' . e($_SESSION['csrf_token'] ?? '') . '"></script></head>', $html);
        }
        if (self::$lang === 'en' && !str_contains($html, 'data-mt')) {
            return $html;
        }
        $parts = preg_split('~(<!--.*?-->|<script\b.*?</script>|<style\b.*?</style>|<[a-zA-Z/!](?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>)~s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }
        $zones = [];                       // open elements that change the rule: [tag, depth, 'skip'|'mt', source language]
        $mt = [];                          // part index => [text, source, plain?]
        $lastTag = '';
        foreach ($parts as $i => $part) {
            if ($part === '') {
                continue;
            }
            $zone = $zones ? $zones[array_key_last($zones)] : null;
            if ($part[0] === '<' && preg_match('~^<(/?)([a-zA-Z][a-zA-Z0-9]*)~', $part, $m)) {
                $tag = strtolower($m[2]);
                if ($tag === 'script' || $tag === 'style') {
                    continue;
                }
                if ($m[1] === '/') {
                    if ($zone && $zone[0] === $tag && --$zones[array_key_last($zones)][1] === 0) {
                        array_pop($zones);
                    }
                    $lastTag = '';
                    continue;
                }
                $lastTag = $tag;
                if (self::$lang !== 'en' && ($zone[2] ?? '') !== 'skip') {
                    $parts[$i] = self::attributes($part);
                }
                if (in_array($tag, self::VOID, true) || str_ends_with($part, '/>')) {
                    continue;
                }
                if ($tag === 'textarea' || $tag === 'code' || str_contains($part, 'translate="no"')) {
                    $zones[] = [$tag, 1, 'skip', ''];
                } elseif (preg_match('/\sdata-mt(?:="([a-z]{0,2})")?(?=[\s>])/', $part, $s)) {
                    $zones[] = [$tag, 1, 'mt', $s[1] ?? ''];
                } elseif ($zone && $zone[0] === $tag) {
                    $zones[array_key_last($zones)][1]++;
                }
                continue;
            }
            if ($part[0] === '<' || trim($part) === '' || ($zone[2] ?? '') === 'skip') {
                continue;
            }
            if (self::$lang === 'ar') {
                $part = $parts[$i] = self::groups($part);
            }
            $text = html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($zone && $zone[2] === 'mt') {
                $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
                if (preg_match_all('/\p{L}/u', $clean) >= 3) {
                    $mt[$i] = [$clean, $zone[3], $lastTag === 'option'];
                }
                continue;
            }
            if (self::$lang !== 'en') {
                $t = self::t($text);
                if ($t !== null) {
                    $parts[$i] = htmlspecialchars(self::$lang === 'ar' ? self::groups($t) : $t, ENT_NOQUOTES, 'UTF-8');
                }
            }
        }
        if ($mt) {
            self::content($parts, $mt);
        }
        return implode('', $parts);
    }

    /** 10 000 written with a space that keeps its order inside a right-to-left sentence. */
    private static function groups(string $text): string
    {
        return preg_replace('/(?<=\d) (?=\d{3}(?!\d))/', "\u{00A0}", $text) ?? $text;
    }

    /** Automatic translation of the content zones (one query for the whole page). */
    private static function content(array &$parts, array $mt): void
    {
        require_once __DIR__ . '/TranslationController.php';
        $ask = $ui = [];
        foreach ($mt as $i => [$text, $source, $plain]) {
            if (self::$lang !== 'en' && ($t = self::t($text)) !== null) {      // text of the site printed in a content zone
                $ui[$i] = $t;
                continue;
            }
            $source = $source !== '' ? $source : TranslationController::detect($text);
            if ($source !== self::$lang) {
                $ask[$text] = $source;
                $mt[$i][1] = $source;
            } else {
                unset($mt[$i]);
            }
        }
        $done = (new TranslationController())->lookup($ask, self::$lang);
        foreach ($mt as $i => [$text, $source, $plain]) {
            if (isset($ui[$i])) {
                $parts[$i] = htmlspecialchars($ui[$i], ENT_NOQUOTES, 'UTF-8');
                continue;
            }
            $t = $done[$text] ?? null;
            if ($t === $text) {
                continue;                                                     // a name: the same in both languages
            }
            preg_match('/^\s*/u', $parts[$i], $before);
            preg_match('/\s*$/u', $parts[$i], $after);
            if ($plain) {                                                     // <option>: no element allowed inside
                $parts[$i] = $t !== null ? $before[0] . e($t) . $after[0] : $parts[$i];
            } elseif ($t !== null) {
                $parts[$i] = $before[0] . '<mt-t class="mt" data-src="' . $source . '" data-o="' . e($text) . '">' . e($t) . '</mt-t>' . $after[0];
            } else {
                $parts[$i] = $before[0] . '<mt-t class="mt-wait" data-src="' . $source . '" data-h="' . TranslationController::hash($text, self::$lang) . '">' . e($text) . '</mt-t>' . $after[0];
            }
        }
    }

    private static function attributes(string $tag): string
    {
        $names = str_starts_with(strtolower($tag), '<input') && preg_match('/type="(submit|button|reset)"/', $tag) ? [...self::ATTRS, 'value'] : self::ATTRS;
        return preg_replace_callback('/(\s(?:' . implode('|', $names) . ')=")([^"]+)(")/', static function (array $m): string {
            $t = self::t(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            return $t === null ? $m[0] : $m[1] . htmlspecialchars($t, ENT_QUOTES, 'UTF-8') . $m[3];
        }, $tag) ?? $tag;
    }

    // ==============================================================
    // THE DICTIONARY (same rules in View/js/i18n.js)
    // ==============================================================
    /** Translation of one text of the interface, or null when the dictionary does not know it. */
    public static function t(string $text): ?string
    {
        if (self::$lang === 'en') {
            return null;
        }
        if (array_key_exists($text, self::$cache)) {
            return self::$cache[$text];
        }
        self::load();
        preg_match('/^(\s*)(.*?)(\s*)$/su', $text, $m);
        $core = preg_replace('/\s+/u', ' ', $m[2] ?? '') ?? '';
        $t = $core !== '' ? self::find($core) : null;
        return self::$cache[$text] = $t === null ? null : $m[1] . $t . $m[3];
    }

    private static function find(string $core): ?string
    {
        $tokens = [];
        $key = preg_replace_callback(self::TOKENS, static function (array $m) use (&$tokens): string {
            $date = (bool) preg_match('/[A-Za-z]/', $m[0]);
            $tokens[$date ? 'd' : 'n'][] = $date ? self::date($m[0]) : $m[0];
            return $date ? '{d}' : '{n}';
        }, $core);
        if (isset(self::$exact[$key])) {
            return self::fill(self::$exact[$key], $tokens);
        }
        foreach (self::$patterns as [$first, $regex, $value, $kinds]) {
            if (($first === '' || str_starts_with($key, $first)) && preg_match($regex, $key, $m)) {
                array_shift($m);
                // the free text keeps its own numbers and dates: put them back before filling the translation
                $n = $d = 0;
                $restore = static function (string $s) use (&$n, &$d, $tokens, $core): string {
                    return preg_replace_callback('/\{([nd])\}/', static function (array $x) use (&$n, &$d, $tokens): string {
                        return $x[1] === 'n' ? ($tokens['n'][$n++] ?? '') : ($tokens['d'][$d++] ?? '');
                    }, $s);
                };
                $free = $rest = [];
                foreach ($m as $k => $part) {
                    if ($kinds[$k] !== 's') {
                        $rest[$part[1]][] = $restore($part);
                    } else {
                        $part = $restore($part);
                        $free[] = self::find($part) ?? $part;
                    }
                }
                return self::fill($value, $rest + ['s' => $free]);
            }
        }
        // "Win News · {something}": each part on its own
        if (preg_match('/^(.*?)( ?· ?)(.*)$/su', $core, $m) && ($m[1] !== '' || $m[3] !== '')) {
            $a = $m[1] !== '' ? self::find($m[1]) : null;
            $b = $m[3] !== '' ? self::find($m[3]) : null;
            return $a === null && $b === null ? null : ($a ?? $m[1]) . $m[2] . ($b ?? $m[3]);
        }
        // only a date (and punctuation)
        if (isset($tokens['d']) && !preg_match('/\p{L}/u', str_replace(['{d}', '{n}'], '', $key))) {
            return self::fill($key, $tokens);
        }
        return null;
    }

    private static function fill(string $value, array $tokens): string
    {
        $next = ['n' => 0, 'd' => 0, 's' => 0];
        return preg_replace_callback('/\{([nds])(\d?)\}/', static function (array $m) use (&$next, $tokens): string {
            return (string) ($tokens[$m[1]][$m[2] !== '' ? (int) $m[2] - 1 : $next[$m[1]]++] ?? '');
        }, $value);
    }

    private static function date(string $d): string
    {
        $d = preg_replace_callback('/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\b/', fn($m) => self::MONTHS_IN[self::$lang][array_search($m[1], self::MONTHS, true)], $d);
        return preg_replace_callback('/^(Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*\b/', fn($m) => self::DAYS_IN[self::$lang][array_search($m[1], self::DAYS, true)], $d);
    }

    private static function load(): void
    {
        if (self::$exact !== null) {
            return;
        }
        self::$exact = [];
        $col = ['fr' => 1, 'ar' => 2][self::$lang];
        foreach (is_file(self::FILE) ? file(self::FILE, FILE_IGNORE_NEW_LINES) : [] as $line) {
            $c = explode("\t", rtrim($line, "\r"));
            if ($line === '' || $line[0] === '#' && !isset($c[2]) || ($c[$col] ?? '') === '') {
                continue;
            }
            if (!str_contains($c[0], '{s}')) {
                self::$exact[$c[0]] = $c[$col];
                continue;
            }
            $regex = '/^' . str_replace(['\{s\}', '\{n\}', '\{d\}'], ['(.+?)', '(\{n\})', '(\{d\})'], preg_quote($c[0], '/')) . '$/su';
            preg_match_all('/\{([nds])\}/', $c[0], $kinds);
            self::$patterns[] = [strstr($c[0], '{', true) ?: '', $regex, $c[$col], implode('', $kinds[1])];
        }
        usort(self::$patterns, fn($a, $b) => strlen($b[1]) <=> strlen($a[1]));       // the most precise sentence first
    }

    /** ?action=lang_js — the dictionary for JavaScript (cached by the browser until the file changes). */
    public static function javascript(string $lang): string
    {
        self::$lang = isset(self::LANGS[$lang]) ? $lang : 'en';
        $data = ['lang' => self::$lang, 'names' => array_map(fn($l) => $l[0], self::LANGS)];
        if (self::$lang !== 'en') {
            self::load();
            $data += ['exact' => self::$exact, 'patterns' => array_map(fn($p) => [$p[0], substr($p[1], 1, -3), $p[2], $p[3]], self::$patterns),
                      'months' => self::MONTHS_IN[self::$lang], 'days' => self::DAYS_IN[self::$lang]];
        }
        return 'window.WW_LANG=' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';';
    }
}
