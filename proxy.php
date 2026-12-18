<?php
/**
 * SEO & GEO Studio IA — Relais Serveur PHP Sécurisé (V2.6.0)
 * Propulsé par sowaz.fr (https://sowaz.fr)
 *
 * Fonctionnalités :
 * - Bascule automatique (Failover V2.6) entre Google Gemini (AI Studio AIza* et Vertex Express AQ.*)
 *   et Groq Cloud (openai/gpt-oss-120b, openai/gpt-oss-20b + auto-découverte /v1/models).
 * - Extraction multi-parts Gemini (compatible modèles thinking) et retry automatique Groq JSON.
 * - Diagnostic détaillé des API IA via ?action=test_ai (avec détail par endpoint/modèle).
 * - Téléchargement direct HTML, robots.txt, llms.txt et sitemap.xml via cURL.
 * - Expédition des rapports (.md ou .pdf) par e-mail avec copie cachée (CCI / Bcc)
 *   vers contact@sowaz.fr via SMTP authentifié ou mail() PHP.
 */

declare(strict_types=1);

@ini_set('display_errors', '0');

// ============================================================================
// 1. CONFIGURATION DE VOS CLÉS API GRATUITES & BASCULE AUTOMATIQUE (FAILOVER)
// ============================================================================
$PRIMARY_PROVIDER   = 'gemini'; // Fournisseur principal : 'gemini' ou 'groq'
$ENABLE_AI_FAILOVER = true;     // Bascule automatiquement sur le 2e fournisseur si erreur/quota

// Clé gratuite Google AI Studio (https://aistudio.google.com/apikey)
$GEMINI_API_KEY = 'ajoutez votre api';
$GEMINI_MODEL   = 'gemini-3.5-flash-lite'; // Modèle gratuit actif (ou 'gemini-3.5-flash')

// Clé gratuite Groq Cloud (https://console.groq.com/keys) — recommandée en secours ou principal
$GROQ_API_KEY   = 'ajoutez votre api';
$GROQ_MODEL     = 'openai/gpt-oss-120b';

// ============================================================================
// 2. CONFIGURATION DE L'ENVOI D'E-MAILS & COPIE CACHÉE (CCI)
// ============================================================================
$REPORT_FROM_EMAIL = 'ajoutez votre email';
$REPORT_FROM_NAME  = 'SEO & GEO Studio IA - sowaz.fr';
$REPORT_BCC_EMAIL  = 'ajoutez votre email';

// OPTION RECOMMANDÉE (SMTP Authentifié sans bibliothèque externe) :
$SMTP_HOST   = '';                 // Ex: 'mail.sowaz.fr' ou 'ssl0.ovh.net' (laisser vide pour mail() PHP)
$SMTP_PORT   = 465;                // 465 (SSL) ou 587 (STARTTLS)
$SMTP_SECURE = 'ssl';              // 'ssl' pour port 465, 'tls' pour port 587
$SMTP_USER   = '';
$SMTP_PASS   = '';

// Protection anti-abus : requêtes max par heure et par IP
$MAX_REQUESTS_PER_HOUR = 45;

// ============================================================================
// 3. EN-TÊTES DE SÉCURITÉ & CORS
// ============================================================================
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host   = $_SERVER['HTTP_HOST'] ?? '';
if ($origin !== '' && $host !== '' && parse_url($origin, PHP_URL_HOST) === explode(':', $host)[0]) {
    header("Access-Control-Allow-Origin: {$origin}");
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ============================================================================
// 4. LIMITATION DE DÉBIT PAR IP & HELPERS CLÉS API
// ============================================================================
function checkIpRateLimit(int $maxPerHour): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $hash = sha1('sowaz_audit_' . $ip);
    $file = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $hash . '.json';
    $now = time();

    $data = ['reset' => $now + 3600, 'count' => 0];
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $decoded = $raw ? json_decode($raw, true) : null;
        if (is_array($decoded) && ($decoded['reset'] ?? 0) > $now) {
            $data = $decoded;
        }
    }

    $data['count']++;
    @file_put_contents($file, json_encode($data), LOCK_EX);

    if ($data['count'] > $maxPerHour) {
        http_response_code(429);
        echo json_encode([
            'error' => 'Limite horaire atteinte pour cette adresse IP. Réessayez dans quelques minutes.'
        ]);
        exit;
    }
}

function isProviderKeyReady(string $provider, string $geminiKey, string $groqKey): bool
{
    $key = $provider === 'groq' ? trim($groqKey) : trim($geminiKey);
    if ($key === '') {
        return false;
    }
    $lower = strtolower($key);
    return strpos($lower, 'collez_') === false
        && strpos($lower, 'ajoutez votre') === false
        && strpos($lower, 'votrecle') === false;
}

