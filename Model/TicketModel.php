<?php
/**
 * Model/TicketModel.php — Win Transport, entity 2: ONE ticket bought by a client (user_id) for a line (line_id).
 * Only private attributes + getters/setters + fromArray() + small helpers. No SQL (that is in the controller).
 */
class TicketModel
{
    public const STATUSES = ['VALID' => 'Valid', 'USED' => 'Used', 'CANCELED' => 'Canceled'];
    public const STATUS_BADGES = ['VALID' => 'b-ok', 'USED' => 'b-gray', 'CANCELED' => 'b-bad'];
    public const MAX_QUANTITY = 10;      // also a CHECK constraint in the database
    public const SALE_WINDOW_DAYS = 60;  // tickets are sold at most 60 days in advance

    // ---- columns of tickets ----
    private int $id = 0;
    private string $qrCode = '';
    private string $travelDate = '';
    private int $quantity = 1;
    private float $totalPrice = 0.0;
    private string $status = 'VALID';
    private int $lineId = 0;
    private int $userId = 0;
    private string $purchasedAt = '';

    // ---- read-only fields filled by the JOINs (transport_lines + users) ----
    private string $lineName = '';
    private string $lineType = '';
    private string $lineStatus = '';
    private string $departure = '';
    private string $arrival = '';
    private string $lineGovernorate = '';
    private float $fare = 0.0;
    private string $userFullName = '';
    private string $userEmail = '';

    public static function fromArray(array $row): self
    {
        $t = new self();
        $t->id = (int) ($row['id'] ?? 0);
        $t->qrCode = (string) ($row['qr_code'] ?? '');
        $t->travelDate = (string) ($row['travel_date'] ?? '');
        $t->quantity = (int) ($row['quantity'] ?? 1);
        $t->totalPrice = (float) ($row['total_price'] ?? 0);
        $t->status = (string) ($row['status'] ?? 'VALID');
        $t->lineId = (int) ($row['line_id'] ?? 0);
        $t->userId = (int) ($row['user_id'] ?? 0);
        $t->purchasedAt = (string) ($row['purchased_at'] ?? '');
        $t->lineName = (string) ($row['line_name'] ?? '');
        $t->lineType = (string) ($row['line_type'] ?? '');
        $t->lineStatus = (string) ($row['line_status'] ?? '');
        $t->departure = (string) ($row['departure'] ?? '');
        $t->arrival = (string) ($row['arrival'] ?? '');
        $t->lineGovernorate = (string) ($row['line_governorate'] ?? '');
        $t->fare = (float) ($row['fare'] ?? 0);
        $t->userFullName = (string) ($row['user_full_name'] ?? '');
        $t->userEmail = (string) ($row['user_email'] ?? '');
        return $t;
    }

    // ---- getters ----
    public function getId(): int { return $this->id; }
    public function getQrCode(): string { return $this->qrCode; }
    public function getTravelDate(): string { return $this->travelDate; }
    public function getQuantity(): int { return $this->quantity; }
    public function getTotalPrice(): float { return $this->totalPrice; }
    public function getStatus(): string { return $this->status; }
    public function getLineId(): int { return $this->lineId; }
    public function getUserId(): int { return $this->userId; }
    public function getPurchasedAt(): string { return $this->purchasedAt; }
    public function getLineName(): string { return $this->lineName; }
    public function getLineType(): string { return $this->lineType; }
    public function getLineStatus(): string { return $this->lineStatus; }
    public function getDeparture(): string { return $this->departure; }
    public function getArrival(): string { return $this->arrival; }
    public function getLineGovernorate(): string { return $this->lineGovernorate; }
    public function getFare(): float { return $this->fare; }
    public function getUserFullName(): string { return $this->userFullName; }
    public function getUserEmail(): string { return $this->userEmail; }

    // ---- setters ----
    public function setId(int $id): void { $this->id = $id; }
    public function setQrCode(string $qrCode): void { $this->qrCode = $qrCode; }
    public function setTravelDate(string $travelDate): void { $this->travelDate = $travelDate; }
    public function setQuantity(int $quantity): void { $this->quantity = $quantity; }
    public function setTotalPrice(float $totalPrice): void { $this->totalPrice = $totalPrice; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function setLineId(int $lineId): void { $this->lineId = $lineId; }
    public function setUserId(int $userId): void { $this->userId = $userId; }

    // ---- helpers / business rules used by the views ----
    public function getStatusLabel(): string { return self::STATUSES[$this->status] ?? $this->status; }
    public function getStatusBadge(): string { return self::STATUS_BADGES[$this->status] ?? 'b-gray'; }
    public function getTotalLabel(): string { return number_format($this->totalPrice, 3, '.', ' '); }

    /** The travel date is already behind us. */
    public function isPast(): bool { return $this->travelDate < date('Y-m-d'); }

    /** The ticket is for today. */
    public function isToday(): bool { return $this->travelDate === date('Y-m-d'); }

    /** A VALID ticket whose travel date has passed without being checked on board. */
    public function isExpired(): bool { return $this->status === 'VALID' && $this->isPast(); }

    /** Business rule: the client can change (date / quantity) or cancel a ticket only while it is VALID and not past. */
    public function isEditable(): bool { return $this->status === 'VALID' && !$this->isPast(); }

    /** Business rule: the client can remove a ticket from his history only once it is canceled. */
    public function isDeletableByClient(): bool { return $this->status === 'CANCELED'; }

    /** Label shown to the user: "Expired" for a VALID ticket whose date has passed. */
    public function getDisplayStatus(): string { return $this->isExpired() ? 'Expired' : $this->getStatusLabel(); }
    public function getDisplayBadge(): string { return $this->isExpired() ? 'b-gray' : $this->getStatusBadge(); }
}
