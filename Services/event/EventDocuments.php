<?php
/**
 * Services/event/EventDocuments.php — the PDF documents of Win Event:
 *   ticket()      → the TICKET of a registration, with its QR code (scanned at the entrance by the admin)
 *   certificate() → the CERTIFICATE of participation (only for a citizen whose attendance was confirmed)
 * Both are built with Services/event/PdfDocument.php (no library).
 */
require_once __DIR__ . '/PdfDocument.php';
require_once __DIR__ . '/../../Models/event/ParticipationModel.php';

class EventDocuments
{
    private const NAVY = '#0B2545';
    private const ORANGE = '#E4572E';
    private const TEAL = '#13A89E';
    private const MUTED = '#6B7A8C';
    private const SAND = '#F4F1EA';

    /** What the QR code of a ticket contains: the check-in link of the back office (any phone camera opens it). */
    public static function ticketUrl(ParticipationModel $p): string
    {
        return absoluteUrl('admin_checkin', ['code' => $p->getTicketCode()]);
    }

    /** "3F9A-21C0-…" easier to read / type than 24 characters in a row. */
    public static function prettyCode(string $code): string
    {
        return strtoupper(implode('-', str_split($code, 4)));
    }

    public static function ticket(ParticipationModel $p): PdfDocument
    {
        $pdf = new PdfDocument('Ticket - ' . $p->getEventTitle());
        $ts = strtotime($p->getEventDate());

        // header band
        $pdf->rect(0, 0, $pdf->width, 112, self::NAVY);
        $pdf->text(48, 46, strtoupper(APP_NAME) . '  ·  WIN EVENT', 10, '#9FB3C8', true);
        $pdf->text(48, 84, 'Event ticket', 30, '#FFFFFF', true);
        $pdf->rect($pdf->width - 150, 40, 102, 30, self::ORANGE);
        $pdf->text($pdf->width - 99, 60, 'ADMIT ' . $p->getSeats(), 13, '#FFFFFF', true, 'center');

        // ticket card
        $pdf->rect(40, 140, $pdf->width - 80, 360, '#FFFFFF', '#D7DCE3', 1);
        $pdf->rect(40, 140, 8, 360, self::ORANGE);
        $y = $pdf->paragraph(70, 182, 270, $p->getEventTitle(), 19, self::NAVY, true, 1.3);
        $y += 10;
        foreach ([
            ['DATE', date('l d F Y', $ts)],
            ['TIME', date('H:i', $ts)],
            ['PLACE', $p->getEventPlace()],
            ['HOLDER', $p->getUserName()],
        ] as [$label, $value]) {
            $pdf->text(70, $y, $label, 8.5, self::MUTED, true);
            $y = $pdf->paragraph(70, $y + 15, 270, $value, 12, '#1B2B3A', false, 1.35) + 8;
        }
        if ($p->getGuests()) {
            $pdf->text(70, $y, 'GUESTS', 8.5, self::MUTED, true);
            $y = $pdf->paragraph(70, $y + 15, 270, implode(', ', array_map(fn($g) => $g->getFullName(), $p->getGuests())), 12, '#1B2B3A', false, 1.35) + 8;
        }

        // QR code (vector) + code under it
        $pdf->qr(355, 165, 190, self::ticketUrl($p));
        $pdf->text(450, 372, 'TICKET N°', 8.5, self::MUTED, true, 'center');
        $pdf->text(450, 390, self::prettyCode($p->getTicketCode()), 10.5, self::NAVY, true, 'center');
        $pdf->paragraph(365, 418, 170, 'Show this QR code at the entrance: the organiser scans it to confirm your attendance.', 9.5, self::MUTED, false, 1.4, 'center');

        // rules
        $pdf->line(40, 530, $pdf->width - 40, 530, '#D7DCE3', 1);
        $pdf->text(48, 560, 'Good to know', 13, self::NAVY, true);
        $y = 584;
        foreach ([
            'Check-in opens ' . ParticipationModel::CHECKIN_OPENS_HOURS_BEFORE . ' hours before the start. This ticket admits ' . $p->getSeats() . ' person(s): you and your guests come in together.',
            'The ticket is personal: anyone with this QR code could check in instead of you. Do not share it.',
            'You cannot come? Cancel on the website before the start: your places go automatically to the next citizen on the waiting list.',
            'After the event, your certificate of participation can be downloaded from the website once your attendance is confirmed.',
        ] as $rule) {
            $pdf->rect(48, $y - 7, 5, 5, self::TEAL);
            $y = $pdf->paragraph(62, $y, $pdf->width - 120, $rule, 10.5, '#1B2B3A', false, 1.45) + 6;
        }
        $pdf->text($pdf->width / 2, $pdf->height - 40, APP_NAME . ' · generated on ' . date('d/m/Y H:i'), 8.5, self::MUTED, false, 'center');
        return $pdf;
    }

