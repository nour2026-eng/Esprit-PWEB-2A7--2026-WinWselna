<?php
/**
 * Controller/ProjectAiController.php — Win Projects advanced feature: artificial intelligence.
 *
 *  1. DELAY PREDICTION (our own machine-learning model, Python / scikit-learn, ai/ folder)
 *     The features of each project are computed here from the database and sent to the local Flask service
 *     (AI_SERVICE_URL, 127.0.0.1:5005). It answers the risk of delay (0..1), the expected delay in days and the
 *     main factors. If the service is not running, the site keeps working and just says so.
 *
 *  2. AI SUMMARIES & REPORTS (Groq API, LLM — key GROQ_API_KEY in Config/secrets.php, never pushed)
 *     A citizen summary or a full report, written ONLY from the project's real data (+ the delay prediction),
 *     in English, French or Arabic. Every text is cached in project_ai_texts and reused while the
 *     project data has not changed (data_hash), so the free quota is not wasted. Visitors: 8 new texts / 10 min.
 */
require_once __DIR__ . '/AuthController.php';
require_once dirname(__DIR__) . '/Model/ProjectModel.php';
require_once dirname(__DIR__) . '/Model/MilestoneModel.php';
require_once dirname(__DIR__) . '/Model/ProjectAiTextModel.php';

class ProjectAiController extends AuthController
{
    /** code => [label shown in the menu, language name given to the AI, text direction] */
    public const LANGS = [
        'en' => ['English',  'English',                                                     'ltr'],
        'fr' => ['Français', 'French',                                                      'ltr'],
        'ar' => ['العربية',   'Modern Standard Arabic',                                      'rtl'],
    ];
    public const KINDS = ['summary' => 'SUMMARY', 'report' => 'REPORT'];
    public const PDF_LANGS = ['en', 'fr'];           // the PDF fonts (Helvetica) cannot draw Arabic letters
    private const VISITOR_LIMIT = 8;                  // new AI texts per 10 minutes and per session (admins: no limit)
    private const GROQ_URL = 'https://api.groq.com/openai/v1/chat/completions';
    /** tried in this order after GROQ_MODEL when Groq says a model does not exist anymore (Groq retires models over time) */
    private const GROQ_FALLBACKS = ['openai/gpt-oss-120b', 'openai/gpt-oss-20b', 'qwen/qwen3.8-27b'];

    private static ?bool $serviceUp = null;
    private static ?array $health = null;

    // ==============================================================
    // 1. DELAY PREDICTION (Python model)
    // ==============================================================
    /** Late milestones per project: [project_id => count] (one query for the whole list). */
    public function lateCounts(): array
    {
        $rows = $this->db->query('SELECT project_id, COUNT(*) AS n FROM milestones WHERE is_done = 0 AND due_date < CURDATE() GROUP BY project_id')->fetchAll();
        return array_column($rows, 'n', 'project_id');
    }

    /**
     * The 8 features of the model for one project, or a reason string when no prediction makes sense.
     * Same definitions as ai/features.py.
     */
    public static function features(ProjectModel $p, int $lateMilestones): array|string
    {
        if ($p->getStatus() === 'DONE') {
            return 'done';
        }
        if (!$p->getStartDate() || !$p->getPlannedEnd()) {
            return 'dates';
        }
        $start = strtotime($p->getStartDate());
        $end = strtotime($p->getPlannedEnd());
        $duration = max(1, (int) round(($end - $start) / 86400));
        $elapsed = max(0.0, min(3.0, (strtotime('today') - $start) / 86400 / $duration));
        $progress = $p->getProgress() / 100;
        $total = $p->getMilestonesTotal();
        return [
            'id'            => $p->getId(),
            'budget_m'      => round($p->getBudget() / 1000000, 3),
            'duration_days' => $duration,
            'elapsed_ratio' => round($elapsed, 3),
            'progress'      => round($progress, 3),
            'schedule_gap'  => round($elapsed - $progress, 3),
            'milestones'    => $total,
            'late_ratio'    => $total > 0 ? round($lateMilestones / $total, 3) : 0,
            'active'        => $p->getStatus() === 'ACTIVE' || $elapsed > 0 ? 1 : 0,
        ];
    }