function extractGeminiCandidateText(array $decoded): string
{
    $parts = $decoded['candidates'][0]['content']['parts'] ?? [];
    if (!is_array($parts)) {
        return '';
    }
    $chunks = [];
    foreach ($parts as $part) {
        if (!is_array($part)) {
            continue;
        }
        // Ignorer les blocs de réflexion interne (thinking) des modèles Gemini récents
        if (!empty($part['thought'])) {
            continue;
        }
        if (isset($part['text']) && is_string($part['text']) && trim($part['text']) !== '') {
            $chunks[] = $part['text'];
        }
    }
    return trim(implode("\n", $chunks));
}

function callGeminiHttp(string $endpoint, string $apiKey, array $apiBody): array
{
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($apiBody),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 55,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . trim($apiKey)
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return ['ok' => false, 'text' => '', 'httpCode' => 502, 'error' => 'Erreur réseau Gemini : ' . $curlErr];
    }

    $decoded = json_decode($response, true);
    $text = is_array($decoded) ? extractGeminiCandidateText($decoded) : '';

    if ($httpCode === 200 && $text !== '') {
        return ['ok' => true, 'text' => $text, 'httpCode' => 200, 'error' => ''];
    }

    $rawMsg = $decoded['error']['message'] ?? ('Erreur API Gemini HTTP ' . $httpCode);
    if ($httpCode === 200 && $text === '') {
        $finishReason = $decoded['candidates'][0]['finishReason'] ?? 'EMPTY';
        $rawMsg = "Réponse Gemini vide (finishReason: {$finishReason}).";
    }
    return ['ok' => false, 'text' => '', 'httpCode' => $httpCode ?: 502, 'error' => $rawMsg];
}

function executeGeminiRequest(string $apiKey, string $model, string $systemPrompt, string $userPrompt, bool $expectJson, bool $useGoogleSearch): array
{
    $cleanKey = trim($apiKey);
    $isExpressKey = (stripos($cleanKey, 'AQ.') === 0);

    // Ordre des endpoints selon le format de clé (AQ.* = Vertex Express en priorité, AIza* = AI Studio en priorité)
    $endpointOrder = $isExpressKey ? ['vertex_express', 'ai_studio'] : ['ai_studio', 'vertex_express'];
    $modelsToTry = array_values(array_unique([$model, 'gemini-2.5-flash']));

    $buildBody = static function (bool $withSearch, bool $withJsonMime) use ($systemPrompt, $userPrompt): array {
        $body = [
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]]
            ]
        ];
        if (trim($systemPrompt) !== '') {
            $body['systemInstruction'] = [
                'parts' => [['text' => $systemPrompt]]
            ];
        }
        if ($withSearch) {
            $body['tools'] = [['google_search' => new stdClass()]];
        } elseif ($withJsonMime) {
            $body['generationConfig'] = ['responseMimeType' => 'application/json'];
        }
        return $body;
    };

    $lastError = ['ok' => false, 'text' => '', 'httpCode' => 502, 'error' => 'Échec inconnu Gemini.', 'attempts' => []];
    $attempts = [];

    foreach ($modelsToTry as $tryModel) {
        foreach ($endpointOrder as $epType) {
            $url = $epType === 'vertex_express'
                ? "https://aiplatform.googleapis.com/v1/publishers/google/models/{$tryModel}:generateContent"
                : "https://generativelanguage.googleapis.com/v1beta/models/{$tryModel}:generateContent";

            $body = $buildBody($useGoogleSearch, $expectJson);
            $res = callGeminiHttp($url, $cleanKey, $body);

            // Si Google Search / responseMimeType provoque un 400 sur cet endpoint, retenter sans tools/mime strict
            if (!$res['ok'] && $res['httpCode'] === 400 && ($useGoogleSearch || $expectJson)) {
                $res = callGeminiHttp($url, $cleanKey, $buildBody(false, false));
            }

            if ($res['ok']) {
                $res['modelUsed'] = $tryModel;
                $res['endpointUsed'] = $epType;
                $res['attempts'] = $attempts;
                return $res;
            }

            $attempts[] = "{$epType}/{$tryModel}: HTTP {$res['httpCode']} ({$res['error']})";
            $lastError = $res;
            $lastError['endpointUsed'] = $epType;
            $lastError['modelUsed'] = $tryModel;
            $lastError['attempts'] = $attempts;

            // Si quota saturé (429), passer vite au failover Groq
            if ($res['httpCode'] === 429) {
                return $lastError;
            }
        }
    }

    if ($lastError['httpCode'] === 401 || stripos($lastError['error'], 'API key not valid') !== false) {
        $lastError['error'] .= " — Vérifiez ou régénérez votre clé Gemini sur Google AI Studio (aistudio.google.com/apikey) ou Vertex AI.";
    } elseif ($lastError['httpCode'] === 403 || stripos($lastError['error'], 'Permission denied') !== false) {
        $lastError['error'] .= " — Vérifiez la restriction de clé dans Google Cloud Console ('Aucune restriction') et l'activation de l'API.";
    }

    return $lastError;
}

