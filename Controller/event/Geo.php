<?php
/**
 * Controller/event/Geo.php — positions of Win Event (A1): limits of Tunisia, distances, centre of each governorate.
 */
class Geo
{
    /** A1.1 — the position of an event must be in Tunisia. */
    public const LAT = [30.2, 37.6];
    public const LON = [7.5, 11.6];

    /** Main town of the 24 governorates: "near me" without GPS. */
    public const CENTRES = [
        'Ariana' => [36.8625, 10.1956], 'Béja' => [36.7256, 9.1817], 'Ben Arous' => [36.7531, 10.2189], 'Bizerte' => [37.2744, 9.8739],
        'Gabès' => [33.8815, 10.0982], 'Gafsa' => [34.4250, 8.7842], 'Jendouba' => [36.5011, 8.7802], 'Kairouan' => [35.6781, 10.0963],
        'Kasserine' => [35.1676, 8.8365], 'Kébili' => [33.7044, 8.9690], 'Le Kef' => [36.1742, 8.7049], 'Mahdia' => [35.5047, 11.0622],
        'La Manouba' => [36.8101, 10.0956], 'Médenine' => [33.3549, 10.5055], 'Monastir' => [35.7770, 10.8262], 'Nabeul' => [36.4561, 10.7376],
        'Sfax' => [34.7406, 10.7603], 'Sidi Bouzid' => [35.0382, 9.4849], 'Siliana' => [36.0849, 9.3708], 'Sousse' => [35.8256, 10.6084],
        'Tataouine' => [32.9297, 10.4518], 'Tozeur' => [33.9197, 8.1335], 'Tunis' => [36.8008, 10.1800], 'Zaghouan' => [36.4029, 10.1429],
    ];

    public static function inTunisia(float $lat, float $lon): bool
    {
        return $lat >= self::LAT[0] && $lat <= self::LAT[1] && $lon >= self::LON[0] && $lon <= self::LON[1];
    }

    /** Distance in metres (Haversine). */
    public static function meters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $h = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lon2 - $lon1) / 2) ** 2;
        return 12742000 * asin(min(1, sqrt($h)));
    }

    /** "Gouvernorat Nabeul", "Gouvernorat Béja", "Manouba"… → the name used on the website, or ''. */
    public static function governorateIn(string $address): string
    {
        $plain = static fn(string $s): string => preg_replace('/[^a-z]+/', '', strtolower(strtr($s,
            ['é' => 'e', 'è' => 'e', 'É' => 'e', 'ê' => 'e', 'â' => 'a', 'à' => 'a', 'ï' => 'i'])));
        $parts = array_map('trim', explode(',', $address));
        $state = $plain(str_ireplace('gouvernorat', '', (string) end($parts)));
        foreach (array_keys(self::CENTRES) as $name) {
            $n = $plain($name);
            if ($state !== '' && ($state === $n || $state === preg_replace('/^(le|la)/', '', $n) || str_ends_with($state, $n))) {
                return $name;
            }
        }
        return '';
    }

    /** Link that opens the place in a map application. */
    public static function mapsLink(float $lat, float $lon): string
    {
        return 'https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lon;
    }
}
