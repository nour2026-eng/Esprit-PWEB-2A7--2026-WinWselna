<?php
/**
 * Controller/PdfController.php
 * Builds real PDF files in pure PHP (no external library): A4 landscape, Helvetica fonts, site colours,
 * a branded header on every page, optional info cards + paragraph, a table with a repeated header row,
 * alternate row colours and "Page x / y".
 *
 * Documents: usersReport() (Win Account) · projectsReport(), milestonesReport(), projectSheet() (Win Projects) ·
 * jobOffersReport(), applicationsReport() (Win Jobs).
 * The lists export EXACTLY what is on screen (same filters, same sort). Other modules can call report().
 */
class PdfController
{
    private const W = 842;           // A4 landscape, in points (1 pt = 1/72 inch)
    private const H = 595;
    private const M = 36;            // page margin

    private array $pages = [];
    private string $cur = '';

    // Helvetica character widths (1/1000 of the font size) for ASCII 32..126 — used to fit the text in the columns
    private const HELV = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,
        278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,
        667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,
        500,722,500,500,500,334,260,334,584];

    public const NAVY  = [0.043, 0.145, 0.271];
    public const RED   = [0.906, 0.0, 0.075];
    public const TEAL  = [0.055, 0.498, 0.471];
    public const BLUE  = [0.122, 0.341, 0.722];
    public const AMBER = [0.541, 0.384, 0.0];
    public const SAND  = [0.969, 0.945, 0.910];
    public const GRAY  = [0.420, 0.478, 0.561];
    public const INK   = [0.200, 0.267, 0.361];
    public const LINE  = [0.902, 0.867, 0.812];

    // ==============================================================
    // WIN ACCOUNT — users list
    // ==============================================================
    /** @param UserModel[] $users */
    public function usersReport(array $users, array $filters, string $exportedBy): void
    {
        $rows = [];
        foreach ($users as $u) {
            $rows[] = ['cells' => [(string) $u->getId(), $u->getFullName(), $u->getEmail(), $u->getPhone(), $u->getGovernorate(),
                                   ucfirst(strtolower($u->getRole())), $u->isVerified() ? 'Yes' : 'No', $u->isBanned() ? 'Banned' : 'Active',
                                   date('d M Y', strtotime($u->getCreatedAt()))],
                       'colors' => [0 => self::GRAY, 7 => $u->isBanned() ? self::RED : self::TEAL], 'bold' => [1, 7]];
        }
        $parts = [];
        if ($filters['q'] !== '')        $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['role'] !== '')     $parts[] = 'role ' . ucfirst(strtolower($filters['role']));
        if ($filters['status'] !== '')   $parts[] = $filters['status'];
        if ($filters['verified'] !== '') $parts[] = $filters['verified'] === 'yes' ? 'verified' : 'not verified';
        if ($filters['gov'] !== '')      $parts[] = $filters['gov'];
        $this->report([
            'title'   => 'Users list',
            'section' => 'Back office  ·  Users & roles',
            'meta'    => $this->meta($exportedBy, count($rows), 'account', $parts, UserController::SORTS[$filters['sort']][0] ?? ''),
            'cols'    => [['#', 34], ['Full name', 150], ['Email', 196], ['Phone', 78], ['Governorate', 88], ['Role', 52], ['Verified', 50], ['Status', 52], ['Created', 70]],
            'rows'    => $rows,
            'empty'   => 'No account matches these filters.',
            'footer'  => 'Win Wselna?  ·  Users report  ·  Confidential: personal data, for administrators only',
            'file'    => 'winwselna-users-' . date('Y-m-d') . '.pdf',
        ]);
    }

    // ==============================================================
    // WIN PROJECTS — projects list, milestones list, one project sheet
    // ==============================================================
    private function projectStatusColor(string $status): array
    {
        return ['PLANNED' => self::BLUE, 'ACTIVE' => self::AMBER, 'DONE' => self::TEAL][$status] ?? self::INK;
    }

    private function d(?string $date): string
    {
        return $date ? date('d M Y', strtotime($date)) : '-';
    }

    private function tnd(float $n): string
    {
        return number_format($n, 0, '.', ' ');
    }

    /** @param ProjectModel[] $projects */
    public function projectsReport(array $projects, array $filters, string $exportedBy): void
    {
        $rows = [];
        $budget = 0.0;
        foreach ($projects as $p) {
            $budget += $p->getBudget();
            $rows[] = ['cells' => [(string) $p->getId(), $p->getTitle(), $p->getGovernorate(), $p->getStatusLabel() . ($p->isLate() ? ' (late)' : ''),
                                   $this->tnd($p->getBudget()), $p->getProgress() . ' %', $p->getMilestonesDone() . ' / ' . $p->getMilestonesTotal(),
                                   $this->d($p->getStartDate()), $this->d($p->getPlannedEnd())],
                       'colors' => [0 => self::GRAY, 3 => $p->isLate() ? self::RED : $this->projectStatusColor($p->getStatus())], 'bold' => [1, 3]];
        }
        $parts = [];
        if ($filters['q'] !== '')      $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['status'] !== '') $parts[] = ProjectModel::STATUSES[$filters['status']] ?? $filters['status'];
        if ($filters['gov'] !== '')    $parts[] = $filters['gov'];
        $done = count(array_filter($projects, fn($p) => $p->getStatus() === 'DONE'));
        $avg = $projects ? (int) round(array_sum(array_map(fn($p) => $p->getProgress(), $projects)) / count($projects)) : 0;
        $this->report([
            'title'   => 'Public projects',
            'section' => 'Back office  ·  Win Projects',
            'meta'    => $this->meta($exportedBy, count($rows), 'project', $parts, ProjectController::SORTS[$filters['sort']][0] ?? ''),
            'cards'   => [['Projects', (string) count($projects)], ['Total budget', $this->tnd($budget) . ' TND'],
                          ['Average progress', $avg . ' %'], ['Done', $done . ' / ' . count($projects)]],
            'cols'    => [['#', 30], ['Project', 200], ['Governorate', 85], ['Status', 75], ['Budget (TND)', 95], ['Progress', 55], ['Milestones', 70], ['Start', 80], ['Planned end', 80]],
            'rows'    => $rows,
            'empty'   => 'No project matches these filters.',
            'footer'  => 'Win Wselna?  ·  Win Projects report',
            'file'    => 'winwselna-projects-' . date('Y-m-d') . '.pdf',
        ]);
    }

    /** @param MilestoneModel[] $milestones */
    public function milestonesReport(array $milestones, array $filters, string $exportedBy): void
    {
        $rows = [];
        foreach ($milestones as $m) {
            [$state, $color] = $m->isDone() ? ['Done', self::TEAL] : ($m->isLate() ? ['Late', self::RED] : ['To do', self::AMBER]);
            $rows[] = ['cells' => [(string) $m->getId(), $m->getTitle(), $m->getProjectTitle(), $m->getProjectGovernorate(), $this->d($m->getDueDate()), $state],
                       'colors' => [0 => self::GRAY, 5 => $color], 'bold' => [1, 5]];
        }
        $parts = [];
        if ($filters['q'] !== '')       $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['project'] !== '') $parts[] = 'project #' . $filters['project'];
        if ($filters['state'] !== '')   $parts[] = MilestoneController::STATES[$filters['state']] ?? $filters['state'];
        $done = count(array_filter($milestones, fn($m) => $m->isDone()));
        $late = count(array_filter($milestones, fn($m) => $m->isLate()));
        $this->report([
            'title'   => 'Project milestones',
            'section' => 'Back office  ·  Win Projects',
            'meta'    => $this->meta($exportedBy, count($rows), 'milestone', $parts, MilestoneController::SORTS[$filters['sort']][0] ?? ''),
            'cards'   => [['Milestones', (string) count($milestones)], ['Done', (string) $done],
                          ['To do', (string) (count($milestones) - $done - $late)], ['Late', (string) $late]],
            'cols'    => [['#', 30], ['Milestone', 260], ['Project', 235], ['Governorate', 90], ['Due date', 85], ['State', 70]],
            'rows'    => $rows,
            'empty'   => 'No milestone matches these filters.',
            'footer'  => 'Win Wselna?  ·  Win Projects milestones report',
            'file'    => 'winwselna-milestones-' . date('Y-m-d') . '.pdf',
        ]);
    }

    /** Public sheet of ONE project: key figures, description and its milestones. @param MilestoneModel[] $milestones */
    public function projectSheet(ProjectModel $p, array $milestones): void
    {
        $rows = [];
        foreach ($milestones as $i => $m) {
            [$state, $color] = $m->isDone() ? ['Done', self::TEAL] : ($m->isLate() ? ['Late', self::RED] : ['To do', self::AMBER]);
            $rows[] = ['cells' => [(string) ($i + 1), $m->getTitle(), $this->d($m->getDueDate()), $state],
                       'colors' => [0 => self::GRAY, 3 => $color], 'bold' => [1, 3]];
        }
        $this->report([
            'title'   => $p->getTitle(),
            'section' => 'Win Projects  ·  Project sheet',
            'meta'    => $p->getGovernorate() . '  ·  Project #' . $p->getId() . '  ·  Sheet generated on ' . date('d M Y \a\t H:i'),
            'cards'   => [['Status', $p->getStatusLabel() . ($p->isLate() ? ' (late)' : '')], ['Progress', $p->getProgress() . ' %'],
                          ['Budget', $this->tnd($p->getBudget()) . ' TND'], ['Start  ->  planned end', ($p->getStartDate() ? date('d/m/Y', strtotime($p->getStartDate())) : '-') . '  ->  ' . ($p->getPlannedEnd() ? date('d/m/Y', strtotime($p->getPlannedEnd())) : '-')]],
            'text'    => $p->getDescription(),
            'heading' => 'Milestones  (' . $p->getMilestonesDone() . ' / ' . $p->getMilestonesTotal() . ' done)',
            'cols'    => [['#', 30], ['Milestone', 520], ['Due date', 120], ['State', 100]],
            'rows'    => $rows,
            'empty'   => 'No milestone planned yet for this project.',
            'footer'  => 'Win Wselna?  ·  Public information  ·  ' . (($_SERVER['HTTPS'] ?? '') === 'on' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('project', ['id' => $p->getId()]),
            'file'    => 'winwselna-project-' . $p->getId() . '.pdf',
        ]);
    }

    /**
     * Win Projects AI: the report written by the AI (Groq) for one project, with the delay prediction of our model.
     * Text blocks: "## title", "- bullet", paragraphs; long reports continue on the next pages.
     */
    public function projectAiReport(ProjectModel $p, ProjectAiTextModel $t, ?array $prediction, string $langLabel): void
    {
        $W = self::W - 2 * self::M;
        $bottom = 56;
        $risk = isset($prediction['risk'])
            ? [round($prediction['risk'] * 100) . ' %  (' . $prediction['level'] . ')', $prediction['level'] === 'high' ? self::RED : ($prediction['level'] === 'medium' ? self::AMBER : self::TEAL)]
            : ['not available', self::GRAY];
        $estEnd = isset($prediction['estimated_end']) && $prediction['estimated_end']
            ? date('d/m/Y', strtotime($prediction['estimated_end'])) . ($prediction['delay_days'] > 0 ? '  (+' . $prediction['delay_days'] . ' d)' : '')
            : ($p->getPlannedEnd() ? date('d/m/Y', strtotime($p->getPlannedEnd())) : '-');

        $pages = [];
        $newPage = function () use (&$pages) {
            if ($this->cur !== '') {
                $pages[] = $this->cur;
            }
            $this->cur = '';
            $this->brandHeader('Win Projects  ·  AI project report');
            return self::H - 84;
        };
        $y = $newPage();
        // title block + 4 key figures
        $this->text(self::M, self::H - 98, $this->fit($p->getTitle(), 18, true, $W), 18, true, self::NAVY);
        $this->text(self::M, self::H - 116, $this->fit('AI report in ' . $langLabel . '  ·  written by ' . $t->getModel() . ' on '
            . date('d M Y \a\t H:i', strtotime($t->getCreatedAt())) . '  ·  ' . $p->getGovernorate() . '  ·  Project #' . $p->getId(), 9, false, $W), 9, false, self::GRAY);
        $cards = [['Status', $p->getStatusLabel(), self::NAVY], ['Progress', $p->getProgress() . ' %', self::NAVY],
                  ['AI risk of delay', $risk[0], $risk[1]], ['Estimated end (AI)', $estEnd, self::NAVY]];
        $cy = self::H - 130; $gap = 10; $cw = ($W - 3 * $gap) / 4;
        foreach ($cards as $k => [$label, $value, $color]) {
            $x = self::M + $k * ($cw + $gap);
            $this->rect($x, $cy - 38, $cw, 38, self::SAND);
            $this->rect($x, $cy - 38, 3, 38, self::TEAL);
            $this->text($x + 12, $cy - 14, strtoupper($label), 7, true, self::GRAY);
            $this->text($x + 12, $cy - 30, $this->fit($value, 12, true, $cw - 20), 12, true, $color);
        }
        $y = $cy - 62;

        // body
        foreach (preg_split('/\R/u', $t->getContent()) as $raw) {
            $raw = trim($raw);
            if ($raw === '') {
                $y -= 4;
                continue;
            }
            if (preg_match('/^#{1,3}\s*(.+)$/u', $raw, $m)) {
                [$txt, $size, $bold, $color, $indent, $before] = [$m[1], 12, true, self::NAVY, 0, 10];
            } elseif (preg_match('/^[-•*]\s+(.+)$/u', $raw, $m)) {
                [$txt, $size, $bold, $color, $indent, $before] = [$m[1], 9.5, false, self::INK, 14, 2];
            } else {
                [$txt, $size, $bold, $color, $indent, $before] = [$raw, 9.5, false, self::INK, 0, 3];
            }
            $y -= $before;
            foreach ($this->wrap($txt, $size, $bold, $W - $indent, 200) as $i => $line) {
                if ($y - $size * 1.45 < $bottom) {
                    $y = $newPage();
                }
                $y -= $size * 1.45;
                if ($indent && $i === 0) {
                    $this->text(self::M + 3, $y, '•', $size, true, self::TEAL);
                }
                $this->text(self::M + $indent, $y, $line, $size, $bold, $color);
            }
        }
        $pages[] = $this->cur;

        // footer with "Page x / y" once the number of pages is known
        $total = count($pages);
        foreach ($pages as $i => $stream) {
            $this->cur = $stream;
            $this->line(self::M, 38, self::W - self::M, 38, self::LINE);
            $this->text(self::M, 24, 'Win Wselna?  ·  Written by an AI from the project data and our delay-prediction model: check it before any official use', 8, false, self::GRAY);
            $label = 'Page ' . ($i + 1) . ' / ' . $total;
            $this->text(self::W - self::M - $this->width($label, 8, false), 24, $label, 8, false, self::GRAY);
            $this->pages[] = $this->cur;
        }
        $this->output('winwselna-project-' . $p->getId() . '-ai-report-' . $t->getLang() . '.pdf', 'Win Wselna - AI report - ' . $p->getTitle());
    }

    /** "Exported on … by …  ·  N items  ·  Filters: …  ·  Sort: …" */
    private function meta(string $by, int $n, string $noun, array $filters, string $sort): string
    {
        return 'Exported on ' . date('d M Y \a\t H:i') . ' by ' . $by . '  ·  ' . $n . ' ' . $noun . ($n === 1 ? '' : 's')
             . '  ·  Filters: ' . ($filters ? implode(', ', $filters) : 'none') . ($sort !== '' ? '  ·  Sort: ' . $sort : '');
    }

    // ==============================================================
    // GENERIC REPORT ENGINE
    // ==============================================================
    /**
     * $o: title, section (top right), meta (grey line), cards (optional [[label, value], …] max 4),
     *     text (optional paragraph), heading (optional title above the table),
     *     cols [[title, width], …] (total 770), rows [['cells' => [...], 'colors' => [i => rgb], 'bold' => [i, …]]],
     *     empty, footer, file
     */
    public function report(array $o): void
    {
        $tableW = self::W - 2 * self::M;
        $rowH = 20; $headH = 22; $bottom = 52;

        // ---- height of the first page's top block (title, meta, cards, text, heading) ----
        $y = self::H - 98;                      // title baseline
        $y -= 18;                               // meta
        $cardsY = null; $textLines = []; $textY = null; $headingY = null;
        if (!empty($o['cards'])) {
            $y -= 14; $cardsY = $y; $y -= 44;
        }
        if (!empty($o['text'])) {
            $textLines = $this->wrap((string) $o['text'], 9.5, false, $tableW, 6);
            $y -= 8; $textY = $y; $y -= 13 * count($textLines);
        }
        if (!empty($o['heading'])) {
            $y -= 14; $headingY = $y; $y -= 8;
        }
        $firstTop = $y - 10;
        $otherTop = self::H - 84;
        $perFirst = max(0, (int) floor(($firstTop - $headH - $bottom) / $rowH));
        $perOther = (int) floor(($otherTop - $headH - $bottom) / $rowH);
        $chunks = [array_slice($o['rows'], 0, $perFirst)];
        for ($i = $perFirst; $i < count($o['rows']); $i += $perOther) {
            $chunks[] = array_slice($o['rows'], $i, $perOther);
        }
        $total = count($chunks);

        foreach ($chunks as $pi => $chunk) {
            $this->cur = '';
            $this->brandHeader($o['section']);
            if ($pi === 0) {
                $this->text(self::M, self::H - 98, $this->fit($o['title'], 18, true, $tableW), 18, true, self::NAVY);
                $this->text(self::M, self::H - 116, $this->fit($o['meta'], 9, false, $tableW), 9, false, self::GRAY);
                if ($cardsY !== null) {
                    $n = count($o['cards']); $gap = 10; $cw = ($tableW - $gap * ($n - 1)) / $n;
                    foreach (array_values($o['cards']) as $k => [$label, $value]) {
                        $x = self::M + $k * ($cw + $gap);
                        $this->rect($x, $cardsY - 38, $cw, 38, self::SAND);
                        $this->rect($x, $cardsY - 38, 3, 38, self::TEAL);
                        $this->text($x + 12, $cardsY - 14, strtoupper($label), 7, true, self::GRAY);
                        $this->text($x + 12, $cardsY - 30, $this->fit($value, 12, true, $cw - 20), 12, true, self::NAVY);
                    }
                }
                foreach ($textLines as $k => $line) {
                    $this->text(self::M, $textY - $k * 13 - 4, $line, 9.5, false, self::INK);
                }
                if ($headingY !== null) {
                    $this->text(self::M, $headingY, $o['heading'], 12, true, self::NAVY);
                }
                $y = $firstTop;
            } else {
                $y = $otherTop;
            }
            // table header
            $this->rect(self::M, $y - $headH, $tableW, $headH, self::NAVY);
            $x = self::M;
            foreach ($o['cols'] as [$title, $w]) {
                $this->text($x + 6, $y - 14.5, strtoupper($title), 8, true, [1, 1, 1]);
                $x += $w;
            }
            $y -= $headH;
            if (!$o['rows']) {
                $this->text(self::M + 6, $y - 16, $o['empty'], 10, false, self::GRAY);
            }
            foreach ($chunk as $i => $row) {
                if ($i % 2 === 1) {
                    $this->rect(self::M, $y - $rowH, $tableW, $rowH, self::SAND);
                }
                $x = self::M;
                foreach ($o['cols'] as $c => [, $w]) {
                    $bold = in_array($c, $row['bold'] ?? [], true);
                    $color = $row['colors'][$c] ?? self::INK;
                    $this->text($x + 6, $y - 13.5, $this->fit((string) ($row['cells'][$c] ?? ''), 8.5, $bold, $w - 10), 8.5, $bold, $color);
                    $x += $w;
                }
                $y -= $rowH;
                $this->line(self::M, $y, self::W - self::M, $y, self::LINE);
            }
            // footer
            $this->line(self::M, 38, self::W - self::M, 38, self::LINE);
            $this->text(self::M, 24, $this->fit($o['footer'], 8, false, $tableW - 80), 8, false, self::GRAY);
            $label = 'Page ' . ($pi + 1) . ' / ' . $total;
            $this->text(self::W - self::M - $this->width($label, 8, false), 24, $label, 8, false, self::GRAY);
            $this->pages[] = $this->cur;
        }
        $this->output($o['file'], 'Win Wselna - ' . $o['title']);
    }

    // ==============================================================
    // WIN NEWS — categories report (admin_categories_pdf)
    // ==============================================================
    /** @param CategoryModel[] $categories */
    public function categoriesReport(array $categories, array $filters, string $exportedBy): void
    {
        $rows = [];
        $articles = $published = 0;
        foreach ($categories as $c) {
            $articles += $c->getArticlesTotal();
            $published += $c->getArticlesPublished();
            $rows[] = ['cells' => [(string) $c->getId(), $c->getName(), $c->getDescription() !== '' ? $c->getDescription() : '-',
                                   (string) $c->getArticlesTotal(), (string) $c->getArticlesPublished(), $this->d($c->getCreatedAt())],
                       'colors' => [0 => self::GRAY, 3 => $c->getArticlesTotal() ? self::INK : self::GRAY], 'bold' => [1]];
        }
        $parts = [];
        if ($filters['q'] !== '')     $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['usage'] !== '') $parts[] = CategoryController::USAGES[$filters['usage']] ?? $filters['usage'];
        $empty = count(array_filter($categories, fn($c) => $c->getArticlesTotal() === 0));
        $this->report([
            'title'   => 'News categories',
            'section' => 'Back office  ·  Win News',
            'meta'    => $this->meta($exportedBy, count($rows), 'category', $parts, CategoryController::SORTS[$filters['sort']][0] ?? ''),
            'cards'   => [['Categories', (string) count($categories)], ['Articles', (string) $articles],
                          ['Published', (string) $published], ['Without article', (string) $empty]],
            'cols'    => [['#', 40], ['Name', 170], ['Description', 330], ['Articles', 70], ['Published', 70], ['Created', 90]],
            'rows'    => $rows,
            'empty'   => 'No category matches these filters.',
            'footer'  => 'Win Wselna?  ·  Win News  ·  Categories report',
            'file'    => 'winwselna-categories-' . date('Y-m-d') . '.pdf',
        ]);
    }

    // ==============================================================
    // WIN NEWS — articles report (admin_articles_pdf)
    // ==============================================================
    /** @param ArticleModel[] $articles */
    public function articlesReport(array $articles, array $filters, array $categoryOptions, array $projectOptions, string $exportedBy): void
    {
        $stateColor = ['DRAFT' => self::GRAY, 'SCHEDULED' => self::AMBER, 'PUBLISHED' => self::TEAL];
        $rows = [];
        $count = ['DRAFT' => 0, 'SCHEDULED' => 0, 'PUBLISHED' => 0];
        foreach ($articles as $a) {
            $state = $a->getState();
            $count[$state]++;
            $rows[] = ['cells' => [(string) $a->getId(), $a->getTitle(), $a->getCategoryName(), $a->getProjectTitle() ?? '-',
                                   $a->getStateLabel(), $a->getPublishedAt() ? date('d M Y H:i', strtotime($a->getPublishedAt())) : '-',
                                   $a->getReadingMinutes() . ' min', $this->d($a->getCreatedAt())],
                       'colors' => [0 => self::GRAY, 4 => $stateColor[$state]], 'bold' => [1, 4]];
        }
        $parts = [];
        if ($filters['q'] !== '') $parts[] = 'search "' . $filters['q'] . '"';
        foreach ($categoryOptions as $c) {
            if ((string) $c['id'] === $filters['category']) $parts[] = 'category "' . $c['name'] . '"';
        }
        if ($filters['state'] !== '') $parts[] = ArticleModel::STATES[$filters['state']] ?? $filters['state'];
        if ($filters['project'] === 'none') $parts[] = 'no project';
        foreach ($projectOptions as $p) {
            if ((string) $p['id'] === $filters['project']) $parts[] = 'project "' . $p['title'] . '"';
        }
        $this->report([
            'title'   => 'News articles',
            'section' => 'Back office  ·  Win News',
            'meta'    => $this->meta($exportedBy, count($rows), 'article', $parts, ArticleController::SORTS[$filters['sort']][0] ?? ''),
            'cards'   => [['Articles', (string) count($articles)], ['Published', (string) $count['PUBLISHED']],
                          ['Scheduled', (string) $count['SCHEDULED']], ['Drafts', (string) $count['DRAFT']]],
            'cols'    => [['#', 34], ['Title', 220], ['Category', 100], ['Project', 140], ['State', 70], ['Published on', 90], ['Reading', 46], ['Created', 70]],
            'rows'    => $rows,
            'empty'   => 'No article matches these filters.',
            'footer'  => 'Win Wselna?  ·  Win News  ·  Articles report',
            'file'    => 'winwselna-articles-' . date('Y-m-d') . '.pdf',
        ]);
    }

    // ==============================================================
    // WIN JOBS — job offers report (admin_job_offers_pdf)
    // ==============================================================
    /** @param JobOfferModel[] $offers */
    public function jobOffersReport(array $offers, array $filters, array $projects, string $exportedBy): void
    {
        $cols = [
            ['#', 34, 'L'], ['Title', 160, 'L'], ['Project', 140, 'L'], ['Governorate', 78, 'L'], ['Contract', 52, 'L'],
            ['Positions', 70, 'L'], ['Salary', 72, 'L'], ['Deadline', 68, 'L'], ['Apps', 40, 'L'], ['State', 56, 'L'],
        ];
        $rows = [];
        foreach ($offers as $o) {
            $open = $o->isOpen();
            $rows[] = [
                'cells' => [(string) $o->getId(), $o->getTitle(), $o->getProjectTitle(), $o->getProjectGovernorate(), $o->getContractType(),
                            $o->getPositions() . ' (' . $o->getAcceptedCount() . ' filled)',
                            $o->getSalary() !== null ? number_format($o->getSalary(), 0, '.', ' ') . ' TND' : '-',
                            date('d M Y', strtotime($o->getDeadline())), (string) $o->getApplicationsCount(), $open ? 'Open' : 'Closed'],
                'colors' => [9 => $open ? self::TEAL : self::GRAY],
            ];
        }
        $parts = [];
        if ($filters['q'] !== '')        $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['contract'] !== '') $parts[] = $filters['contract'];
        if ($filters['project'] !== '') {
            foreach ($projects as $p) {
                if ((string) $p['id'] === $filters['project']) $parts[] = 'project "' . $p['title'] . '"';
            }
        }
        if ($filters['state'] !== '')    $parts[] = $filters['state'];
        $meta = 'Exported on ' . date('d M Y \a\t H:i') . ' by ' . $exportedBy . '  ·  ' . count($rows) . ' offer' . (count($rows) === 1 ? '' : 's')
              . '  ·  Filters: ' . ($parts ? implode(', ', $parts) : 'none')
              . '  ·  Sort: ' . (JobOfferController::SORTS[$filters['sort']][0] ?? 'Newest first');
        $this->tableReport('Job offers', $meta, $cols, $rows, [1, 9], 'No job offer matches these filters.',
            'Win Wselna?  ·  Win Jobs  ·  Job offers report', 'Win Jobs  ·  Job offers', 'winwselna-job-offers-' . date('Y-m-d') . '.pdf');
    }

    // ==============================================================
    // WIN JOBS — applications report (admin_applications_pdf)
    // ==============================================================
    /** @param ApplicationModel[] $applications */
    public function applicationsReport(array $applications, array $filters, array $offerOptions, string $exportedBy): void
    {
        $cols = [
            ['#', 34, 'L'], ['Candidate', 130, 'L'], ['Email', 160, 'L'], ['Phone', 66, 'L'], ['Offer', 140, 'L'],
            ['Project', 108, 'L'], ['Status', 66, 'L'], ['Applied', 66, 'L'],
        ];
        $statusColor = ['SENT' => [0.122, 0.341, 0.722], 'OK' => self::TEAL, 'REFUSED' => self::RED];
        $rows = [];
        foreach ($applications as $a) {
            $rows[] = [
                'cells' => [(string) $a->getId(), $a->getUserFullName(), $a->getUserEmail(), $a->getUserPhone(), $a->getOfferTitle(),
                            $a->getProjectTitle(), $a->getStatusLabel(), date('d M Y', strtotime($a->getAppliedAt()))],
                'colors' => [6 => $statusColor[$a->getStatus()] ?? self::INK],
            ];
        }
        $parts = [];
        if ($filters['q'] !== '') $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['offer_id'] !== '') {
            foreach ($offerOptions as $op) {
                if ((string) $op['id'] === $filters['offer_id']) $parts[] = 'offer "' . $op['title'] . '"';
            }
        }
        if ($filters['status'] !== '') $parts[] = strtolower(ApplicationModel::LABELS[$filters['status']] ?? $filters['status']);
        $meta = 'Exported on ' . date('d M Y \a\t H:i') . ' by ' . $exportedBy . '  ·  ' . count($rows) . ' application' . (count($rows) === 1 ? '' : 's')
              . '  ·  Filters: ' . ($parts ? implode(', ', $parts) : 'none')
              . '  ·  Sort: ' . (ApplicationController::SORTS[$filters['sort']][0] ?? 'Newest first');
        $this->tableReport('Applications', $meta, $cols, $rows, [1, 6], 'No application matches these filters.',
            'Win Wselna?  ·  Win Jobs  ·  Confidential: personal data, for administrators only', 'Win Jobs  ·  Applications',
            'winwselna-applications-' . date('Y-m-d') . '.pdf');
    }

    // ==============================================================
    // WIN SAFE — reclamations report (admin_reclamations_pdf) + responses report (admin_responses_pdf)
    // ==============================================================
    private function safeStatusColor(string $status): array
    {
        return ['SENT' => self::BLUE, 'ONGOING' => self::AMBER, 'DONE' => self::TEAL][$status] ?? self::INK;
    }

    /** @param ReclamationModel[] $reclamations  The PDF shows exactly the filtered / sorted list of the screen. */
    public function reclamationsReport(array $reclamations, array $filters, array $projects, string $exportedBy): void
    {
        $rows = [];
        $count = ['SENT' => 0, 'ONGOING' => 0, 'DONE' => 0];
        $sos = 0;
        foreach ($reclamations as $r) {
            $count[$r->getStatus()] = ($count[$r->getStatus()] ?? 0) + 1;
            if ($r->isUrgent()) $sos++;
            $rows[] = ['cells' => [(string) $r->getId(), $r->getTypeLabel(), $r->getLocation(), $r->getClientName(),
                                   $r->getProjectTitle() !== '' ? $r->getProjectTitle() : '-', $r->getStatusLabel(),
                                   (string) $r->getResponsesCount(), $this->d($r->getCreatedAt())],
                       'colors' => [0 => self::GRAY, 1 => $r->getType() === 'SOS' ? self::RED : self::INK, 5 => $this->safeStatusColor($r->getStatus())],
                       'bold' => [2, 5]];
        }
        $parts = [];
        if ($filters['q'] !== '')      $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['type'] !== '')   $parts[] = ReclamationModel::TYPES[$filters['type']] ?? $filters['type'];
        if ($filters['status'] !== '') $parts[] = ReclamationModel::STATUSES[$filters['status']] ?? $filters['status'];
        if ($filters['project'] === 'none') {
            $parts[] = 'no project';
        } elseif ($filters['project'] !== '') {
            $title = 'project #' . $filters['project'];
            foreach ($projects as $p) {
                if ((string) $p['id'] === $filters['project']) $title = $p['title'];
            }
            $parts[] = $title;
        }
        $n = count($reclamations);
        $this->report([
            'title'   => 'Reclamations',
            'section' => 'Back office  ·  Win Safe',
            'meta'    => $this->meta($exportedBy, $n, 'reclamation', $parts, ReclamationController::SORTS[$filters['sort']][0] ?? ''),
            'cards'   => [['Reclamations', (string) $n], ['Sent  /  in progress', $count['SENT'] . '  /  ' . $count['ONGOING']],
                          ['Done', $count['DONE'] . ($n ? '  (' . round($count['DONE'] * 100 / $n) . ' %)' : '')], ['Open SOS', (string) $sos]],
            'cols'    => [['#', 34], ['Type', 90], ['Location', 190], ['Citizen', 120], ['Project', 130], ['Status', 70], ['Answers', 56], ['Sent', 80]],
            'rows'    => $rows,
            'empty'   => 'No reclamation matches these filters.',
            'footer'  => 'Win Wselna?  ·  Win Safe report  ·  Confidential: personal data, for administrators only',
            'file'    => 'winwselna-reclamations-' . date('Y-m-d') . '.pdf',
        ]);
    }

    /** @param ResponseModel[] $responses */
    public function responsesReport(array $responses, array $filters, string $exportedBy): void
    {
        $rows = [];
        $authors = [];
        $reclamations = [];
        foreach ($responses as $s) {
            $authors[$s->getAgentName()] = true;
            $reclamations[$s->getReclamationId()] = true;
            $rows[] = ['cells' => [(string) $s->getId(), '#' . $s->getReclamationId() . '  ' . $s->getReclamationLocation(), $s->getClientName(),
                                   preg_replace('/\s+/', ' ', $s->getMessage()), $s->getAgentName(),
                                   ReclamationModel::STATUSES[$s->getReclamationStatus()] ?? '', $this->d($s->getCreatedAt())],
                       'colors' => [0 => self::GRAY, 5 => $this->safeStatusColor($s->getReclamationStatus())], 'bold' => [1, 4]];
        }
        $parts = [];
        if ($filters['q'] !== '')           $parts[] = 'search "' . $filters['q'] . '"';
        if ($filters['reclamation'] !== '') $parts[] = 'reclamation #' . $filters['reclamation'];
        if ($filters['status'] !== '')      $parts[] = 'reclamations ' . strtolower(ReclamationModel::STATUSES[$filters['status']] ?? $filters['status']);
        if ($filters['author'] !== '')      $parts[] = 'author #' . $filters['author'];
        $n = count($responses);
        $this->report([
            'title'   => 'Responses to the reclamations',
            'section' => 'Back office  ·  Win Safe',
            'meta'    => $this->meta($exportedBy, $n, 'response', $parts, ResponseController::SORTS[$filters['sort']][0] ?? ''),
            'cards'   => [['Responses', (string) $n], ['Reclamations answered', (string) count($reclamations)],
                          ['Authors', (string) count($authors)], ['Average per reclamation', $reclamations ? (string) round($n / count($reclamations), 1) : '0']],
            'cols'    => [['#', 34], ['Reclamation', 150], ['Citizen', 100], ['Message', 250], ['Author', 100], ['Status', 60], ['Date', 76]],
            'rows'    => $rows,
            'empty'   => 'No response matches these filters.',
            'footer'  => 'Win Wselna?  ·  Win Safe responses report  ·  Confidential, for administrators only',
            'file'    => 'winwselna-responses-' . date('Y-m-d') . '.pdf',
        ]);
    }

    /**
     * Shared table layout of the Win Jobs reports (same look as the users report).
     * $rows = [['cells' => [...], 'colors' => [column => rgb]]], $boldCols = columns written in bold.
     */
    private function tableReport(string $title, string $meta, array $cols, array $rows, array $boldCols, string $empty,
                                 string $footer, string $section, string $filename): void
    {
        $rowH = 20; $headH = 22;
        $firstTop = self::H - 150; $otherTop = self::H - 84; $bottom = 52;
        $perFirst = (int) floor(($firstTop - $headH - $bottom) / $rowH);
        $perOther = (int) floor(($otherTop - $headH - $bottom) / $rowH);
        $chunks = [array_slice($rows, 0, $perFirst)];
        for ($i = $perFirst; $i < count($rows); $i += $perOther) {
            $chunks[] = array_slice($rows, $i, $perOther);
        }
        $total = count($chunks);

        foreach ($chunks as $p => $chunk) {
            $this->cur = '';
            $this->brandHeader('Back office  ·  ' . $section);
            if ($p === 0) {
                $this->text(self::M, self::H - 98, $title, 18, true, self::NAVY);
                $this->text(self::M, self::H - 116, $this->fit($meta, 9, false, self::W - 2 * self::M), 9, false, self::GRAY);
                $y = $firstTop;
            } else {
                $y = $otherTop;
            }
            $x = self::M;
            $this->rect(self::M, $y - $headH, self::W - 2 * self::M, $headH, self::NAVY);
            foreach ($cols as [$head, $w]) {
                $this->text($x + 6, $y - 14.5, strtoupper($head), 8, true, [1, 1, 1]);
                $x += $w;
            }
            $y -= $headH;
            if (!$chunk) {
                $this->text(self::M + 6, $y - 16, $empty, 10, false, self::GRAY);
            }
            foreach ($chunk as $i => $row) {
                if ($i % 2 === 1) {
                    $this->rect(self::M, $y - $rowH, self::W - 2 * self::M, $rowH, self::SAND);
                }
                $x = self::M;
                foreach ($cols as $c => [, $w]) {
                    $bold = in_array($c, $boldCols, true);
                    $color = $row['colors'][$c] ?? ($c === 0 ? self::GRAY : self::INK);
                    $this->text($x + 6, $y - 13.5, $this->fit($row['cells'][$c], 8.5, $bold, $w - 10), 8.5, $bold, $color);
                    $x += $w;
                }
                $y -= $rowH;
                $this->line(self::M, $y, self::W - self::M, $y, self::LINE);
            }
            $this->line(self::M, 38, self::W - self::M, 38, self::LINE);
            $this->text(self::M, 24, $footer, 8, false, self::GRAY);
            $label = 'Page ' . ($p + 1) . ' / ' . $total;
            $this->text(self::W - self::M - $this->width($label, 8, false), 24, $label, 8, false, self::GRAY);
            $this->pages[] = $this->cur;
        }
        $this->output($filename, 'Win Wselna - ' . $title);
    }

    /** Navy band with the name of the site, the same on every page. */
    private function brandHeader(string $section): void
    {
        $this->rect(0, self::H - 60, self::W, 60, self::NAVY);
        $this->rect(0, self::H - 63, self::W / 2, 3, self::RED);
        $this->rect(self::W / 2, self::H - 63, self::W / 2, 3, [0.075, 0.659, 0.620]);
        // one text object: the "?" (red) starts exactly where "WIN WSELNA" (white) ends
        $this->cur .= sprintf("BT /F2 20 Tf %.2F %.2F Td %s (WIN WSELNA) Tj %s (?) Tj ET\n",
            self::M, self::H - 37, $this->rgb([1, 1, 1], 'rg'), $this->rgb(self::RED, 'rg'));
        $this->text(self::M, self::H - 51, 'The state in your pocket', 8.5, false, [0.624, 0.702, 0.784]);
        $this->text(self::W - self::M - $this->width($section, 10, true), self::H - 37, $section, 10, true, [1, 1, 1]);
    }

    // ==============================================================
    // DRAWING PRIMITIVES (PDF operators)
    // ==============================================================
    private function rgb(array $c, string $op): string
    {
        return sprintf('%.3F %.3F %.3F %s', $c[0], $c[1], $c[2], $op);
    }

    private function rect(float $x, float $y, float $w, float $h, array $color): void
    {
        $this->cur .= $this->rgb($color, 'rg') . sprintf(" %.2F %.2F %.2F %.2F re f\n", $x, $y, $w, $h);
    }

    private function line(float $x1, float $y1, float $x2, float $y2, array $color): void
    {
        $this->cur .= $this->rgb($color, 'RG') . sprintf(" 0.6 w %.2F %.2F m %.2F %.2F l S\n", $x1, $y1, $x2, $y2);
    }

    private function text(float $x, float $y, string $txt, float $size, bool $bold, array $color): void
    {
        $this->cur .= sprintf("BT /%s %.1F Tf %s %.2F %.2F Td (%s) Tj ET\n",
            $bold ? 'F2' : 'F1', $size, $this->rgb($color, 'rg'), $x, $y, $this->escape($this->ansi($txt)));
    }

    /** UTF-8 → Windows-1252 (the encoding of the standard PDF fonts); unknown letters become "?" */
    private function ansi(string $s): string
    {
        $s = str_replace(['→', '✔'], ['->', 'v'], $s);   // not in Windows-1252 ("·" and accents are)
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return $out === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $s) : $out;
    }

    private function escape(string $s): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s);
    }

    private function width(string $s, float $size, bool $bold): float
    {
        $w = 0;
        foreach (str_split($this->ansi($s)) as $ch) {
            $o = ord($ch);
            $w += ($o >= 32 && $o <= 126) ? self::HELV[$o - 32] : 556;
        }
        return $w * $size / 1000 * ($bold ? 1.06 : 1);
    }

    /** Cuts the text with "…" so that it fits in $max points. */
    private function fit(string $s, float $size, bool $bold, float $max): string
    {
        if ($this->width($s, $size, $bold) <= $max) {
            return $s;
        }
        while (mb_strlen($s) > 1 && $this->width($s . '…', $size, $bold) > $max) {
            $s = mb_substr($s, 0, -1);
        }
        return rtrim($s) . '…';
    }

    /** Splits a paragraph into lines of at most $max points (at most $maxLines lines, the last one cut with "…"). */
    private function wrap(string $s, float $size, bool $bold, float $max, int $maxLines): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', trim($s)) as $para) {          // /u: never cut inside a UTF-8 letter
            $line = '';
            foreach (preg_split('/\s+/u', trim($para)) as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($this->width($try, $size, $bold) <= $max) {
                    $line = $try;
                } else {
                    if ($line !== '') $lines[] = $line;
                    $line = $this->fit($word, $size, $bold, $max);
                }
            }
            $lines[] = $line;
        }
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lines[$maxLines - 1] = $this->fit($lines[$maxLines - 1] . ' …', $size, $bold, $max);
        }
        return $lines;
    }

    // ==============================================================
    // PDF FILE (objects + cross-reference table)
    // ==============================================================
    private function output(string $filename, string $docTitle = 'Win Wselna - Users'): void
    {
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $first = 5;                                       // 3 and 4 are the fonts
        foreach ($this->pages as $i => $stream) {
            $pageId = $first + $i * 2;
            $kids[] = "$pageId 0 R";
            $objs[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] '
                           . '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ($pageId + 1) . ' 0 R >>';
            $objs[$pageId + 1] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        ksort($objs);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R /Info << /Title (" . $this->escape($this->ansi($docTitle)) . ") /Producer (Win Wselna?) >> >>\n"
              . "startxref\n$xref\n%%EOF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, no-store');
        echo $pdf;
    }
}