    /** Small HTTP call to the local Python service. */
    private function service(string $path, ?array $body = null, int $timeout = 4): ?array
    {
        // service seen down less than 60 s ago: do not wait for it again on every page
        if (($_SESSION['ai_down_until'] ?? 0) > time()) {
            return null;
        }
        $ch = curl_init(rtrim(AI_SERVICE_URL, '/') . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT        => $timeout,
        ]);
        if ($body !== null) {
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
        }
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($res === false || $code === 0) {
            $_SESSION['ai_down_until'] = time() + 60;       // not running: try again in a minute
            return null;
        }
        if ($code !== 200) {
            return null;
        }
        unset($_SESSION['ai_down_until']);
        $json = json_decode((string) $res, true);
        return is_array($json) ? $json : null;
    }

    /** Model information (trained_at, metrics) or null when the service is off. */
    public function health(): ?array
    {
        if (self::$health === null && self::$serviceUp !== false) {
            self::$health = $this->service('/health', null, 2);
            self::$serviceUp = self::$health !== null;
        }
        return self::$health;
    }

    /**
     * Predictions for a list of projects: [project_id => ['risk', 'level', 'delay_days', 'factors', 'estimated_end'] | ['reason' => ...]].
     * Returns null when the AI service is not running.
     * @param ProjectModel[] $projects
     */
    public function predict(array $projects, ?array $lateCounts = null): ?array
    {
        if (!$projects) {
            return [];
        }
        $lateCounts ??= $this->lateCounts();
        $out = [];
        $send = [];
        foreach ($projects as $p) {
            $f = self::features($p, (int) ($lateCounts[$p->getId()] ?? 0));
            if (is_string($f)) {
                $out[$p->getId()] = ['reason' => $f];
            } else {
                $send[] = $f;
            }
        }
        if ($send) {
            $res = $this->service('/predict', ['projects' => $send]);
            if ($res === null || !isset($res['predictions'])) {
                self::$serviceUp = false;
                return null;
            }
            self::$serviceUp = true;
            $byId = [];
            foreach ($projects as $p) {
                $byId[$p->getId()] = $p;
            }
            foreach ($res['predictions'] as $pr) {
                $id = (int) ($pr['id'] ?? 0);
                if (!isset($byId[$id])) {
                    continue;
                }
                $delay = max(0, (int) ($pr['delay_days'] ?? 0));
                $end = $byId[$id]->getPlannedEnd();
                $out[$id] = [
                    'risk'          => (float) ($pr['risk'] ?? 0),
                    'level'         => in_array($pr['level'] ?? '', ['low', 'medium', 'high'], true) ? $pr['level'] : 'low',
                    'delay_days'    => $delay,
                    'estimated_end' => $end ? date('Y-m-d', strtotime($end . " +$delay days")) : null,
                    'factors'       => array_slice(array_map(fn($f) => ['label' => (string) ($f['label'] ?? ''), 'impact' => (float) ($f['impact'] ?? 0)],
                                                             (array) ($pr['factors'] ?? [])), 0, 3),
                ];
            }
        }
        return $out;
    }

    // ==============================================================
    // 1b. STORED PREDICTIONS (project_predictions) — kept up to date in the background
    // ==============================================================
    /** Projects with their milestone counts (same data as ProjectController, read here to avoid a circular dependency). */
    private function loadProjects(?array $ids): array
    {
        $sql = 'SELECT p.*, (SELECT COUNT(*) FROM milestones m WHERE m.project_id = p.id) AS milestones_total,
                (SELECT COUNT(*) FROM milestones m WHERE m.project_id = p.id AND m.is_done = 1) AS milestones_done FROM projects p';
        if ($ids !== null) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
            if (!$ids) {
                return [];
            }
            $sql .= ' WHERE p.id IN (' . implode(',', $ids) . ')';            // integers only (intval above)
        }
        return array_map(fn($r) => ProjectModel::fromArray($r), $this->db->query($sql)->fetchAll());
    }

    /** Fingerprint of what the model sees: when it changes (data edited, days passed), the prediction is recalculated. */
    private static function hashOf(array|string $features): string
    {
        if (is_array($features)) {
            unset($features['id']);
        }
        return sha1(is_array($features) ? json_encode($features) : $features);
    }

    /**
     * Recalculates the stored predictions that are missing or out of date (all projects when $ids is null).
     * Only the projects whose model inputs changed are sent to the Python service (one call for all of them).
     * Returns false if some prediction could not be refreshed because the service is off (the old values stay).
     */
    public function refresh(?array $ids = null, bool $force = false): bool
    {
        $projects = $this->loadProjects($ids);
        if (!$projects) {
            return true;
        }
        $late = $this->lateCounts();
        $stored = [];
        foreach ($this->db->query('SELECT project_id, features_hash FROM project_predictions')->fetchAll() as $r) {
            $stored[(int) $r['project_id']] = $r['features_hash'];
        }
        $toPredict = [];
        $hashes = [];
        $save = $this->db->prepare('INSERT INTO project_predictions (project_id, state, risk, level, delay_days, estimated_end, factors, features_hash, computed_at)
                                    VALUES (:p, :s, :r, :l, :d, :e, :f, :h, NOW())
                                    ON DUPLICATE KEY UPDATE state = VALUES(state), risk = VALUES(risk), level = VALUES(level), delay_days = VALUES(delay_days),
                                    estimated_end = VALUES(estimated_end), factors = VALUES(factors), features_hash = VALUES(features_hash), computed_at = NOW()');
        foreach ($projects as $p) {
            $f = self::features($p, (int) ($late[$p->getId()] ?? 0));
            $hash = self::hashOf($f);
            if (!$force && ($stored[$p->getId()] ?? '') === $hash) {
                continue;                                                    // up to date
            }
            if (is_string($f)) {                                             // finished / no dates: no need for the model
                $save->execute(['p' => $p->getId(), 's' => $f === 'done' ? 'DONE' : 'NO_DATES', 'r' => null, 'l' => null, 'd' => 0,
                                'e' => null, 'f' => null, 'h' => $hash]);
                continue;
            }
            $toPredict[$p->getId()] = $p;
            $hashes[$p->getId()] = $hash;
        }
        if (!$toPredict) {
            return true;
        }
        $res = $this->predict(array_values($toPredict), $late);
        if ($res === null) {
            return false;                                                    // service off: refreshed later
        }
        foreach ($res as $id => $pr) {
            if (!isset($pr['risk'], $hashes[$id])) {
                continue;
            }
            $save->execute(['p' => $id, 's' => 'RISK', 'r' => $pr['risk'], 'l' => $pr['level'], 'd' => $pr['delay_days'],
                            'e' => $pr['estimated_end'], 'f' => json_encode($pr['factors'], JSON_UNESCAPED_UNICODE), 'h' => $hashes[$id]]);
        }
        return true;
    }

    /**
     * The stored prediction of a project (refreshed first if out of date and the service is running):
     * ['state' => RISK|DONE|NO_DATES, 'risk', 'level', 'delay_days', 'estimated_end', 'factors', 'computed_at', 'fresh' => bool] or null.
     */
    public function prediction(int $projectId, bool $force = false): ?array
    {
        $this->refresh([$projectId], $force);
        $stmt = $this->db->prepare('SELECT * FROM project_predictions WHERE project_id = :id');
        $stmt->execute(['id' => $projectId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $p = $this->loadProjects([$projectId])[0] ?? null;
        $current = $p ? self::hashOf(self::features($p, (int) ($this->lateCounts()[$projectId] ?? 0))) : '';
        return [
            'state'         => $row['state'],
            'risk'          => $row['risk'] !== null ? (float) $row['risk'] : null,
            'level'         => $row['level'],
            'delay_days'    => (int) $row['delay_days'],
            'estimated_end' => $row['estimated_end'],
            'factors'       => $row['factors'] ? (array) json_decode($row['factors'], true) : [],
            'computed_at'   => $row['computed_at'],
            'fresh'         => $current === $row['features_hash'],          // false = last known values (service was off)
        ];
    }

    /** Background hook: called after a project or one of its milestones changed. Never breaks the save. */
    public static function onProjectChanged(int $projectId): void
    {
        try {
            (new self())->refresh([$projectId]);
        } catch (Throwable $e) {
            error_log('[Win Wselna] AI refresh failed: ' . $e->getMessage());
        }
    }

    // ==============================================================
    // 2. AI SUMMARIES & REPORTS (Groq)
    // ==============================================================
    public static function groqConfigured(): bool
    {
        return GROQ_API_KEY !== '';
    }

    public static function langOk(string $lang): bool
    {
        return isset(self::LANGS[$lang]);
    }

    /** @return ProjectAiTextModel[] cached texts of a project, keyed "KIND-lang" */
    public function cachedTexts(int $projectId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM project_ai_texts WHERE project_id = :id');
        $stmt->execute(['id' => $projectId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $t = ProjectAiTextModel::fromArray($row);
            if (self::langOk($t->getLang())) {                  // a language no longer offered is ignored
                $out[$t->getKind() . '-' . $t->getLang()] = $t;
            }
        }
        return $out;
    }

    public function cachedText(int $projectId, string $kind, string $lang): ?ProjectAiTextModel
    {
        $stmt = $this->db->prepare('SELECT * FROM project_ai_texts WHERE project_id = :id AND kind = :k AND lang = :l');
        $stmt->execute(['id' => $projectId, 'k' => $kind, 'l' => $lang]);
        $row = $stmt->fetch();
        return $row ? ProjectAiTextModel::fromArray($row) : null;
    }

    /** The real data given to the AI (the AI must not invent anything else). @param MilestoneModel[] $milestones */
    public static function facts(ProjectModel $p, array $milestones, ?array $prediction): string
    {
        $d = fn(?string $x) => $x ? date('d M Y', strtotime($x)) : 'not set';
        $lines = [
            'Project: ' . $p->getTitle(),
            'Governorate (Tunisia): ' . $p->getGovernorate(),
            'Status: ' . $p->getStatusLabel() . ($p->isLate() ? ' (planned end date already passed)' : ''),
            'Budget: ' . number_format($p->getBudget(), 0, '.', ' ') . ' TND',
            'Start date: ' . $d($p->getStartDate()) . ' · Planned end: ' . $d($p->getPlannedEnd()),
            'Progress: ' . $p->getProgress() . ' % (' . $p->getMilestonesDone() . ' of ' . $p->getMilestonesTotal() . ' milestones done)',
            'Today: ' . date('d M Y'),
            'Description: ' . ($p->getDescription() !== '' ? $p->getDescription() : 'none'),
            'Milestones:',
        ];
        if (!$milestones) {
            $lines[] = '- none planned yet';
        }
        foreach ($milestones as $m) {
            $lines[] = '- ' . $m->getTitle() . ' · due ' . $d($m->getDueDate()) . ' · ' . ($m->isDone() ? 'done' : ($m->isLate() ? 'LATE (not done, due date passed)' : 'to do'));
        }
        // final result of OUR machine-learning model (stored, kept up to date in the background)
        $state = $prediction['state'] ?? (isset($prediction['risk']) ? 'RISK' : null);
        if ($state === 'RISK' && isset($prediction['risk'])) {
            $lines[] = 'DELAY PREDICTION by the municipality\'s machine-learning model (Random Forest), calculated on '
                . date('d M Y', strtotime($prediction['computed_at'] ?? 'now')) . (empty($prediction['fresh']) && isset($prediction['fresh']) ? ' (last known values)' : '') . ':';
            $lines[] = '- Risk of delay: ' . round($prediction['risk'] * 100) . ' % (' . $prediction['level'] . ' risk)';
            $lines[] = $prediction['delay_days'] > 0
                ? '- Expected delay: about ' . $prediction['delay_days'] . ' days · estimated real end: ' . $d($prediction['estimated_end']) . ' (planned: ' . $d($p->getPlannedEnd()) . ')'
                : '- Expected delay: none significant · the project should end on the planned date (' . $d($p->getPlannedEnd()) . ')';
            $lines[] = '- Main factors of the risk: ' . ($prediction['factors']
                ? implode(', ', array_map(fn($f) => $f['label'] . ' (+' . round(($f['impact'] ?? 0) * 100) . ' points)', $prediction['factors']))
                : 'none stands out');
        } elseif ($state === 'DONE') {
            $lines[] = 'DELAY PREDICTION: not needed, the project is finished.';
        } elseif ($state === 'NO_DATES') {
            $lines[] = 'DELAY PREDICTION: not possible yet, the project has no start date or planned end date.';
        } else {
            $lines[] = 'DELAY PREDICTION: not available at the moment.';
        }
        return implode("\n", $lines);
    }

    private function prompt(string $kind, string $lang): string
    {
        $language = self::LANGS[$lang][1];
        $common = "You are the communication assistant of a Tunisian municipality (platform \"Win Wselna?\"). "
                . "Use ONLY the facts given by the user: never invent numbers, dates, names or events. If something is unknown, say so. "
                . "Write in $language. Be neutral, clear and factual. Use plain text only (no bold, no tables, no emojis).";
        if ($kind === 'SUMMARY') {
            return $common . " Write a short summary for citizens (70 to 120 words, 1 or 2 paragraphs, no title, no lists): "
                 . "what the project is, where it stands today, what comes next and whether a delay is expected. "
                 . "If a DELAY PREDICTION with a risk percentage is given, quote that percentage and the estimated real end date exactly.";
        }
        return $common . " Write a structured project report (250 to 450 words) for the municipal administration. "
             . "Use exactly these sections, each title on its own line starting with '## ' (translate the titles into $language): "
             . "Overview, Progress and milestones, Budget, Risks and delay prediction, Recommendations. "
             . "Inside sections use short paragraphs or bullet lines starting with '- '. "
             . "In 'Risks and delay prediction' you MUST give, exactly as in the facts, the result of the machine-learning model: "
             . "the risk of delay in %, the risk level, the expected delay in days, the estimated real end date compared with the planned end, "
             . "the main factors with their points, and the date of the calculation. If the prediction is not available or not needed, say why. "
             . "Recommendations must follow from the facts, especially from the main risk factors.";
    }

    /**
     * Returns ['text' => ProjectAiTextModel, 'cached' => bool] or ['error' => message].
     * $force (admin only): write a new text even if the cached one is still up to date.
     */
    public function generate(ProjectModel $p, array $milestones, ?array $prediction, string $kind, string $lang, bool $force): array
    {
        if (!self::groqConfigured()) {
            return ['error' => 'The AI texts are not configured on this server yet (Groq API key missing).'];
        }
        $facts = self::facts($p, $milestones, $prediction);
        $hash = sha1($kind . '|' . $lang . '|' . GROQ_MODEL . '|' . $facts);
        $cached = $this->cachedText($p->getId(), $kind, $lang);
        if ($cached && $cached->getDataHash() === $hash && !$force) {
            return ['text' => $cached, 'cached' => true];
        }

        // anti-abuse: visitors and citizens can ask for a limited number of NEW texts
        if (self::currentRole() !== 'ADMIN') {
            $now = time();
            $_SESSION['ai_calls'] = array_values(array_filter($_SESSION['ai_calls'] ?? [], fn($t) => $t > $now - 600));
            if (count($_SESSION['ai_calls']) >= self::VISITOR_LIMIT) {
                return ['error' => 'Too many AI requests. Please wait a few minutes.'];
            }
            $_SESSION['ai_calls'][] = $now;
        }

        $res = $this->groq([
            ['role' => 'system', 'content' => $this->prompt($kind, $lang)],
            ['role' => 'user', 'content' => "Facts about the project:\n" . $facts],
        ], $kind === 'REPORT' ? 2400 : 1000);       // room for the model's hidden reasoning + the text
        if (isset($res['error'])) {
            return $res;
        }
        $clean = preg_replace('~<think>.*?</think>~su', '', $res['text']);           // some models show their reasoning
        $text = trim(preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", '**', '###'], ["\n", '', '##'], $clean)));
        if ($text === '') {
            return ['error' => 'The AI returned an empty text. Please try again.'];
        }
        $this->db->prepare('INSERT INTO project_ai_texts (project_id, kind, lang, content, model, data_hash, created_at)
                            VALUES (:p, :k, :l, :c, :m, :h, NOW())
                            ON DUPLICATE KEY UPDATE content = VALUES(content), model = VALUES(model), data_hash = VALUES(data_hash), created_at = NOW()')
                 ->execute(['p' => $p->getId(), 'k' => $kind, 'l' => $lang, 'c' => $text, 'm' => $res['model'], 'h' => $hash]);
        return ['text' => $this->cachedText($p->getId(), $kind, $lang), 'cached' => false];
    }

    /**
     * Groq chat completion (OpenAI-compatible API), HTTPS with certificate check.
     * Tries GROQ_MODEL first, then GROQ_FALLBACKS when Groq answers that a model does not exist (retired).
     * Returns ['text' => …, 'model' => model really used] or ['error' => …].
     */
    private function groq(array $messages, int $maxTokens): array
    {
        $tried = [];
        foreach (array_unique(array_merge([GROQ_MODEL], self::GROQ_FALLBACKS)) as $model) {
            $payload = ['model' => $model, 'messages' => $messages, 'temperature' => 0.3, 'max_tokens' => $maxTokens];
            if (str_starts_with($model, 'openai/gpt-oss')) {
                $payload['reasoning_effort'] = 'low';          // short hidden reasoning: fast, leaves room for the text
            } elseif (str_starts_with($model, 'qwen/')) {
                $payload['reasoning_effort'] = 'none';
            }
            $ch = curl_init(self::GROQ_URL);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 45,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CAINFO         => MAIL_CA_FILE,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . GROQ_API_KEY],
                CURLOPT_POSTFIELDS     => json_encode($payload),
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($body === false) {
                error_log('[Win Wselna] Groq unreachable: ' . $err);
                return ['error' => 'The AI service (Groq) cannot be reached. Check the internet connection.'];
            }
            $json = json_decode((string) $body, true);
            if ($code === 200) {
                $text = (string) ($json['choices'][0]['message']['content'] ?? '');
                if ($text === '' && ($json['choices'][0]['finish_reason'] ?? '') === 'length') {
                    return ['error' => 'The AI text was too long and got cut. Please try again.'];
                }
                return ['text' => $text, 'model' => $model];
            }
            error_log('[Win Wselna] Groq HTTP ' . $code . ' (' . $model . '): ' . substr((string) $body, 0, 300));
            $codeName = (string) ($json['error']['code'] ?? '');
            $retired = $code === 404 || in_array($codeName, ['model_not_found', 'model_decommissioned'], true)
                    || str_contains((string) ($json['error']['message'] ?? ''), 'decommissioned');
            if ($retired) {
                $tried[] = $model;
                continue;                                       // this model is gone: try the next one
            }
            return ['error' => match (true) {
                $code === 401 || $code === 403 => 'The Groq API key was refused: check GROQ_API_KEY in Config/secrets.php.',
                $code === 429                  => 'The free AI quota is reached for now. Please try again in a minute.',
                default                        => 'The AI service returned an error. Please try again later.',
            }];
        }
        return ['error' => 'None of the AI models is available anymore (' . implode(', ', $tried) . '): set GROQ_MODEL in Config/secrets.php to a model listed on console.groq.com.'];
    }

    /** AI text → safe HTML: everything escaped, then "## " titles and "- " bullets formatted. */
    public static function toHtml(string $text): string
    {
        $html = '';
        $inList = false;
        foreach (preg_split('/\R/u', $text) as $line) {          // /u: \R must not cut inside UTF-8 letters (byte 0x85)
            $line = trim($line);
            $isItem = preg_match('/^[-•*]\s+(.+)$/u', $line, $m);
            if ($inList && !$isItem) {
                $html .= '</ul>';
                $inList = false;
            }
            if ($line === '') {
                continue;
            }
            if (preg_match('/^#{1,3}\s*(.+)$/u', $line, $h)) {
                $html .= '<h4>' . e($h[1]) . '</h4>';
            } elseif ($isItem) {
                $html .= ($inList ? '' : '<ul>') . '<li>' . e($m[1]) . '</li>';
                $inList = true;
            } else {
                $html .= '<p>' . e($line) . '</p>';
            }
        }
        return $html . ($inList ? '</ul>' : '');
    }
}