    public static function certificate(ParticipationModel $p, string $eventType = ''): PdfDocument
    {
        $pdf = new PdfDocument('Certificate of participation - ' . $p->getUserName(), true);
        $W = $pdf->width;
        $H = $pdf->height;
        $ts = strtotime($p->getEventDate());

        $pdf->rect(0, 0, $W, $H, self::SAND);
        $pdf->rect(24, 24, $W - 48, $H - 48, '#FFFFFF', self::NAVY, 2.5);
        $pdf->rect(34, 34, $W - 68, $H - 68, '#FFFFFF', '#C9A227', 0.8);
        $pdf->rect($W / 2 - 40, 58, 80, 5, self::ORANGE);

        $pdf->text($W / 2, 96, strtoupper(APP_NAME) . '  ·  WIN EVENT', 10, self::MUTED, true, 'center');
        $pdf->text($W / 2, 140, 'CERTIFICATE OF PARTICIPATION', 30, self::NAVY, true, 'center');
        $pdf->text($W / 2, 188, 'This certifies that', 13, self::MUTED, false, 'center');
        $pdf->text($W / 2, 232, $p->getUserName(), 28, self::ORANGE, true, 'center');
        $pdf->line($W / 2 - 180, 246, $W / 2 + 180, 246, '#D7DCE3', 1);
        $kind = ['CONSULTATION' => 'the public consultation', 'MEETING' => 'the meeting', 'OPENING' => 'the opening'][$eventType] ?? 'the event';
        $pdf->text($W / 2, 280, 'took part in ' . $kind, 13, self::MUTED, false, 'center');
        $y = $pdf->paragraph(120, 312, $W - 240, '« ' . $p->getEventTitle() . ' »', 19, self::NAVY, true, 1.3, 'center');
        $pdf->paragraph(120, $y + 6, $W - 240, 'held on ' . date('l d F Y', $ts) . ' at ' . date('H:i', $ts) . ', ' . $p->getEventPlace() . '.', 13, '#1B2B3A', false, 1.4, 'center');
        if ($p->getCheckedInAt()) {
            $pdf->text($W / 2, 420, 'Attendance confirmed at the entrance on ' . date('d/m/Y \a\t H:i', strtotime($p->getCheckedInAt())) . '.', 10.5, self::TEAL, true, 'center');
        }

        $pdf->line(80, 470, 300, 470, '#D7DCE3', 1);
        $pdf->text(80, 488, 'Certificate n° WW-' . date('Y', $ts) . '-' . str_pad((string) $p->getId(), 6, '0', STR_PAD_LEFT), 10, self::NAVY, true);
        $pdf->text(80, 504, 'Verification code: ' . strtoupper(substr($p->getTicketCode(), 0, 12)), 9, self::MUTED);
        $pdf->line($W - 300, 470, $W - 80, 470, '#D7DCE3', 1);
        $pdf->text($W - 80, 488, 'Delivered on ' . date('d/m/Y'), 10, self::NAVY, true, 'right');
        $pdf->text($W - 80, 504, 'The ' . APP_NAME . ' team', 9, self::MUTED, false, 'right');
        return $pdf;
    }
}