function discoverGroqChatModels(string $apiKey): array
{
    $ch = curl_init('https://api.groq.com/openai/v1/models');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . trim($apiKey),
            'Content-Type: application/json'
        ]
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false || $code !== 200) {
        return [];
    }
    $decoded = json_decode($resp, true);
    $items = $decoded['data'] ?? [];
    if (!is_array($items)) {
        return [];
    }

    $candidates = [];
    foreach ($items as $item) {
        $id = (string)($item['id'] ?? '');
        if ($id === '') {
            continue;
        }
        $lower = strtolower($id);
        if (
            strpos($lower, 'whisper') !== false ||
            strpos($lower, 'tts') !== false ||
            strpos($lower, 'guard') !== false ||
            strpos($lower, 'safeguard') !== false ||
            strpos($lower, 'embed') !== false
        ) {
            continue;
        }
        $candidates[] = $id;
    }

    // Prioriser les modèles puissants récents si présents
    usort($candidates, static function (string $a, string $b): int {
        $score = static function (string $id): int {
            $l = strtolower($id);
            if (strpos($l, 'gpt-oss-120b') !== false) return 100;
            if (strpos($l, 'gpt-oss-20b') !== false) return 90;
            if (strpos($l, 'qwen') !== false) return 80;
            if (strpos($l, 'llama') !== false && strpos($l, '70b') !== false) return 70;
            if (strpos($l, 'gemma') !== false) return 60;
            return 50;
        };
        return $score($b) <=> $score($a);
    });

    return $candidates;
}

function callGroqHttp(string $apiKey, array $apiBody): array
{
    $endpoint = 'https://api.groq.com/openai/v1/chat/completions';
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($apiBody),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 55,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . trim($apiKey)
        ]
    ]);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return ['ok' => false, 'text' => '', 'httpCode' => 502, 'error' => 'Erreur réseau Groq : ' . $curlErr];
    }

    $decoded = json_decode($response, true);
    $text = $decoded['choices'][0]['message']['content'] ?? '';

    if ($httpCode === 200 && trim((string)$text) !== '') {
        return ['ok' => true, 'text' => (string)$text, 'httpCode' => 200, 'error' => ''];
    }

    $msg = $decoded['error']['message'] ?? ('Erreur API Groq HTTP ' . $httpCode);
    return ['ok' => false, 'text' => '', 'httpCode' => $httpCode ?: 502, 'error' => $msg];
}

function executeGroqRequest(string $apiKey, string $model, string $systemPrompt, string $userPrompt, bool $expectJson): array
{
    $modelsToTry = array_values(array_unique([$model, 'openai/gpt-oss-120b', 'openai/gpt-oss-20b']));
    $sysText = $systemPrompt;
    if ($expectJson && stripos($sysText . ' ' . $userPrompt, 'json') === false) {
        $sysText = trim($sysText . "\nRéponds uniquement en JSON valide.");
    }

    $lastError = ['ok' => false, 'text' => '', 'httpCode' => 502, 'error' => 'Échec inconnu Groq.', 'attempts' => []];
    $attempts = [];
    $tried = [];
    $discovered = false;

    $tryList = $modelsToTry;
    for ($i = 0; $i < count($tryList); $i++) {
        $tryModel = $tryList[$i];
        if (isset($tried[$tryModel])) {
            continue;
        }
        $tried[$tryModel] = true;

        $apiBody = [
            'model'       => $tryModel,
            'messages'    => [
                ['role' => 'system', 'content' => $sysText],
                ['role' => 'user', 'content' => $userPrompt]
            ],
            'temperature' => 0.2
        ];
        if ($expectJson) {
            $apiBody['response_format'] = ['type' => 'json_object'];
        }

        $res = callGroqHttp($apiKey, $apiBody);

        // Si Groq rejette json_object (HTTP 400 failed_generation), retenter sans response_format strict
        if (!$res['ok'] && $expectJson && $res['httpCode'] === 400) {
            unset($apiBody['response_format']);
            $res = callGroqHttp($apiKey, $apiBody);
        }

        if ($res['ok']) {
            $res['modelUsed'] = $tryModel;
            $res['attempts'] = $attempts;
            return $res;
        }

        $attempts[] = "{$tryModel}: HTTP {$res['httpCode']} ({$res['error']})";
        $lastError = $res;
        $lastError['modelUsed'] = $tryModel;
        $lastError['attempts'] = $attempts;

        // Si erreur d'authentification (401/403), inutile d'essayer d'autres modèles
        if ($res['httpCode'] === 401 || $res['httpCode'] === 403) {
            return $lastError;
        }

        // Si modèle introuvable (404) et pas encore interrogé /v1/models, découvrir les modèles actifs du compte
        if ($res['httpCode'] === 404 && !$discovered) {
            $discovered = true;
            $liveModels = discoverGroqChatModels($apiKey);
            foreach (array_slice($liveModels, 0, 3) as $lm) {
                if (!isset($tried[$lm])) {
                    $tryList[] = $lm;
                }
            }
        }
    }

    return $lastError;
}

