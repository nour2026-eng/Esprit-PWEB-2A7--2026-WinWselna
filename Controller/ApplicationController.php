<?php
/**
 * Controller/ApplicationController.php — Win Jobs, entity 2: applications.
 *  - client (CLIENT): apply with a CV (PDF) + motivation, update / cancel his OWN application while it is SENT
 *  - admin  (ADMIN) : list / filter, accept / refuse / set back to sent, delete
 *  - streamCv()     : sends a CV only to its owner or to an admin (uploads/cvs/ is blocked by .htaccess)
 *
 * CV rules: PDF only (extension .pdf + content starting with %PDF- + finfo MIME application/pdf), 2 MB max,
 * stored under a random name chosen by the server (never the original name). Every delete removes the file too.
 */
require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/../Model/ApplicationModel.php';
require_once __DIR__ . '/JobOfferController.php';
require_once __DIR__ . '/MailController.php';

class ApplicationController extends AuthController
{
    public const CV_DIR = __DIR__ . '/../uploads/cvs';        // outside View/: never served directly
    public const CV_MAX_BYTES = 2 * 1024 * 1024;              // 2 MB
    public const MOTIVATION_MIN = 20;
    public const MOTIVATION_MAX = 2000;

    private const CV_ERROR = 'Your CV must be a PDF of 2 MB maximum.';
    private const CLOSED_ERROR = 'Applications are closed for this offer.';
    private const LOCKED_ERROR = 'You can no longer change this application.';

    /** Back-office sorts: key in the URL => [label, SQL ORDER BY] (whitelist) */
    public const SORTS = [
        'newest' => ['Newest first', 'a.applied_at DESC, a.id DESC'],
        'oldest' => ['Oldest first', 'a.applied_at ASC, a.id ASC'],
        'name'   => ['Candidate A → Z', 'u.full_name ASC, a.id ASC'],
    ];

    /** SELECT shared by every list: application + offer + project + candidate */
    private const BASE_SQL = 'SELECT a.*, j.title AS offer_title, j.deadline AS offer_deadline, p.title AS project_title,
            u.full_name AS user_full_name, u.email AS user_email, u.phone AS user_phone, u.image AS user_image
        FROM applications a
        JOIN job_offers j ON j.id = a.job_offer_id
        JOIN projects p ON p.id = j.project_id
        JOIN users u ON u.id = a.user_id';

    // ==============================================================
    // READ
    // ==============================================================
    /** Back-office filters: q (name / email), offer_id, status, sort */
    public static function readFilters(array $get): array
    {
        $f = [
            'q'        => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'offer_id' => (string) ($get['offer_id'] ?? ''),
            'status'   => (string) ($get['status'] ?? ''),
            'sort'     => (string) ($get['sort'] ?? 'newest'),
        ];
        if (!ctype_digit($f['offer_id']) || (int) $f['offer_id'] <= 0) $f['offer_id'] = '';
        if (!in_array($f['status'], ApplicationModel::STATUSES, true)) $f['status'] = '';
        if (!isset(self::SORTS[$f['sort']])) $f['sort'] = 'newest';
        return $f;
    }

