<?php
/**
 * Controller/event/WeatherService.php — weather of the OUTDOOR events (A4). API Open-Meteo: free, no key.
 *   48 h before the start: first check · 24 h before: second check, just before the reminder of the registered citizens
 *   "at risk" as soon as one limit is reached during the event (LIMITS)
 * The API does not answer: nothing is blocked, the error is logged and the check is tried again at the next run.
 */
require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/../../Model/EventModel.php';

class WeatherService
{
    private const URL = 'https://api.open-meteo.com/v1/forecast';
    public const LIMITS = ['rain' => 10, 'prob' => 70, 'temp' => 38, 'wind' => 50];      // mm · % · °C · km/h
    private const MAX_PER_RUN = 6;                                                     // the page that runs the task never waits long

    /** Checks the events that are due. @return array{checked:int, risk:EventModel[]} risk = events that JUST became at risk */
    public static function checkDue(): array
    {
        $db = Database::getConnexion();
        $rows = $db->query("SELECT * FROM events WHERE status = 'SCHEDULED' AND is_outdoor = 1 AND latitude IS NOT NULL AND event_date > NOW()
              AND ((weather_checked_at IS NULL AND event_date <= NOW() + INTERVAL 48 HOUR)
                OR (weather_checked_at < event_date - INTERVAL 24 HOUR AND event_date <= NOW() + INTERVAL 24 HOUR))
            ORDER BY event_date LIMIT " . self::MAX_PER_RUN)->fetchAll();
        $checked = 0;
        $risk = [];
        foreach ($rows as $row) {
            $event = EventModel::fromArray($row);
            $w = self::forecast($event);
            if ($w === null) {
                break;                                                                 // tried again at the next run
            }
            $status = $w['reasons'] ? 'RISK' : 'OK';
            $up = $db->prepare('UPDATE events SET weather_status = :s, weather_details = :d, weather_checked_at = NOW() WHERE id = :id AND event_date = :date');
            $up->execute(['s' => $status, 'd' => json_encode($w), 'id' => $event->getId(), 'date' => $event->getEventDate()]);
            $checked++;
            if ($status === 'RISK' && $row['weather_status'] !== 'RISK') {
                $event->setWeather('RISK', json_encode($w), false);
                $risk[] = $event;
            }
        }
        return ['checked' => $checked, 'risk' => $risk];
    }

    /** Forecast at the exact place, for the hours of the event. null = no answer. */
    public static function forecast(EventModel $ev): ?array
    {
        $ch = curl_init(self::URL . '?' . http_build_query(['latitude' => $ev->getLatitude(), 'longitude' => $ev->getLongitude(),
            'hourly' => 'temperature_2m,precipitation,precipitation_probability,wind_speed_10m,weather_code', 'timezone' => 'Africa/Tunis',
            'start_date' => date('Y-m-d', $ev->startsAt()), 'end_date' => date('Y-m-d', $ev->endsAt())]));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6]);
        if (is_file(MAIL_CA_FILE)) {
            curl_setopt($ch, CURLOPT_CAINFO, MAIL_CA_FILE);
        }
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $h = $code === 200 ? (json_decode((string) $body, true)['hourly'] ?? null) : null;
        if (!is_array($h) || empty($h['time'])) {
            error_log('[Weather] event #' . $ev->getId() . ': Open-Meteo answered HTTP ' . $code);
            return null;
        }
        $from = date('Y-m-d\TH:00', $ev->startsAt());
        $to = date('Y-m-d\TH:i', $ev->endsAt());
        $hours = array_keys(array_filter($h['time'], fn($t) => $t >= $from && $t < $to));
        $pick = fn(string $k): array => array_values(array_filter(array_map(fn($i) => $h[$k][$i] ?? null, $hours), fn($v) => $v !== null));
        if (!$pick('temperature_2m')) {
            error_log('[Weather] event #' . $ev->getId() . ': no forecast for this date yet');
            return null;
        }
        $w = ['temp' => (int) round(max($pick('temperature_2m'))), 'rain' => round(array_sum($pick('precipitation')), 1),
              'prob' => (int) max([0, ...$pick('precipitation_probability')]), 'wind' => (int) round(max([0, ...$pick('wind_speed_10m')])),
              'code' => (int) max([0, ...$pick('weather_code')])];
        $w['reasons'] = array_keys(array_filter(self::LIMITS, fn($limit, $k) => $w[$k] >= $limit, ARRAY_FILTER_USE_BOTH));
        return $w;
    }
}