// ============================================================================
// 5. MOTEUR D'ENVOI E-MAIL (SMTP AUTHENTIFIÉ NATIF OU FALLBACK MAIL() PHP)
// ============================================================================
function smtpReadResponse($socket): array
{
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    $code = (int)substr($response, 0, 3);
    return [$code, trim($response)];
}

function smtpSendCommand($socket, string $command, array $expectedCodes): string
{
    fwrite($socket, $command . "\r\n");
    [$code, $resp] = smtpReadResponse($socket);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException("Erreur SMTP ({$code}) sur commande : {$resp}");
    }
    return $resp;
}

function dispatchAuditEmail(array $cfg, array $mailData): void
{
    $toEmail      = $mailData['toEmail'];
    $bccEmail     = $cfg['bccEmail'];
    $fromEmail    = $cfg['fromEmail'];
    $fromName     = preg_replace('/[^\x20-\x7E]/', '-', $cfg['fromName']) ?: 'SEO & GEO Studio IA';
    $subject      = $mailData['subject'];
    $textBody     = str_replace(["\r\n", "\r"], "\n", $mailData['textBody']);
    $attachment   = $mailData['attachment'] ?? null;

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $boundary       = 'SOWAZMIME' . bin2hex(random_bytes(16));

    $buildMimeBody = static function (string $eol) use ($boundary, $textBody, $attachment): string {
        $normalizedText = str_replace("\n", $eol, $textBody);
        $cleanBase64 = $attachment !== null
            ? preg_replace('/\s+/', '', $attachment['base64'])
            : '';

        $parts = [
            "This is a multi-part message in MIME format.",
            "",
            "--{$boundary}",
            "Content-Type: text/plain; charset=UTF-8",
            "Content-Transfer-Encoding: 8bit",
            "",
            $normalizedText
        ];

        if ($attachment !== null) {
            $parts[] = "";
            $parts[] = "--{$boundary}";
            $parts[] = "Content-Type: {$attachment['mime']}; name=\"{$attachment['filename']}\"";
            $parts[] = "Content-Disposition: attachment; filename=\"{$attachment['filename']}\"";
            $parts[] = "Content-Transfer-Encoding: base64";
            $parts[] = "";
            $parts[] = rtrim(chunk_split($cleanBase64, 76, $eol));
        }

        $parts[] = "--{$boundary}--";
        $parts[] = "";
        return implode($eol, $parts);
    };

    if ($cfg['smtpHost'] !== '') {
        $eol = "\r\n";
        $transport = ($cfg['smtpSecure'] === 'ssl') ? 'ssl://' : 'tcp://';
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            $transport . $cfg['smtpHost'] . ':' . $cfg['smtpPort'],
            $errno,
            $errstr,
            15
        );

        if (!$socket) {
            throw new RuntimeException("Connexion SMTP impossible ({$cfg['smtpHost']}:{$cfg['smtpPort']}) : {$errstr} ({$errno})");
        }

        stream_set_timeout($socket, 15);

        try {
            [$greetCode, $greetMsg] = smtpReadResponse($socket);
            if ($greetCode !== 220) {
                throw new RuntimeException("Serveur SMTP indisponible : {$greetMsg}");
            }

            $ehloHost = explode(':', $_SERVER['HTTP_HOST'] ?? 'audit.sowaz.fr')[0] ?: 'audit.sowaz.fr';
            smtpSendCommand($socket, "EHLO {$ehloHost}", [250]);

            if ($cfg['smtpSecure'] === 'tls') {
                smtpSendCommand($socket, "STARTTLS", [220]);
                if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException("Échec de la négociation STARTTLS avec le serveur SMTP.");
                }
                smtpSendCommand($socket, "EHLO {$ehloHost}", [250]);
            }

            if ($cfg['smtpUser'] !== '' && $cfg['smtpPass'] !== '') {
                smtpSendCommand($socket, "AUTH LOGIN", [334]);
                smtpSendCommand($socket, base64_encode($cfg['smtpUser']), [334]);
                smtpSendCommand($socket, base64_encode($cfg['smtpPass']), [235]);
            }

            smtpSendCommand($socket, "MAIL FROM:<{$fromEmail}>", [250]);
            smtpSendCommand($socket, "RCPT TO:<{$toEmail}>", [250, 251]);

            if ($bccEmail !== '' && strcasecmp($bccEmail, $toEmail) !== 0) {
                smtpSendCommand($socket, "RCPT TO:<{$bccEmail}>", [250, 251]);
            }

            smtpSendCommand($socket, "DATA", [354]);

            $smtpHeaders = [
                "Date: " . date('r'),
                "From: \"{$fromName}\" <{$fromEmail}>",
                "To: <{$toEmail}>",
                "Subject: {$encodedSubject}",
                "MIME-Version: 1.0",
                "Content-Type: multipart/mixed; boundary=\"{$boundary}\""
            ];
            if ($bccEmail !== '') {
                array_splice($smtpHeaders, 3, 0, ["Reply-To: {$bccEmail}"]);
            }

            $rawData = implode($eol, $smtpHeaders) . $eol . $eol . $buildMimeBody($eol);
            $rawData = str_replace("\r\n.", "\r\n..", $rawData);

            fwrite($socket, $rawData . "\r\n.\r\n");
            [$dataCode, $dataResp] = smtpReadResponse($socket);
            if ($dataCode !== 250) {
                throw new RuntimeException("Refus du message par le serveur SMTP ({$dataCode}) : {$dataResp}");
            }

            @fwrite($socket, "QUIT\r\n");
        } finally {
            fclose($socket);
        }
        return;
    }

    $eol = "\r\n";
    $headers = [
        'MIME-Version' => '1.0',
        'Content-Type' => "multipart/mixed; boundary=\"{$boundary}\"",
        'From'         => "\"{$fromName}\" <{$fromEmail}>"
    ];

    if ($bccEmail !== '') {
        $headers['Reply-To'] = $bccEmail;
        if (strcasecmp($bccEmail, $toEmail) !== 0) {
            $headers['Bcc'] = $bccEmail;
        }
    }

    $body = $buildMimeBody($eol);

    $sent = @mail($toEmail, $encodedSubject, $body, $headers, "-f{$fromEmail}");
    if (!$sent) {
        $sent = @mail($toEmail, $encodedSubject, $body, $headers);
    }

    if (!$sent) {
        $lastErr = error_get_last()['message'] ?? 'Fonction mail() bloquée ou adresse expéditrice refusée par le serveur.';
        throw new RuntimeException("Échec mail() PHP : {$lastErr}");
    }
}