    /** @return ApplicationModel[] */
    public function getForAdmin(array $f): array
    {
        $sql = self::BASE_SQL . ' WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (u.full_name LIKE :q1 OR u.email LIKE :q2)';
            $params['q1'] = $params['q2'] = '%' . $f['q'] . '%';
        }
        if ($f['offer_id'] !== '') {
            $sql .= ' AND a.job_offer_id = :offer';
            $params['offer'] = (int) $f['offer_id'];
        }
        if ($f['status'] !== '') {
            $sql .= ' AND a.status = :status';
            $params['status'] = $f['status'];
        }
        $sql .= ' ORDER BY ' . self::SORTS[$f['sort']][1];
        return $this->fetchApplications($sql, $params);
    }

    /** @return ApplicationModel[] the applications of one client ("My space") */
    public function getForUser(int $userId): array
    {
        return $this->fetchApplications(self::BASE_SQL . ' WHERE a.user_id = :u ORDER BY a.applied_at DESC, a.id DESC', ['u' => $userId]);
    }

    /** The application of a client to one offer (null = not applied yet). */
    public function getForUserAndOffer(int $userId, int $offerId): ?ApplicationModel
    {
        $rows = $this->fetchApplications(self::BASE_SQL . ' WHERE a.user_id = :u AND a.job_offer_id = :o LIMIT 1', ['u' => $userId, 'o' => $offerId]);
        return $rows[0] ?? null;
    }

    public function getById(int $id): ?ApplicationModel
    {
        $rows = $this->fetchApplications(self::BASE_SQL . ' WHERE a.id = :id LIMIT 1', ['id' => $id]);
        return $rows[0] ?? null;
    }

    /** Counters of the back-office summary chips (all offers or one offer). */
    public function getCounts(?int $offerId = null): array
    {
        $sql = 'SELECT status, COUNT(*) AS n FROM applications' . ($offerId ? ' WHERE job_offer_id = :o' : '') . ' GROUP BY status';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($offerId ? ['o' => $offerId] : []);
        $out = ['ALL' => 0, 'SENT' => 0, 'OK' => 0, 'REFUSED' => 0];
        foreach ($stmt->fetchAll() as $r) {
            if (isset($out[$r['status']])) {
                $out[$r['status']] = (int) $r['n'];
                $out['ALL'] += (int) $r['n'];
            }
        }
        return $out;
    }

    /** @return ApplicationModel[] */
    private function fetchApplications(string $sql, array $params): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $row) => ApplicationModel::fromArray($row), $stmt->fetchAll());
    }

    // ==============================================================
    // CV FILE: checks, save, delete, stream
    // ==============================================================
    /** @return array [error message or '', PDF bytes or null when no file was sent] */
    private function checkCv(array $files, bool $required): array
    {
        $f = $files['cv'] ?? null;
        if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [$required ? self::CV_ERROR : '', null];
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name']) || (int) $f['size'] > self::CV_MAX_BYTES || (int) $f['size'] <= 0) {
            return [self::CV_ERROR, null];
        }
        if (strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'pdf') {
            return [self::CV_ERROR, null];
        }
        $bytes = (string) file_get_contents((string) $f['tmp_name']);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (strncmp($bytes, '%PDF-', 5) !== 0 || $mime !== 'application/pdf' || strlen($bytes) > self::CV_MAX_BYTES) {
            return [self::CV_ERROR, null];
        }
        return ['', $bytes];
    }

    /** Saves the PDF under a random name; returns the name, or '' on failure. */
    private function saveCv(int $userId, string $bytes): string
    {
        if (!is_dir(self::CV_DIR) && !mkdir(self::CV_DIR, 0755, true)) {
            return '';
        }
        $name = 'cv' . $userId . '_' . bin2hex(random_bytes(12)) . '.pdf';
        return file_put_contents(self::CV_DIR . '/' . $name, $bytes) === false ? '' : $name;
    }

    /** Deletes a stored CV (basename(): never leaves uploads/cvs/). */
    public static function removeCvFile(?string $name): void
    {
        if (!$name) {
            return;
        }
        $path = self::CV_DIR . '/' . basename($name);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /** Sends the CV of application $id to its owner or to an admin, 404 for anybody else. */
    public function streamCv(int $id): void
    {
        $app = $this->getById($id);
        $allowed = $app && ((int) ($_SESSION['user_id'] ?? 0) === $app->getUserId() || self::currentRole() === 'ADMIN');
        $path = $app ? self::CV_DIR . '/' . basename($app->getCvUrl()) : '';
        if (!$allowed || $path === '' || !is_file($path)) {
            http_response_code(404);
            require __DIR__ . '/../View/errors/404.php';
            exit;
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="cv.pdf"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    // ==============================================================
    // VALIDATION shared by apply / update
    // ==============================================================
    private function validateMotivation(array $post): array
    {
        $m = trim((string) ($post['motivation'] ?? ''));
        $len = mb_strlen($m);
        return [$len < self::MOTIVATION_MIN || $len > self::MOTIVATION_MAX ? 'Motivation: 20 to 2000 characters.' : '', $m];
    }

    /** Only an active CLIENT account can apply / change an application. */
    private function canApply(UserModel $u): bool
    {
        return $u->getRole() === 'CLIENT' && !$u->isBanned();
    }

    // ==============================================================
    // CREATE — apply (CLIENT)
    // ==============================================================
    public function apply(UserModel $u, int $offerId, array $post, array $files): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        if (!$this->canApply($u)) {
            return ['form' => 'Only citizen accounts can apply.'];
        }
        $offer = (new JobOfferController())->getOffer($offerId);
        if (!$offer || !$offer->isOpen()) {
            return ['form' => self::CLOSED_ERROR];
        }
        if ($this->getForUserAndOffer($u->getId(), $offerId)) {
            return ['form' => 'You have already applied to this offer.'];
        }
        $errors = [];
        [$mErr, $motivation] = $this->validateMotivation($post);
        if ($mErr !== '') {
            $errors['motivation'] = $mErr;
        }
        [$cvErr, $bytes] = $this->checkCv($files, true);
        if ($cvErr !== '') {
            $errors['cv'] = $cvErr;
        }
        if ($errors) {
            return $errors;
        }
        $name = $this->saveCv($u->getId(), (string) $bytes);
        if ($name === '') {
            return ['cv' => 'Your CV could not be saved, please try again.'];
        }
        try {
            $stmt = $this->db->prepare("INSERT INTO applications (cv_url, motivation, status, job_offer_id, user_id)
                                        VALUES (:cv, :m, 'SENT', :o, :u)");
            $stmt->execute(['cv' => $name, 'm' => $motivation, 'o' => $offerId, 'u' => $u->getId()]);
        } catch (PDOException $e) {
            self::removeCvFile($name);
            if ($e->getCode() === '23000') {                  // UNIQUE (job_offer_id, user_id): double submit
                return ['form' => 'You have already applied to this offer.'];
            }
            throw $e;
        }
        return [];
    }

    /** Own application of $u that can still be changed, or an error message. */
    private function ownEditable(UserModel $u, int $id): array
    {
        $app = $this->getById($id);
        if (!$app || $app->getUserId() !== $u->getId() || !$this->canApply($u) || !$app->isEditable()) {
            return [null, self::LOCKED_ERROR];
        }
        return [$app, ''];
    }

    // ==============================================================
    // UPDATE — own application while SENT (motivation + optional new CV)
    // ==============================================================
    public function updateOwn(UserModel $u, int $id, array $post, array $files): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$app, $err] = $this->ownEditable($u, $id);
        if (!$app) {
            return ['form' => $err];
        }
        $errors = [];
        [$mErr, $motivation] = $this->validateMotivation($post);
        if ($mErr !== '') {
            $errors['motivation'] = $mErr;
        }
        [$cvErr, $bytes] = $this->checkCv($files, false);
        if ($cvErr !== '') {
            $errors['cv'] = $cvErr;
        }
        if ($errors) {
            return $errors;
        }
        $name = $app->getCvUrl();
        if ($bytes !== null) {
            $name = $this->saveCv($u->getId(), $bytes);
            if ($name === '') {
                return ['cv' => 'Your CV could not be saved, please try again.'];
            }
        }
        // status in the WHERE: an admin decision taken in the meantime wins
        $stmt = $this->db->prepare("UPDATE applications SET motivation = :m, cv_url = :cv WHERE id = :id AND user_id = :u AND status = 'SENT'");
        $stmt->execute(['m' => $motivation, 'cv' => $name, 'id' => $id, 'u' => $u->getId()]);
        if ($stmt->rowCount() === 0 && $bytes === null && $motivation === $app->getMotivation()) {
            return [];                                         // nothing changed
        }
        if ($stmt->rowCount() === 0) {
            if ($name !== $app->getCvUrl()) {
                self::removeCvFile($name);
            }
            return ['form' => self::LOCKED_ERROR];
        }
        if ($name !== $app->getCvUrl()) {
            self::removeCvFile($app->getCvUrl());
        }
        return [];
    }

    // ==============================================================
    // DELETE — client cancels his own application while SENT
    // ==============================================================
    public function cancelOwn(UserModel $u, int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$app, $err] = $this->ownEditable($u, $id);
        if (!$app) {
            return ['form' => $err];
        }
        $stmt = $this->db->prepare("DELETE FROM applications WHERE id = :id AND user_id = :u AND status = 'SENT'");
        $stmt->execute(['id' => $id, 'u' => $u->getId()]);
        if ($stmt->rowCount() === 0) {
            return ['form' => self::LOCKED_ERROR];
        }
        self::removeCvFile($app->getCvUrl());
        return [];
    }

    // ==============================================================
    // ADMIN — change the status (SENT → OK | REFUSED, OK | REFUSED → SENT)
    // ==============================================================
    public function setStatus(int $id, string $status, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        if (!in_array($status, ApplicationModel::STATUSES, true)) {
            return ['form' => 'Invalid status.'];
        }
        $app = $this->getById($id);
        if (!$app) {
            return ['form' => 'This application no longer exists.'];
        }
        $current = $app->getStatus();
        $allowed = $current === 'SENT' ? in_array($status, ['OK', 'REFUSED'], true) : $status === 'SENT';
        if (!$allowed) {
            return ['form' => 'This status change is not allowed.'];
        }
        if ($status === 'OK') {
            $offer = (new JobOfferController())->getOffer($app->getJobOfferId());
            if (!$offer || $offer->getAcceptedCount() >= $offer->getPositions()) {
                return ['form' => 'All positions of this offer are already filled.'];
            }
        }
        $stmt = $this->db->prepare('UPDATE applications SET status = :s WHERE id = :id AND status = :cur');
        $stmt->execute(['s' => $status, 'id' => $id, 'cur' => $current]);
        // decision taken (accepted / refused): the candidate is told automatically by email
        $this->mailResult = ($stmt->rowCount() > 0 && in_array($status, ['OK', 'REFUSED'], true))
            ? $this->notifyDecision($app, $status) : '';
        return [];
    }

    // ==============================================================
    // EMAIL to the candidate after the decision (same Gmail sender as the password reset)
    // ==============================================================
    /** '' = no email for this change · 'sent' · 'failed' · 'off' (Gmail not configured in Config/secrets.php) */
    private string $mailResult = '';

    public function getMailResult(): string
    {
        return $this->mailResult;
    }

    /** Builds [subject, html, text] of the "accepted" / "refused" email. */
    public static function renderDecisionEmail(ApplicationModel $app, ?JobOfferModel $offer, string $status): array
    {
        $firstName = explode(' ', trim($app->getUserFullName()))[0] ?: $app->getUserFullName();
        $offerTitle = $app->getOfferTitle();
        $projectTitle = $app->getProjectTitle();
        $governorate = $offer ? $offer->getProjectGovernorate() : '';
        $contract = $offer ? $offer->getContractType() : '';
        $salary = $offer ? $offer->getSalary() : null;
        $appliedAt = date('d M Y', strtotime($app->getAppliedAt()));
        $offerUrl = absoluteUrl('job', ['id' => $app->getJobOfferId()]);
        $spaceUrl = absoluteUrl('account') . '#t-activity';
        $jobsUrl = absoluteUrl('jobs');
        $accepted = $status === 'OK';
        ob_start();
        require dirname(__DIR__) . '/View/emails/' . ($accepted ? 'application-accepted.php' : 'application-refused.php');
        $html = (string) ob_get_clean();
        if ($accepted) {
            $subject = 'Congratulations! Your application for "' . $offerTitle . '" has been accepted';
            $text = "Hello $firstName,\n\nGood news: your application sent on $appliedAt has been ACCEPTED for the job \"$offerTitle\" "
                  . "($projectTitle" . ($governorate !== '' ? ", $governorate" : '') . ($contract !== '' ? ", $contract" : '') . ").\n\n"
                  . "The team in charge of the project will contact you soon to agree on your start date.\n"
                  . "Follow your applications in My space: $spaceUrl\n\n"
                  . "Win Wselna? never asks for money or bank details to confirm a job.\n\n— The Win Wselna? team · contact@winwselna.tn";
        } else {
            $subject = 'About your application for "' . $offerTitle . '"';
            $text = "Hello $firstName,\n\nThank you for your application sent on $appliedAt for the job \"$offerTitle\" ($projectTitle).\n"
                  . "We are sorry: it was not selected for this offer. Many people applied and the positions are limited.\n\n"
                  . "New jobs are published regularly, we encourage you to apply again: $jobsUrl\n\n— The Win Wselna? team · contact@winwselna.tn";
        }
        return [$subject, $html, $text];
    }

    private function notifyDecision(ApplicationModel $app, string $status): string
    {
        if (!MailController::isConfigured()) {
            return 'off';
        }
        $offer = (new JobOfferController())->getOffer($app->getJobOfferId());
        [$subject, $html, $text] = self::renderDecisionEmail($app, $offer, $status);
        $mailer = new MailController();
        if ($mailer->send($app->getUserEmail(), $app->getUserFullName(), $subject, $html, $text)) {
            return 'sent';
        }
        error_log('[Win Wselna] application decision mail failed (application #' . $app->getId() . '): ' . $mailer->getLastError());
        return 'failed';
    }

    // ==============================================================
    // ADMIN — delete an application (and its CV file)
    // ==============================================================
    public function delete(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $app = $this->getById($id);
        if (!$app) {
            return ['form' => 'This application no longer exists.'];
        }
        $this->db->prepare('DELETE FROM applications WHERE id = :id')->execute(['id' => $id]);
        self::removeCvFile($app->getCvUrl());
        return [];
    }
}
