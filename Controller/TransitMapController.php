<?php
/**
 * Controller/TransitMapController.php — Win Transport advanced feature: the LIVE MAP of the metro, TGM and trains.
 *
 *  1. NETWORK (free data, OpenStreetMap through the Overpass API — no key)
 *     The routes (Tunis metro lines 1–6, TGM, RFR D/E, southern suburb line, SNCFT main lines) and their stations
 *     are downloaded from Overpass, cleaned (Algerian SNTF routes removed, tracks stitched and simplified, stations
 *     merged) and saved as a small JSON file:
 *       storage/transit/network.json   snapshot shipped with the project (the map works offline / when Overpass is busy)
 *       storage/transit/cache.json     newer copy written by refresh() (git-ignored)
 *     refresh() is called in the background by the map page when the data is older than REFRESH_AFTER_DAYS,
 *     at most once an hour for the whole site (storage/transit/refresh.lock), and tries several Overpass mirrors.
 *
 *  2. LINK WITH THE DATABASE: every METRO / TRAIN row of transport_lines is matched with an OSM route
 *     (by its name: "Metro 1", "Ligne 4", "TGM", "RFR E"… or by its departure / arrival). A matched line gives the map
 *     its frequency, its status (DISRUPTED = slower, SUSPENDED = no vehicle) and the "Buy a ticket" button.
 *
 *  3. VEHICLES: no free real-time feed exists for Transtu / SNCFT, so the browser (js/transit-map.js) SIMULATES the
 *     vehicles from a timetable: one departure every <frequency> minutes during service hours, realistic speed,
 *     acceleration and stop time per mode (MODES below). The positions depend only on the time of day in Tunis,
 *     so every visitor sees the same vehicles. The page says clearly that the positions are estimated.
 */
require_once __DIR__ . '/AuthController.php';
require_once dirname(__DIR__) . '/Model/TransportLineModel.php';

class TransitMapController extends AuthController
{
    private const DIR = __DIR__ . '/../storage/transit';
    private const SEED_FILE = self::DIR . '/network.json';
    private const CACHE_FILE = self::DIR . '/cache.json';
    private const LOCK_FILE = self::DIR . '/refresh.lock';
    public const REFRESH_AFTER_DAYS = 7;
    private const REFRESH_THROTTLE = 3600;            // one refresh attempt per hour for the whole site

    /** Public Overpass servers, tried in this order (the main one is often "at capacity"). */
    private const OVERPASS = [
        'https://overpass-api.de/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
    ];
    /** Tunisia (bounding box: an area query is often refused by busy servers) */
    private const BBOX = '30.2,7.5,37.6,11.7';
    private const Q_ROUTES = '[out:json][timeout:150][bbox:%s];rel["type"="route"]["route"~"^(train|light_rail|tram|subway)$"]->.r;.r out geom;node(r.r)->.n;.n out body;';
    private const Q_STATIONS = '[out:json][timeout:90][bbox:%s];nwr["railway"~"^(station|halt)$"];out tags center;';

    /**
     * Simulation settings per mode (sent to the browser): label, default minutes between two departures,
     * top speed (km/h), acceleration (m/s²), stop time (s), service hours (minutes after midnight, Tunis time),
     * the transport_lines type it matches, and the line colour when OSM gives none.
     */
    public const MODES = [
        'metro'    => ['label' => 'Metro',          'headway' => 8,   'vmax' => 45,  'accel' => 0.9, 'dwell' => 25, 'start' => 300, 'end' => 1440, 'type' => 'METRO'],
        'tgm'      => ['label' => 'TGM',            'headway' => 15,  'vmax' => 65,  'accel' => 0.8, 'dwell' => 30, 'start' => 300, 'end' => 1440, 'type' => 'METRO'],
        'rfr'      => ['label' => 'RFR',            'headway' => 20,  'vmax' => 90,  'accel' => 0.7, 'dwell' => 40, 'start' => 330, 'end' => 1350, 'type' => 'TRAIN'],
        'suburb'   => ['label' => 'Suburban train', 'headway' => 30,  'vmax' => 80,  'accel' => 0.7, 'dwell' => 40, 'start' => 300, 'end' => 1350, 'type' => 'TRAIN'],
        'mainline' => ['label' => 'Main line',      'headway' => 180, 'vmax' => 110, 'accel' => 0.5, 'dwell' => 90, 'start' => 330, 'end' => 1260, 'type' => 'TRAIN'],
    ];
    /** Colours of the lines (module palette of the site, one per line) */
    private const COLOURS = [
        'metro:1' => '#2F6FDB', 'metro:2' => '#E8590C', 'metro:3' => '#2F9E44', 'metro:4' => '#7B5CFF',
        'metro:5' => '#D99A00', 'metro:6' => '#C2255C', 'tgm' => '#0F9488', 'rfr:D' => '#0B7285', 'rfr:E' => '#5C940D',
        'suburb' => '#A0522D', 'mainline' => '#6B4423',
    ];
    /** Operator of the Algerian railways (SNTF): its routes near the border are inside the bounding box */
    private const FOREIGN_OPERATORS = ['الشركة الوطنية للنقل بالسكك الحديدية', 'SNTF'];