$mailConfig = [
    'fromEmail'  => $REPORT_FROM_EMAIL,
    'fromName'   => $REPORT_FROM_NAME,
    'bccEmail'   => $REPORT_BCC_EMAIL,
    'smtpHost'   => $SMTP_HOST,
    'smtpPort'   => $SMTP_PORT,
    'smtpSecure' => $SMTP_SECURE,
    'smtpUser'   => $SMTP_USER,
    'smtpPass'   => $SMTP_PASS
];

$primary   = ($PRIMARY_PROVIDER === 'groq') ? 'groq' : 'gemini';
$secondary = ($primary === 'gemini') ? 'groq' : 'gemini';

$hasPrimaryKey   = isProviderKeyReady($primary, $GEMINI_API_KEY, $GROQ_API_KEY);
$hasSecondaryKey = isProviderKeyReady($secondary, $GEMINI_API_KEY, $GROQ_API_KEY);

$action = $_GET['action'] ?? '';

// ============================================================================
// 6. ACTION "PING" : AUTO-DÉTECTION & ÉTAT DU FAILOVER PAR INDEX.HTML
// ============================================================================
if ($action === 'ping') {
    echo json_encode([
        'ok'              => true,
        'version'         => '2.6.0',
        'provider'        => $primary,
        'model'           => $primary === 'groq' ? $GROQ_MODEL : $GEMINI_MODEL,
        'secondaryModel'  => $secondary === 'groq' ? $GROQ_MODEL : $GEMINI_MODEL,
        'hasKey'          => $hasPrimaryKey || ($ENABLE_AI_FAILOVER && $hasSecondaryKey),
        'hasPrimaryKey'   => $hasPrimaryKey,
        'hasSecondaryKey' => $hasSecondaryKey,
        'failoverEnabled' => $ENABLE_AI_FAILOVER && $hasPrimaryKey && $hasSecondaryKey,
        'mailReady'       => true,
        'mailMode'        => $SMTP_HOST !== '' ? 'smtp' : 'php_mail'
    ]);
    exit;
}

checkIpRateLimit($MAX_REQUESTS_PER_HOUR);

