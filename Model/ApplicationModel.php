<?php
/**
 * Model/ApplicationModel.php
 * Represents ONE application of Win Jobs (table applications): a client (user_id) applies to a job offer
 * (job_offer_id) with a CV (PDF stored in uploads/cvs/) and a motivation.
 * Only private attributes + getters/setters + fromArray(). No SQL here (that belongs to ApplicationController).
 */
class ApplicationModel
{
    // ------------------------------------------------------------
    // ATTRIBUTES (columns of applications)
    // ------------------------------------------------------------
    private int $id = 0;
    private string $cvUrl = '';               // random file name in uploads/cvs/ (never the original name)
    private string $motivation = '';
    private string $status = 'SENT';          // SENT | OK | REFUSED
    private int $jobOfferId = 0;
    private int $userId = 0;
    private string $appliedAt = '';

    // ------------------------------------------------------------
    // READ-ONLY FIELDS filled by the joins of the controller
    // ------------------------------------------------------------
    private string $offerTitle = '';
    private string $offerDeadline = '';
    private string $projectTitle = '';
    private string $userFullName = '';
    private string $userEmail = '';
    private string $userPhone = '';
    private ?string $userImage = null;

    public const STATUSES = ['SENT', 'OK', 'REFUSED'];
    public const LABELS = ['SENT' => 'Sent', 'OK' => 'Accepted', 'REFUSED' => 'Refused'];
    public const BADGES = ['SENT' => 'b-info', 'OK' => 'b-ok', 'REFUSED' => 'b-bad'];

    public function __construct()
    {
    }

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getId(): int { return $this->id; }
    public function getCvUrl(): string { return $this->cvUrl; }
    public function getMotivation(): string { return $this->motivation; }
    public function getStatus(): string { return $this->status; }
    public function getStatusLabel(): string { return self::LABELS[$this->status] ?? $this->status; }
    public function getStatusBadge(): string { return self::BADGES[$this->status] ?? 'b-gray'; }
    public function getJobOfferId(): int { return $this->jobOfferId; }
    public function getUserId(): int { return $this->userId; }
    public function getAppliedAt(): string { return $this->appliedAt; }
    public function getOfferTitle(): string { return $this->offerTitle; }
    public function getOfferDeadline(): string { return $this->offerDeadline; }
    public function getProjectTitle(): string { return $this->projectTitle; }
    public function getUserFullName(): string { return $this->userFullName; }
    public function getUserEmail(): string { return $this->userEmail; }
    public function getUserPhone(): string { return $this->userPhone; }
    public function getUserImage(): ?string { return $this->userImage; }

    /** Initials of the candidate for the avatar, e.g. "Ahmed Ben Salah" → "AB" */
    public function getUserInitials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->userFullName)) ?: [];
        $ini = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            $ini .= mb_strtoupper(mb_substr($p, 0, 1));
        }
        return $ini !== '' ? $ini : '?';
    }

    /** The client can still change or cancel the application only while it is SENT. */
    public function isEditable(): bool
    {
        return $this->status === 'SENT';
    }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setId(int $id): void { $this->id = $id; }
    public function setCvUrl(string $cvUrl): void { $this->cvUrl = $cvUrl; }
    public function setMotivation(?string $motivation): void { $this->motivation = (string) $motivation; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function setJobOfferId(int $jobOfferId): void { $this->jobOfferId = $jobOfferId; }
    public function setUserId(int $userId): void { $this->userId = $userId; }
    public function setAppliedAt(string $appliedAt): void { $this->appliedAt = $appliedAt; }
    public function setOfferTitle(string $v): void { $this->offerTitle = $v; }
    public function setOfferDeadline(string $v): void { $this->offerDeadline = $v; }
    public function setProjectTitle(string $v): void { $this->projectTitle = $v; }
    public function setUserFullName(string $v): void { $this->userFullName = $v; }
    public function setUserEmail(string $v): void { $this->userEmail = $v; }
    public function setUserPhone(string $v): void { $this->userPhone = $v; }
    public function setUserImage(?string $v): void { $this->userImage = ($v === '' ? null : $v); }

    // ------------------------------------------------------------
    // CONVERT ARRAY (SQL row) TO OBJECT
    // ------------------------------------------------------------
    public static function fromArray(array $row): self
    {
        $a = new self();
        $a->setId((int) ($row['id'] ?? 0));
        $a->setCvUrl((string) ($row['cv_url'] ?? ''));
        $a->setMotivation(isset($row['motivation']) ? (string) $row['motivation'] : '');
        $a->setStatus((string) ($row['status'] ?? 'SENT'));
        $a->setJobOfferId((int) ($row['job_offer_id'] ?? 0));
        $a->setUserId((int) ($row['user_id'] ?? 0));
        $a->setAppliedAt((string) ($row['applied_at'] ?? ''));
        $a->setOfferTitle((string) ($row['offer_title'] ?? ''));
        $a->setOfferDeadline((string) ($row['offer_deadline'] ?? ''));
        $a->setProjectTitle((string) ($row['project_title'] ?? ''));
        $a->setUserFullName((string) ($row['user_full_name'] ?? ''));
        $a->setUserEmail((string) ($row['user_email'] ?? ''));
        $a->setUserPhone((string) ($row['user_phone'] ?? ''));
        $a->setUserImage(isset($row['user_image']) ? (string) $row['user_image'] : null);
        return $a;
    }
}