    // ==============================================================
    // 1. READ — the network for the page (cache, else the shipped snapshot)
    // ==============================================================
    /** ['network' => array|null, 'stale' => bool] */
    public static function loadNetwork(): array
    {
        foreach ([self::CACHE_FILE, self::SEED_FILE] as $file) {
            if (!is_file($file)) {
                continue;
            }
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && !empty($data['routes'])) {
                $age = time() - (int) ($data['built_at'] ?? 0);
                return ['network' => $data, 'stale' => $age > self::REFRESH_AFTER_DAYS * 86400];
            }
        }
        return ['network' => null, 'stale' => true];
    }

    /** Everything the map needs, as one JSON-ready array (network + modes + matched database lines + server time). */
    public function payload(): array
    {
        ['network' => $net, 'stale' => $stale] = self::loadNetwork();
        $links = $net ? $this->matchLines($net['routes']) : [];
        if ($net) {
            foreach ($net['routes'] as &$r) {
                $r['line'] = $links[$r['id']] ?? null;          // [id, name, status, frequency, fare, bookable] or null
            }
            unset($r);
        }
        return [
            'ok'      => $net !== null,
            'stale'   => $stale,
            'now'     => (int) round(microtime(true) * 1000),     // the browser corrects its own clock with it
            'modes'   => self::MODES,
            'network' => $net,
        ];
    }

    // ==============================================================
    // 2. LINK each OSM route with a METRO / TRAIN line of the database
    // ==============================================================
    private static function norm(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
                        'ô' => 'o', 'ö' => 'o', 'û' => 'u', 'ù' => 'u', 'ü' => 'u', 'ç' => 'c']);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /** Names a database line can use for this route, e.g. ["metro 1", "ligne 1", "m1", "l1"] or ["tgm"]. */
    private static function aliases(array $r): array
    {
        $ref = mb_strtolower((string) $r['ref']);
        return match ($r['mode']) {
            'metro'  => ["metro $ref", "ligne $ref", "line $ref", "m$ref", "l$ref", "m $ref"],
            'tgm'    => ['tgm'],
            'rfr'    => ["rfr $ref", "ligne $ref", "line $ref", "rfr$ref"],
            'suburb' => ['banlieue sud', 'banlieue', 'borj cedria', 'southern suburb'],
            default  => [],
        };
    }

    /** True when $a and $b name the same place ("la marsa" ~ "marsa", "ariena" ~ "ariana"). */
    private static function samePlace(string $a, string $b): bool
    {
        $a = self::norm(preg_replace('/^(la|le|el|l)\s+/i', '', $a));
        $b = self::norm(preg_replace('/^(la|le|el|l)\s+/i', '', $b));
        if ($a === '' || $b === '') {
            return false;
        }
        return str_contains($a, $b) || str_contains($b, $a) || (strlen($a) > 4 && levenshtein($a, $b) <= 2);
    }

    /** @return array route id => line info */
    private function matchLines(array $routes): array
    {
        $rows = $this->db->query("SELECT id, name, type, departure, arrival, frequency_min, status, fare FROM transport_lines
                                  WHERE type IN ('METRO', 'TRAIN')")->fetchAll();
        $out = [];
        foreach ($routes as $r) {
            $type = self::MODES[$r['mode']]['type'];
            foreach ($rows as $row) {
                if ($row['type'] !== $type) {
                    continue;
                }
                $name = ' ' . self::norm($row['name']) . ' ';
                $byName = false;
                foreach (self::aliases($r) as $alias) {
                    if (str_contains($name, ' ' . $alias . ' ')) {
                        $byName = true;
                        break;
                    }
                }
                // or the same two ends (in either direction)
                $byEnds = (self::samePlace($row['departure'], $r['from']) && self::samePlace($row['arrival'], $r['to']))
                       || (self::samePlace($row['departure'], $r['to']) && self::samePlace($row['arrival'], $r['from']));
                if ($byName || $byEnds) {
                    $out[$r['id']] = [
                        'id' => (int) $row['id'], 'name' => $row['name'], 'status' => $row['status'],
                        'statusLabel' => TransportLineModel::STATUSES[$row['status']] ?? $row['status'],
                        'badge' => TransportLineModel::STATUS_BADGES[$row['status']] ?? 'b-gray',
                        'frequency' => $row['frequency_min'] !== null ? (int) $row['frequency_min'] : null,
                        'fare' => number_format((float) $row['fare'], 3, '.', ''), 'bookable' => $row['status'] !== 'SUSPENDED',
                    ];
                    break;
                }
            }
        }
        return $out;
    }

    // ==============================================================
    // 3. REFRESH from Overpass (background call of the map page; also usable from the command line)
    // ==============================================================
    /** ['ok' => bool, 'message' => string] */
    public static function refresh(bool $force = false): array
    {
        if (!$force) {
            if (!self::loadNetwork()['stale']) {
                return ['ok' => true, 'message' => 'The map data is up to date.'];
            }
            if (is_file(self::LOCK_FILE) && time() - filemtime(self::LOCK_FILE) < self::REFRESH_THROTTLE) {
                return ['ok' => false, 'message' => 'A refresh was already tried less than an hour ago.'];
            }
        }
        if (!is_dir(self::DIR)) {
            @mkdir(self::DIR, 0775, true);
        }
        @touch(self::LOCK_FILE);
        @set_time_limit(300);
        $routes = self::overpass(sprintf(self::Q_ROUTES, self::BBOX));
        $stations = $routes ? self::overpass(sprintf(self::Q_STATIONS, self::BBOX)) : null;
        if (!$routes || !$stations) {
            return ['ok' => false, 'message' => 'OpenStreetMap (Overpass) did not answer: the saved map data is kept.'];
        }
        $net = self::build($routes, $stations);
        if (count($net['routes']) < 5) {
            return ['ok' => false, 'message' => 'The data received looks incomplete: the saved map data is kept.'];
        }
        file_put_contents(self::CACHE_FILE, json_encode($net, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return ['ok' => true, 'message' => count($net['routes']) . ' routes and ' . count($net['stations']) . ' stations updated.'];
    }

    /** One Overpass query, every mirror in turn. Decoded JSON or null. */
    private static function overpass(string $query): ?array
    {
        foreach (self::OVERPASS as $endpoint) {
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query(['data' => $query]),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 120,
                CURLOPT_USERAGENT => 'WinWselna/1.0 (student project, Esprit; Win Transport live map)',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            if (is_file(MAIL_CA_FILE)) {
                curl_setopt($ch, CURLOPT_CAINFO, MAIL_CA_FILE);
            }
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code === 200 && is_string($body) && $body !== '' && $body[0] === '{') {
                $json = json_decode($body, true);
                if (is_array($json) && isset($json['elements'])) {
                    return $json;
                }
            }
        }
        return null;
    }

    // ==============================================================
    // 4. BUILD the compact network from the raw Overpass answers
    // ==============================================================
    public static function build(array $routesJson, array $stationsJson): array
    {
        $nodes = [];
        $rels = [];
        foreach ($routesJson['elements'] as $el) {
            if ($el['type'] === 'node') {
                $nodes[$el['id']] = $el;
            } elseif ($el['type'] === 'relation') {
                $rels[] = $el;
            }
        }
        // railway stations (for the routes whose stops are not listed in OSM)
        $trainStations = [];
        foreach ($stationsJson['elements'] as $el) {
            $t = $el['tags'] ?? [];
            $lat = $el['lat'] ?? ($el['center']['lat'] ?? null);
            $lon = $el['lon'] ?? ($el['center']['lon'] ?? null);
            if ($lat === null || in_array($t['station'] ?? '', ['light_rail', 'subway'], true) || !self::nameOf($t)) {
                continue;
            }
            $trainStations[] = ['lat' => (float) $lat, 'lon' => (float) $lon, 'tags' => $t];
        }

        $stations = [];        // merged stations: name + position
        $routes = [];
        foreach ($rels as $rel) {
            $t = $rel['tags'] ?? [];
            if (in_array($t['operator'] ?? '', self::FOREIGN_OPERATORS, true)) {
                continue;
            }
            [$mode, $ref] = self::classify($t);
            [$coords, $adj] = self::graph($rel['members']);
            if (count($coords) < 2) {
                continue;
            }
            $west = count(array_filter($coords, fn($p) => $p[1] < 8.2));
            if ($west > count($coords) / 2) {                   // mostly in Algeria
                continue;
            }
            // stops: listed in the relation (trusted for metro / TGM / RFR, whose lists are complete),
            // + for the SNCFT trains the railway stations lying on the track (their OSM lists are incomplete)
            $stops = [];
            foreach ($rel['members'] as $m) {
                if ($m['type'] === 'node' && isset($nodes[$m['ref']]) && !str_contains((string) $m['role'], 'platform')
                    && !str_contains((string) $m['role'], 'inactive')) {
                    $n = $nodes[$m['ref']];
                    if (self::nameOf($n['tags'] ?? [])) {
                        $stops[] = ['lat' => (float) $n['lat'], 'lon' => (float) $n['lon'], 'tags' => $n['tags']];
                    }
                }
            }
            $explicit = count($stops) >= 2 && in_array($mode, ['metro', 'tgm', 'rfr'], true);
            if (!$explicit) {
                $stops = array_merge($stops, $trainStations);
            }
            // each stop on its nearest point of the track (farther than 250 m = not on this route)
            $onTrack = [];
            foreach ($stops as $s) {
                [$node, $gap] = self::nearestNode($coords, $s['lat'], $s['lon']);
                if ($gap < 250) {
                    $onTrack[] = $s + ['node' => $node];
                }
            }
            if (count($onTrack) < 2) {
                continue;
            }
            // the route = shortest way along the track between its two end stations
            // (explicit list: first → last stop; otherwise the two stations farthest apart)
            if ($explicit) {
                $a = $onTrack[0]['node'];
            } else {
                [$dist0] = self::dijkstra($adj, $onTrack[0]['node']);
                $a = self::farthest($onTrack, $dist0) ?? $onTrack[0]['node'];
            }
            [$dist, $prev] = self::dijkstra($adj, $a);
            $b = $explicit && isset($dist[end($onTrack)['node']]) ? end($onTrack)['node'] : self::farthest($onTrack, $dist);
            if ($b === null || $b === $a) {
                continue;
            }
            $path = [];
            for ($v = $b; $v !== null; $v = $prev[$v] ?? null) {
                $path[] = $coords[$v];
            }
            $path = array_reverse($path);
            $cum = self::cumulative($path);
            $placed = [];
            foreach ($onTrack as $s) {
                if (self::distanceToPath($s['lat'], $s['lon'], $path) < 250) {
                    $placed[] = $s + ['d' => self::project($s['lat'], $s['lon'], $path, $cum)];
                }
            }
            if (count($placed) < 2) {
                continue;
            }
            usort($placed, fn($x, $y) => $x['d'] <=> $y['d']);
            // no stop list: the direction comes from the "from" tag of the relation (e.g. RFR D "Gobaâ → Tunis")
            $fromTag = (string) ($t['from'] ?? '');
            if (!$explicit && $fromTag !== '' && self::samePlace($fromTag, self::nameOf(end($placed)['tags']))
                && !self::samePlace($fromTag, self::nameOf($placed[0]['tags']))) {
                $path = array_reverse($path);
                $cum = self::cumulative($path);
                foreach ($placed as &$p) {
                    $p['d'] = self::project($p['lat'], $p['lon'], $path, $cum);
                }
                unset($p);
                usort($placed, fn($x, $y) => $x['d'] <=> $y['d']);
            }
            // the vehicle runs from the first to the last stop: cut the track there
            $first = $placed[0]['d'];
            $last = end($placed)['d'];
            [$path, $cum] = self::cut($path, $cum, $first, $last);
            $routeStops = [];
            foreach ($placed as $p) {
                $d = round($p['d'] - $first);
                if ($routeStops && $d - end($routeStops)['d'] < 60) {      // same stop twice (both platforms)
                    continue;
                }
                $routeStops[] = ['s' => self::stationIndex($stations, $p), 'd' => $d];
            }
            if (count($routeStops) < 2) {
                continue;
            }
            $simple = self::simplify($path, 0.00012);                       // ~12 m
            $simpleCum = self::cumulative($simple);
            $scale = end($cum) > 0 ? end($simpleCum) / end($cum) : 1;      // keep the stops on the simplified track
            foreach ($routeStops as &$rs) {
                $rs['d'] = (int) round($rs['d'] * $scale);
            }
            unset($rs);
            $key = $mode . ($ref !== '' && in_array($mode, ['metro', 'rfr'], true) ? ':' . $ref : '');
            $routes[] = [
                'id'     => 'r' . $rel['id'],
                'osm'    => (int) $rel['id'],
                'mode'   => $mode,
                'ref'    => $ref,
                'name'   => self::nameOf($t),
                'from'   => $stations[$routeStops[0]['s']]['name'],
                'to'     => $stations[end($routeStops)['s']]['name'],
                'colour' => self::COLOURS[$key] ?? (self::COLOURS[$mode] ?? '#6B4423'),
                'length' => (int) round(end($simpleCum)),
                'path'   => array_map(fn($p) => [round($p[0], 5), round($p[1], 5)], $simple),
                'stops'  => $routeStops,
            ];
        }
        // a route without a twin in the other direction is run both ways by the simulation
        foreach ($routes as $i => &$r) {
            $twin = false;
            foreach ($routes as $j => $o) {
                if ($i !== $j && $o['mode'] === $r['mode'] && $o['ref'] === $r['ref']
                    && $o['stops'][0]['s'] === end($r['stops'])['s'] && end($o['stops'])['s'] === $r['stops'][0]['s']) {
                    $twin = true;
                    break;
                }
            }
            $r['both'] = !$twin;
        }
        unset($r);
        // stations: modes + routes serving them
        foreach ($routes as $ri => $r) {
            foreach ($r['stops'] as $st) {
                $stations[$st['s']]['routes'][$ri] = $ri;
                $stations[$st['s']]['modes'][$r['mode']] = $r['mode'];
            }
        }
        $stations = array_map(fn($s) => [
            'name' => $s['name'], 'ar' => $s['ar'], 'lat' => round($s['lat'], 5), 'lon' => round($s['lon'], 5),
            'modes' => array_values($s['modes'] ?? []), 'routes' => array_values($s['routes'] ?? []),
        ], $stations);
        return [
            'built_at' => time(),
            'source'   => 'OpenStreetMap contributors (ODbL), Overpass API',
            'stations' => $stations,
            'routes'   => $routes,
        ];
    }

    /** [mode, ref] of an OSM route */
    private static function classify(array $t): array
    {
        $name = (string) ($t['name:fr'] ?? $t['name'] ?? '');
        $ref = (string) ($t['ref'] ?? '');
        if (($t['route'] ?? '') !== 'train') {
            if (stripos($name, 'TGM') !== false) {
                return ['tgm', 'TGM'];
            }
            return ['metro', preg_match('/^\d$/', $ref) ? $ref : (preg_match('/Ligne\s*(\d)/i', $name, $m) ? $m[1] : $ref)];
        }
        if (stripos($name, 'RFR') !== false) {
            return ['rfr', preg_match('/^[A-Z]$/', $ref) ? $ref : (preg_match('/Ligne\s*([A-Z])\b/', $name, $m) ? $m[1] : '')];
        }
        if (stripos($name, 'Borj Cedria') !== false || str_contains($ref, 'الضاحية')) {
            return ['suburb', 'Banlieue Sud'];
        }
        return ['mainline', ''];
    }

    /** French name first (the site is in English / French), then English, then the local name */
    private static function nameOf(array $t): string
    {
        return trim((string) ($t['name:fr'] ?? $t['name:en'] ?? $t['name'] ?? ''));
    }

    /** Index of the merged station (same name within 400 m), creating it when needed */
    private static function stationIndex(array &$stations, array $stop): int
    {
        $name = self::nameOf($stop['tags']);
        foreach ($stations as $i => $s) {
            if (self::norm($s['name']) === self::norm($name) && self::meters($s['lat'], $s['lon'], $stop['lat'], $stop['lon']) < 400) {
                return $i;
            }
        }
        $stations[] = ['name' => $name, 'ar' => (string) ($stop['tags']['name:ar'] ?? ''), 'lat' => $stop['lat'], 'lon' => $stop['lon']];
        return count($stations) - 1;
    }

    // ---------------- geometry (small helpers, metres) ----------------
    public static function meters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371000;
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dp = $p2 - $p1;
        $dl = deg2rad($lon2 - $lon1);
        $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /**
     * The track of a relation as a graph: [coords (node => [lat, lon]), adjacency (node => [neighbour => metres])].
     * The ways of an OSM relation are often listed out of order or reversed: a graph does not care.
     * Points shared by two ways are the same node; a way end left a few metres from the next way is joined to it.
     */
    private static function graph(array $members): array
    {
        $coords = [];
        $adj = [];
        $ends = [];
        $id = function (float $lat, float $lon) use (&$coords): string {
            $k = sprintf('%.6f,%.6f', $lat, $lon);
            $coords[$k] = [$lat, $lon];
            return $k;
        };
        $link = function (string $a, string $b, float $w) use (&$adj): void {
            if ($a !== $b) {
                $adj[$a][$b] = $w;
                $adj[$b][$a] = $w;
            }
        };
        foreach ($members as $m) {
            if ($m['type'] !== 'way' || empty($m['geometry']) || str_contains((string) $m['role'], 'platform')) {
                continue;
            }
            $prev = null;
            foreach ($m['geometry'] as $g) {
                $k = $id((float) $g['lat'], (float) $g['lon']);
                if ($prev !== null) {
                    $link($prev, $k, self::meters($coords[$prev][0], $coords[$prev][1], $coords[$k][0], $coords[$k][1]));
                }
                $prev = $k;
            }
            $first = sprintf('%.6f,%.6f', $m['geometry'][0]['lat'], $m['geometry'][0]['lon']);
            $ends[$first] = true;
            $ends[$prev] = true;
        }
        // small mapping gaps: every way end is joined to the nearest other point less than 40 m away
        foreach (array_keys($ends) as $e) {
            [$lat, $lon] = $coords[$e];
            $best = null;
            $bestD = 40.0;
            foreach ($coords as $k => [$y, $x]) {
                if ($k === $e || isset($adj[$e][$k]) || abs($y - $lat) > 0.0005 || abs($x - $lon) > 0.0006) {
                    continue;
                }
                $d = self::meters($lat, $lon, $y, $x);
                if ($d < $bestD) {
                    $bestD = $d;
                    $best = $k;
                }
            }
            if ($best !== null) {
                $link($e, $best, $bestD);
            }
        }
        return [$coords, $adj];
    }

    /** [node, metres] of the graph point nearest to (lat, lon) */
    private static function nearestNode(array $coords, float $lat, float $lon): array
    {
        $best = null;
        $bestD = INF;
        foreach ($coords as $k => [$y, $x]) {
            if (abs($y - $lat) > 0.01 || abs($x - $lon) > 0.012) {            // ~1 km: skip far points quickly
                continue;
            }
            $d = self::meters($lat, $lon, $y, $x);
            if ($d < $bestD) {
                $bestD = $d;
                $best = $k;
            }
        }
        return [$best, $bestD];
    }

    /** Shortest distances along the track from $src: [dist (node => metres), prev (node => node)] */
    private static function dijkstra(array $adj, string $src): array
    {
        $dist = [$src => 0.0];
        $prev = [];
        $done = [];
        $queue = new SplPriorityQueue();
        $queue->insert($src, 0);
        while (!$queue->isEmpty()) {
            $v = $queue->extract();
            if (isset($done[$v])) {
                continue;
            }
            $done[$v] = true;
            foreach ($adj[$v] ?? [] as $n => $w) {
                $nd = $dist[$v] + $w;
                if (!isset($dist[$n]) || $nd < $dist[$n]) {
                    $dist[$n] = $nd;
                    $prev[$n] = $v;
                    $queue->insert($n, -$nd);
                }
            }
        }
        return [$dist, $prev];
    }

    /** Node of the stop reachable from the source and farthest from it (or null) */
    private static function farthest(array $stops, array $dist): ?string
    {
        $best = null;
        $bestD = -1.0;
        foreach ($stops as $s) {
            if (isset($dist[$s['node']]) && $dist[$s['node']] > $bestD) {
                $bestD = $dist[$s['node']];
                $best = $s['node'];
            }
        }
        return $best;
    }

    private static function cumulative(array $path): array
    {
        $cum = [0.0];
        for ($i = 1; $i < count($path); $i++) {
            $cum[] = $cum[$i - 1] + self::meters($path[$i - 1][0], $path[$i - 1][1], $path[$i][0], $path[$i][1]);
        }
        return $cum;
    }

    /** Distance along the track of the point of the track nearest to (lat, lon) */
    private static function project(float $lat, float $lon, array $path, array $cum): float
    {
        $best = INF;
        $bestD = 0.0;
        $k = cos(deg2rad($lat));
        for ($i = 1; $i < count($path); $i++) {
            [$ay, $ax] = $path[$i - 1];
            [$by, $bx] = $path[$i];
            $dx = ($bx - $ax) * $k;
            $dy = $by - $ay;
            $len2 = $dx * $dx + $dy * $dy;
            $u = $len2 > 0 ? max(0, min(1, ((($lon - $ax) * $k) * $dx + ($lat - $ay) * $dy) / $len2)) : 0;
            $px = $ax + ($bx - $ax) * $u;
            $py = $ay + $dy * $u;
            $dist = self::meters($lat, $lon, $py, $px);
            if ($dist < $best) {
                $best = $dist;
                $bestD = $cum[$i - 1] + ($cum[$i] - $cum[$i - 1]) * $u;
            }
        }
        return $bestD;
    }

    private static function distanceToPath(float $lat, float $lon, array $path): float
    {
        $best = INF;
        $k = cos(deg2rad($lat));
        for ($i = 1; $i < count($path); $i++) {
            [$ay, $ax] = $path[$i - 1];
            [$by, $bx] = $path[$i];
            $dx = ($bx - $ax) * $k;
            $dy = $by - $ay;
            $len2 = $dx * $dx + $dy * $dy;
            $u = $len2 > 0 ? max(0, min(1, ((($lon - $ax) * $k) * $dx + ($lat - $ay) * $dy) / $len2)) : 0;
            $best = min($best, self::meters($lat, $lon, $ay + $dy * $u, $ax + ($bx - $ax) * $u));
        }
        return $best;
    }

    /** The part of the track between two distances (the first and the last stop) */
    private static function cut(array $path, array $cum, float $from, float $to): array
    {
        $at = function (float $d) use ($path, $cum): array {
            for ($i = 1; $i < count($path); $i++) {
                if ($cum[$i] >= $d) {
                    $seg = $cum[$i] - $cum[$i - 1];
                    $u = $seg > 0 ? ($d - $cum[$i - 1]) / $seg : 0;
                    return [$path[$i - 1][0] + ($path[$i][0] - $path[$i - 1][0]) * $u, $path[$i - 1][1] + ($path[$i][1] - $path[$i - 1][1]) * $u];
                }
            }
            return end($path);
        };
        $out = [$at($from)];
        for ($i = 0; $i < count($path); $i++) {
            if ($cum[$i] > $from && $cum[$i] < $to) {
                $out[] = $path[$i];
            }
        }
        $out[] = $at($to);
        return [$out, self::cumulative($out)];
    }

    /** Ramer–Douglas–Peucker simplification (tolerance in degrees), iterative */
    private static function simplify(array $pts, float $tol): array
    {
        $n = count($pts);
        if ($n < 3) {
            return $pts;
        }
        $keep = array_fill(0, $n, false);
        $keep[0] = $keep[$n - 1] = true;
        $stack = [[0, $n - 1]];
        while ($stack) {
            [$a, $b] = array_pop($stack);
            $max = 0.0;
            $idx = -1;
            [$ay, $ax] = $pts[$a];
            [$by, $bx] = $pts[$b];
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $len = sqrt($dx * $dx + $dy * $dy);
            for ($i = $a + 1; $i < $b; $i++) {
                $d = $len > 0 ? abs($dy * $pts[$i][1] - $dx * $pts[$i][0] + $bx * $ay - $by * $ax) / $len
                              : sqrt(($pts[$i][1] - $ax) ** 2 + ($pts[$i][0] - $ay) ** 2);
                if ($d > $max) {
                    $max = $d;
                    $idx = $i;
                }
            }
            if ($max > $tol && $idx > 0) {
                $keep[$idx] = true;
                $stack[] = [$a, $idx];
                $stack[] = [$idx, $b];
            }
        }
        return array_values(array_filter($pts, fn($p, $i) => $keep[$i], ARRAY_FILTER_USE_BOTH));
    }
}
