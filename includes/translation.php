<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function translation_text(string $value): string
{
    return normalize_french_text(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

if (!function_exists('normalize_french_text')) {
    function normalize_french_text(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if (class_exists('Normalizer')) {
            $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
            if (is_string($normalized)) {
                return $normalized;
            }
        }

        return $value;
    }
}

function translation_key(string $value): string
{
    return mb_strtolower(trim($value), 'UTF-8');
}

function is_bare_single_word(string $value): bool
{
    return preg_match('/^[A-Za-z][A-Za-z\'-]*$/', trim($value)) === 1;
}

function is_explicit_verb_phrase(string $value): bool
{
    return preg_match('/^to\s+/i', trim($value)) === 1;
}

function looks_like_french_infinitive(string $value): bool
{
    return preg_match('/\b[[:alpha:]]{4,}(er|ir|re)$/iu', trim($value)) === 1;
}

function has_french_diacritics(string $value): bool
{
    return preg_match('/[À-ÖØ-öø-ÿ]/u', $value) === 1;
}

function normalize_automatic_french_translation(string $value): string
{
    $value = normalize_french_text($value);
    $value = mb_strtolower($value, 'UTF-8');

    $accentCorrections = [
        'age' => 'âge',
        'apres' => 'après',
        'batiment' => 'bâtiment',
        'bebe' => 'bébé',
        'cafe' => 'café',
        'celebre' => 'célèbre',
        'cle' => 'clé',
        'deja' => 'déjà',
        'ecole' => 'école',
        'eleve' => 'élève',
        'ete' => 'été',
        'etre' => 'être',
        'francais' => 'français',
        'francaise' => 'française',
        'garcon' => 'garçon',
        'hopital' => 'hôpital',
        'hotel' => 'hôtel',
        'ile' => 'île',
        'mere' => 'mère',
        'pere' => 'père',
        'pret' => 'prêt',
        'routiere' => 'routière',
        'routier' => 'routier',
        's il vous plait' => 's\'il vous plaît',
        'tres' => 'très',
    ];

    foreach ($accentCorrections as $plain => $accented) {
        $value = preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($plain, '/') . '(?![\p{L}\p{N}])/u', $accented, $value) ?? $value;
    }

    return $value;
}

function best_french_translation(string $englishText, array $payload): string
{
    $englishKey = translation_key($englishText);
    $candidates = [];

    $primary = translation_text((string) ($payload['responseData']['translatedText'] ?? ''));
    if ($primary !== '') {
        $candidates[] = ['text' => $primary, 'score' => 0];
    }

    $matches = $payload['matches'] ?? [];
    if (!is_array($matches)) {
        $matches = [];
    }

    foreach ($matches as $match) {
        if (!is_array($match)) {
            continue;
        }
        $translation = translation_text((string) ($match['translation'] ?? ''));
        if ($translation === '') {
            continue;
        }
        $target = strtolower((string) ($match['target'] ?? ''));
        $quality = (float) ($match['quality'] ?? 0);
        $matchScore = (float) ($match['match'] ?? 0) * 100;
        $languageBonus = str_starts_with($target, 'fr') ? 50 : 0;
        $exactFrenchBonus = $target === 'fr-fr' ? 25 : 0;
        $changedBonus = translation_key($translation) !== $englishKey ? 200 : 0;
        $diacriticBonus = has_french_diacritics($translation) ? 35 : 0;
        $candidates[] = [
            'text' => $translation,
            'score' => $quality + $matchScore + $languageBonus + $exactFrenchBonus + $changedBonus + $diacriticBonus,
        ];
    }

    usort($candidates, static fn (array $left, array $right): int => $right['score'] <=> $left['score']);
    if (is_bare_single_word($englishText) && !is_explicit_verb_phrase($englishText) && isset($candidates[0]) && looks_like_french_infinitive((string) $candidates[0]['text'])) {
        foreach ($candidates as $candidate) {
            if (translation_key((string) $candidate['text']) === $englishKey) {
                return (string) $candidate['text'];
            }
        }
    }

    foreach ($candidates as $candidate) {
        if (translation_key((string) $candidate['text']) !== $englishKey) {
            return (string) $candidate['text'];
        }
    }

    return (string) ($candidates[0]['text'] ?? '');
}

function translate_english_to_french(string $englishText): string
{
    $englishText = trim($englishText);
    if ($englishText === '') {
        throw new RuntimeException('English text is required for translation.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL is required for automatic translation.');
    }

    $url = 'https://api.mymemory.translated.net/get?' . http_build_query([
        'q' => $englishText,
        'langpair' => 'en|fr',
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_USERAGENT => APP_NAME . ' translation client',
    ]);
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($response === false || $status < 200 || $status >= 300) {
        throw new RuntimeException($error !== '' ? 'Translation request failed: ' . $error : 'Translation request failed.');
    }

    $payload = json_decode((string) $response, true);
    if (!is_array($payload)) {
        throw new RuntimeException('Translation provider returned an invalid response.');
    }

    $translated = best_french_translation($englishText, $payload);
    $responseStatus = (int) ($payload['responseStatus'] ?? 0);
    if ($translated === '' || ($responseStatus !== 0 && $responseStatus >= 400)) {
        $message = trim((string) ($payload['responseDetails'] ?? 'Translation provider could not translate this text.'));
        throw new RuntimeException($message);
    }

    return normalize_automatic_french_translation($translated);
}