// ============================================================================
// 6b. ACTION "TEST_AI" : DIAGNOSTIC DIRECT DES CLÉS GEMINI & GROQ
// ============================================================================
if ($action === 'test_ai') {
    $results = [];
    $sys = 'Tu es un test de connectivité. Réponds uniquement par {"status":"ok"}.';
    $usr = 'Retourne exactement le JSON {"status":"ok"}.';

    if (isProviderKeyReady('gemini', $GEMINI_API_KEY, $GROQ_API_KEY)) {
        $t0 = microtime(true);
        $gRes = executeGeminiRequest($GEMINI_API_KEY, $GEMINI_MODEL, $sys, $usr, true, false);
        $results['gemini'] = [
            'configured'   => true,
            'ok'           => $gRes['ok'],
            'httpCode'     => $gRes['httpCode'],
            'modelUsed'    => $gRes['modelUsed'] ?? $GEMINI_MODEL,
            'endpointUsed' => $gRes['endpointUsed'] ?? 'auto',
            'latencyMs'    => (int)round((microtime(true) - $t0) * 1000),
            'error'        => $gRes['error'],
            'attempts'     => $gRes['attempts'] ?? []
        ];
    } else {
        $results['gemini'] = ['configured' => false, 'ok' => false, 'error' => 'Clé Gemini non renseignée'];
    }

    if (isProviderKeyReady('groq', $GEMINI_API_KEY, $GROQ_API_KEY)) {
        $t0 = microtime(true);
        $qRes = executeGroqRequest($GROQ_API_KEY, $GROQ_MODEL, $sys, $usr, true);
        $results['groq'] = [
            'configured' => true,
            'ok'         => $qRes['ok'],
            'httpCode'   => $qRes['httpCode'],
            'modelUsed'  => $qRes['modelUsed'] ?? $GROQ_MODEL,
            'latencyMs'  => (int)round((microtime(true) - $t0) * 1000),
            'error'      => $qRes['error'],
            'attempts'   => $qRes['attempts'] ?? []
        ];
    } else {
        $results['groq'] = ['configured' => false, 'ok' => false, 'error' => 'Clé Groq non renseignée'];
    }

    $anyOk = ($results['gemini']['ok'] ?? false) || ($results['groq']['ok'] ?? false);
    echo json_encode([
        'ok'      => $anyOk,
        'version' => '2.6.0',
        'primary' => $primary,
        'results' => $results
    ], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// ============================================================================
// 7. ACTION "TEST_MAIL" : DIAGNOSTIC DIRECT DE L'ENVOI D'E-MAIL
// ============================================================================
if ($action === 'test_mail') {
    $testTo = trim((string)($_GET['to'] ?? $REPORT_BCC_EMAIL));
    if (filter_var($testTo, FILTER_VALIDATE_EMAIL) === false) {
        http_response_code(400);
        echo json_encode(['error' => 'Paramètre ?to=adresse@domaine.fr invalide.']);
        exit;
    }

    try {
        $sampleMd = "# Test de pièce jointe SEO & GEO Studio IA (V2.6.0)\n\nSi vous lisez ce fichier `.md` en pièce jointe, le formatage MIME fonctionne parfaitement.";
        dispatchAuditEmail($mailConfig, [
            'toEmail'    => $testTo,
            'subject'    => 'Test pièce jointe — SEO & GEO Studio IA (sowaz.fr)',
            'textBody'   => "Bonjour,\n\nCeci est un e-mail de test confirmant que votre relais proxy.php (V2.6.0) expédie bien le texte et la pièce jointe avec copie CCI vers {$REPORT_BCC_EMAIL}.\n\nMode utilisé : " . ($SMTP_HOST !== '' ? "SMTP Authentifié ({$SMTP_HOST})" : "mail() natif PHP"),
            'attachment' => [
                'filename' => 'test-rapport-sowaz.md',
                'mime'     => 'text/markdown; charset=UTF-8',
                'base64'   => base64_encode($sampleMd)
            ]
        ]);
        echo json_encode([
            'ok'      => true,
            'mode'    => $SMTP_HOST !== '' ? 'smtp' : 'php_mail',
            'message' => "E-mail de test avec pièce jointe expédié à {$testTo} (CCI : {$REPORT_BCC_EMAIL})."
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'ok'    => false,
            'mode'  => $SMTP_HOST !== '' ? 'smtp' : 'php_mail',
            'error' => $e->getMessage()
        ]);
    }
    exit;
}

// ============================================================================
// 8. ACTION "FETCH" : CRAWL DIRECT HTML / ROBOTS.TXT / LLMS.TXT / SITEMAP.XML
// ============================================================================
if ($action === 'fetch') {
    $targetUrl = trim((string)($_GET['url'] ?? ''));
    $parsed = parse_url($targetUrl);

    if (!$parsed || !in_array(strtolower($parsed['scheme'] ?? ''), ['http', 'https'], true)) {
        http_response_code(400);
        echo json_encode(['error' => 'URL invalide. Utilisez http:// ou https://']);
        exit;
    }

    $targetHost = $parsed['host'] ?? '';
    $resolvedIp = gethostbyname($targetHost);
    if (
        $targetHost === '' ||
        $resolvedIp === $targetHost ||
        filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
    ) {
        http_response_code(403);
        echo json_encode(['error' => 'Hôte cible non autorisé ou introuvable.']);
        exit;
    }

    if (!function_exists('curl_init')) {
        http_response_code(500);
        echo json_encode(['error' => 'Extension PHP cURL non activée sur ce serveur.']);
        exit;
    }

    $ch = curl_init($targetUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT        => 14,
        CURLOPT_ENCODING       => '',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; SowazAuditBot/2.6; +https://sowaz.fr)',
        CURLOPT_HTTPHEADER     => [
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,text/plain;q=0.8,*/*;q=0.7',
            'Accept-Language: fr-FR,fr;q=0.9,en;q=0.8'
        ]
    ]);

    $body = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        http_response_code(502);
        echo json_encode(['error' => 'Échec cURL : ' . $curlErr]);
        exit;
    }

    if (strlen($body) > 2097152) {
        $body = substr($body, 0, 2097152);
    }

    echo json_encode([
        'status'   => $httpCode,
        'contents' => $body
    ], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// ============================================================================
// 9. ACTION "AI" : APPEL SÉCURISÉ AVEC BASCULE AUTOMATIQUE (FAILOVER V2.6)
// ============================================================================
if ($action === 'ai' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!$hasPrimaryKey && (!$ENABLE_AI_FAILOVER || !$hasSecondaryKey)) {
        http_response_code(500);
        echo json_encode([
            'error' => 'Aucune clé API configurée dans proxy.php. Renseignez votre clé gratuite Google AI Studio ou Groq.'
        ]);
        exit;
    }

    $rawInput = file_get_contents('php://input');
    $payload = $rawInput ? json_decode($rawInput, true) : null;

    if (!is_array($payload) || empty($payload['userPrompt'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Requête IA invalide (userPrompt manquant).']);
        exit;
    }

    $systemPrompt    = (string)($payload['systemPrompt'] ?? '');
    $userPrompt      = (string)($payload['userPrompt'] ?? '');
    $expectJson      = !empty($payload['expectJson']);
    $useGoogleSearch = !empty($payload['useGoogleSearch']);

    $runProvider = static function (string $prov) use ($GEMINI_API_KEY, $GEMINI_MODEL, $GROQ_API_KEY, $GROQ_MODEL, $systemPrompt, $userPrompt, $expectJson, $useGoogleSearch): array {
        if ($prov === 'groq') {
            return executeGroqRequest($GROQ_API_KEY, $GROQ_MODEL, $systemPrompt, $userPrompt, $expectJson);
        }
        return executeGeminiRequest($GEMINI_API_KEY, $GEMINI_MODEL, $systemPrompt, $userPrompt, $expectJson, $useGoogleSearch);
    };

    $primaryResult = ['ok' => false, 'text' => '', 'httpCode' => 500, 'error' => 'Clé principale non renseignée'];

    if ($hasPrimaryKey) {
        $primaryResult = $runProvider($primary);
        if ($primaryResult['ok']) {
            echo json_encode([
                'text'              => $primaryResult['text'],
                'providerUsed'      => $primary,
                'modelUsed'         => $primaryResult['modelUsed'] ?? ($primary === 'groq' ? $GROQ_MODEL : $GEMINI_MODEL),
                'failoverTriggered' => false
            ], JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
    }

    // Bascule automatique sur le fournisseur secondaire (HTTP 429 quota, HTTP 403/401, 503, 400 ou réseau)
    if ($ENABLE_AI_FAILOVER && $hasSecondaryKey) {
        $secondaryResult = $runProvider($secondary);
        if ($secondaryResult['ok']) {
            echo json_encode([
                'text'              => $secondaryResult['text'],
                'providerUsed'      => $secondary,
                'modelUsed'         => $secondaryResult['modelUsed'] ?? ($secondary === 'groq' ? $GROQ_MODEL : $GEMINI_MODEL),
                'failoverTriggered' => true,
                'primaryError'      => $primaryResult['error']
            ], JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }

        http_response_code($secondaryResult['httpCode'] ?: 502);
        echo json_encode([
            'error' => "Échec sur {$primary} ({$primaryResult['error']}) et sur le secours {$secondary} ({$secondaryResult['error']})."
        ], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    http_response_code($primaryResult['httpCode'] ?: 502);
    echo json_encode(['error' => $primaryResult['error']], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// ============================================================================
// 10. ACTION "SEND_REPORT" : ENVOI DU RAPPORT (.MD OU .PDF) PAR E-MAIL + CCI
// ============================================================================
if ($action === 'send_report' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $rawInput = file_get_contents('php://input');
    $payload = $rawInput ? json_decode($rawInput, true) : null;

    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['error' => 'Données de requête invalides (corps JSON vide ou bloqué par ModSecurity).']);
        exit;
    }

    $recipientEmail = trim((string)($payload['recipientEmail'] ?? ''));
    if (
        $recipientEmail === '' ||
        preg_match('/[\r\n]/', $recipientEmail) ||
        filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) === false
    ) {
        http_response_code(400);
        echo json_encode(['error' => 'Veuillez renseigner une adresse e-mail valide.']);
        exit;
    }

    $format = strtolower(trim((string)($payload['format'] ?? 'pdf')));
    if (!in_array($format, ['md', 'pdf'], true)) {
        http_response_code(400);
        echo json_encode(['error' => 'Format de rapport non pris en charge (md ou pdf uniquement).']);
        exit;
    }

    $fileBase64 = (string)($payload['fileBase64'] ?? '');
    if ($fileBase64 === '' || base64_decode($fileBase64, true) === false) {
        http_response_code(400);
        echo json_encode(['error' => 'Contenu du rapport manquant ou corrompu.']);
        exit;
    }

    if (strlen($fileBase64) > 8388608) {
        http_response_code(413);
        echo json_encode(['error' => 'Le fichier généré dépasse la taille maximale autorisée (6 Mo).']);
        exit;
    }

    $rawFilename = (string)($payload['filename'] ?? ("audit-seo-geo." . $format));
    $safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($rawFilename));
    if ($safeFilename === '' || $safeFilename === '.' || $safeFilename === '..') {
        $safeFilename = 'audit-seo-geo.' . $format;
    }

    $lang = strtolower(trim((string)($payload['lang'] ?? 'fr')));
    if (!in_array($lang, ['fr', 'en', 'es'], true)) {
        $lang = 'fr';
    }

    $defaultAuditedLabel = $lang === 'en' ? 'Audited website' : ($lang === 'es' ? 'Sitio analizado' : 'Site analysé');
    $defaultSectionsLabel = $lang === 'en' ? 'Full audit' : ($lang === 'es' ? 'Auditoría completa' : 'Audit complet');

    $auditedUrl  = trim((string)($payload['auditedUrl'] ?? $defaultAuditedLabel));
    $globalScore = (string)($payload['globalScore'] ?? '--');
    $sections    = is_array($payload['selectedSections'] ?? null) ? $payload['selectedSections'] : [];
    $sectionsStr = !empty($sections) ? implode(', ', array_map('strval', $sections)) : $defaultSectionsLabel;

    $mimeType    = $format === 'pdf' ? 'application/pdf' : 'text/markdown; charset=UTF-8';
    $formatLabel = strtoupper($format);

    if ($lang === 'en') {
        $subject = "Your SEO & GEO Audit Report (.{$formatLabel}) — {$auditedUrl}";
        $textBody = implode("\n", [
            "Hello,",
            "",
            "Please find attached your SEO & GEO audit report in .{$formatLabel} format, generated via SEO & GEO Studio IA (https://sowaz.fr).",
            "",
            "--- Audit Summary ---",
            "• Audited URL: {$auditedUrl}",
            "• Global Score: {$globalScore}/100",
            "• Included Modules: {$sectionsStr}",
            "• Recipient: {$recipientEmail}",
            "",
            "Need help implementing these SEO, GEO or web redesign optimizations?",
            "Let's discuss your project: https://sowaz.fr",
            "",
            "Best regards,",
            "The sowaz.fr Team — Web, SEO & AI Agency",
            "https://sowaz.fr"
        ]);
        $successMessage = "Report .{$formatLabel} sent to {$recipientEmail} (Bcc copy to {$REPORT_BCC_EMAIL}).";
    } elseif ($lang === 'es') {
        $subject = "Tu informe de auditoría SEO y GEO (.{$formatLabel}) — {$auditedUrl}";
        $textBody = implode("\n", [
            "Hola,",
            "",
            "Adjunto encontrarás tu informe de auditoría SEO y GEO en formato .{$formatLabel}, generado con SEO & GEO Studio IA (https://sowaz.fr).",
            "",
            "--- Resumen de la auditoría ---",
            "• URL analizada: {$auditedUrl}",
            "• Puntuación global: {$globalScore}/100",
            "• Módulos incluidos: {$sectionsStr}",
            "• Destinatario: {$recipientEmail}",
            "",
            "¿Necesitas ayuda para implementar estas optimizaciones SEO, GEO o rediseñar tu web?",
            "Hablemos de tu proyecto: https://sowaz.fr",
            "",
            "Saludos cordiales,",
            "El equipo de sowaz.fr — Agencia Web, SEO e IA",
            "https://sowaz.fr"
        ]);
        $successMessage = "Informe .{$formatLabel} enviado a {$recipientEmail} (copia oculta a {$REPORT_BCC_EMAIL}).";
    } else {
        $subject = "Votre rapport d'audit SEO & GEO (.{$formatLabel}) — {$auditedUrl}";
        $textBody = implode("\n", [
            "Bonjour,",
            "",
            "Veuillez trouver en pièce jointe votre rapport d'audit SEO & GEO au format .{$formatLabel}, généré via SEO & GEO Studio IA (https://sowaz.fr).",
            "",
            "--- Récapitulatif de l'audit ---",
            "• URL analysée : {$auditedUrl}",
            "• Score global : {$globalScore}/100",
            "• Modules inclus : {$sectionsStr}",
            "• Destinataire : {$recipientEmail}",
            "",
            "Besoin d'un accompagnement pour déployer ces optimisations SEO, GEO ou refondre votre site web ?",
            "Échangeons sur votre projet : https://sowaz.fr",
            "",
            "Cordialement,",
            "L'équipe sowaz.fr — Agence Web, SEO & IA",
            "https://sowaz.fr"
        ]);
        $successMessage = "Rapport .{$formatLabel} envoyé à {$recipientEmail} (avec copie CCI à {$REPORT_BCC_EMAIL}).";
    }

    try {
        dispatchAuditEmail($mailConfig, [
            'toEmail'    => $recipientEmail,
            'subject'    => $subject,
            'textBody'   => $textBody,
            'attachment' => [
                'filename' => $safeFilename,
                'mime'     => $mimeType,
                'base64'   => $fileBase64
            ]
        ]);

        echo json_encode([
            'ok'      => true,
            'message' => $successMessage
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'ok'    => false,
            'error' => $e->getMessage()
        ]);
    }
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Action non reconnue. Mettez à jour proxy.php sur votre serveur avec la version V2.6.0.']);