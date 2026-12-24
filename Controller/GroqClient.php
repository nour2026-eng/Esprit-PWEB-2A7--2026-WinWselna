<?php
/**
 * Controller/GroqClient.php — one JSON question to a Groq model (Win News: bad-word check and automatic translation).
 * Key: GROQ_NEWS_API_KEY in Config/secrets.php, or GROQ_API_KEY when it is empty.
 *
 * FREE PLAN (seen in the answers of the API): about 100 requests a day and a few requests a minute FOR EACH MODEL.
 * That is why Win News never uses openai/gpt-oss-120b and gpt-oss-20b: they are left to the SOS alerts and the other AI pages.
 */
require_once __DIR__ . '/../Config/database.php';

class GroqClient
{
    public const MODERATION = 'openai/gpt-oss-safeguard-20b';       // made to apply a written moderation policy
    public const GENERAL    = 'qwen/qwen3.8-27b';                   // best of the free models on Arabic / Darija in our tests

    public static function key(): string
    {
        return GROQ_NEWS_API_KEY !== '' ? GROQ_NEWS_API_KEY : GROQ_API_KEY;
    }

    /** Decoded JSON object of the answer, or null (no key, quota reached, network, invalid answer). */
    public static function json(string $model, string $system, string $user, int $maxTokens = 600, int $timeout = 25): ?array
    {
        if (self::key() === '') {
            return null;
        }
        $c = curl_init('https://api.groq.com/openai/v1/chat/completions');
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . self::key(), 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'temperature' => 0, 'max_completion_tokens' => $maxTokens,
                'reasoning_effort' => str_starts_with($model, 'openai/') ? 'low' : 'none', 'response_format' => ['type' => 'json_object'],
                'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]]],
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
        if (is_file(MAIL_CA_FILE)) {
            curl_setopt($c, CURLOPT_CAINFO, MAIL_CA_FILE);
        }
        $body = curl_exec($c);
        $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
        curl_close($c);
        if ($code !== 200) {
            error_log('Win News AI: ' . $model . ' answered HTTP ' . $code);
            return null;
        }
        $answer = json_decode((string) (json_decode((string) $body, true)['choices'][0]['message']['content'] ?? ''), true);
        return is_array($answer) ? $answer : null;
    }
}
