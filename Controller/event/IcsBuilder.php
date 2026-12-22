<?php
/**
 * Controller/event/IcsBuilder.php — calendar files of Win Event (A2, RFC 5545): Google Calendar, Outlook, phones.
 *   REQUEST = invitation or update · CANCEL = removes the event · PUBLISH = the "Add to my calendar" button
 * The UID is the same for the whole life of a registration and SEQUENCE grows at every change: the calendar MOVES the
 * event instead of adding a second one.
 */
require_once __DIR__ . '/../../Model/EventModel.php';
require_once __DIR__ . '/../../Model/ParticipationModel.php';

class IcsBuilder
{
    /** One UID per event and per registration (a citizen who registers again after a cancellation gets a new one). */
    public static function uid(ParticipationModel $p): string
    {
        return 'event-' . $p->getEventId() . '-' . $p->getId() . '-' . substr(sha1('ics' . $p->getTicketCode()), 0, 10) . '@winwselna.tn';
    }

    public static function build(EventModel $ev, ParticipationModel $p, string $method = 'REQUEST', ?int $sequence = null): string
    {
        $url = absoluteUrl('event', ['id' => $ev->getId()]);
        $cancel = $method === 'CANCEL';
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Win Wselna//Win Event//EN', 'CALSCALE:GREGORIAN', 'METHOD:' . $method,
            'BEGIN:VEVENT', 'UID:' . self::uid($p), 'SEQUENCE:' . ($sequence ?? $ev->getIcsSequence()), 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . gmdate('Ymd\THis\Z', $ev->startsAt()), 'DTEND:' . gmdate('Ymd\THis\Z', $ev->endsAt()),
            'SUMMARY:' . self::esc($ev->getTitle()),
            'LOCATION:' . self::esc($ev->getPlace() . ($ev->getGovernorate() !== '' ? ', ' . $ev->getGovernorate() : '')),
            'DESCRIPTION:' . self::esc(mb_strimwidth($ev->getDescription(), 0, 600, '…') . "\n\n" . $url),
            'URL:' . $url, 'STATUS:' . ($cancel ? 'CANCELLED' : 'CONFIRMED')];
        if ($ev->hasPosition()) {
            $lines[] = 'GEO:' . $ev->getLatitude() . ';' . $ev->getLongitude();
        }
        if ($method !== 'PUBLISH') {
            $lines[] = 'ORGANIZER;CN=' . self::param(APP_NAME) . ':mailto:' . MAIL_FROM;
            $lines[] = 'ATTENDEE;CN=' . self::param($p->getUserName()) . ';PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:' . $p->getUserEmail();
        }
        if (!$cancel) {
            array_push($lines, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . self::esc($ev->getTitle()), 'TRIGGER:-P1D', 'END:VALARM');
        }
        array_push($lines, 'END:VEVENT', 'END:VCALENDAR');
        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    /** Google Calendar does not open .ics files from a computer: direct link to its "new event" page. */
    public static function googleLink(EventModel $ev): string
    {
        return 'https://calendar.google.com/calendar/render?' . http_build_query(['action' => 'TEMPLATE', 'text' => $ev->getTitle(),
            'dates' => gmdate('Ymd\THis\Z', $ev->startsAt()) . '/' . gmdate('Ymd\THis\Z', $ev->endsAt()),
            'location' => $ev->hasPosition() ? $ev->getLatitude() . ',' . $ev->getLongitude() : $ev->getPlace(),
            'details' => $ev->getPlace() . "\n" . absoluteUrl('event', ['id' => $ev->getId()])]);
    }

    private static function esc(string $s): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\r", "\n"], ["\\\\", '\;', '\,', '\n', '\n', '\n'], trim($s));
    }

    private static function param(string $s): string
    {
        return '"' . preg_replace('/["\r\n]/', '', $s) . '"';
    }

    /** A line has at most 75 bytes; the next ones start with a space. A letter is never cut in two. */
    private static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 73) {
            $cut = mb_strcut($line, 0, 73, 'UTF-8');
            $out .= $cut . "\r\n ";
            $line = substr($line, strlen($cut));
        }
        return $out . $line;
    }
}
