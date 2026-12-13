<?php
/**
 * SEO & GEO Studio IA — Relais Serveur PHP Sécurisé (V2.4.1)
 * Propulsé par sowaz.fr (https://sowaz.fr)
 *
 * Fonctionnalités :
 * - Bascule automatique (Failover) entre Google AI Studio (Gemini) et Groq Cloud
 *   dès qu'un quota est atteint (HTTP 429) ou qu'un projet est restreint (HTTP 403).
 * - Authentification Google AI Studio via en-tête x-goog-api-key + Referer domaine.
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
$GROQ_MODEL     = 'llama-3.3-70b-versatile';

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
    if ($provider === 'groq') {
        return trim($groqKey) !== '' && strpos($groqKey, 'COLLEZ_') === false;
    }
    return trim($geminiKey) !== '' && strpos($geminiKey, 'COLLEZ_') === false;
}

function executeGeminiRequest(string $apiKey, string $model, string $systemPrompt, string $userPrompt, bool $expectJson, bool $useGoogleSearch): array
{
    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
    $apiBody = [
        'contents' => [
            ['parts' => [['text' => $userPrompt]]]
        ],
        'systemInstruction' => [
            'parts' => [['text' => $systemPrompt]]
        ]
    ];

    if ($useGoogleSearch) {
        $apiBody['tools'] = [['google_search' => new stdClass()]];
    } elseif ($expectJson) {
        $apiBody['generationConfig'] = ['responseMimeType' => 'application/json'];
    }

    $serverHost = explode(':', $_SERVER['HTTP_HOST'] ?? 'audit.sowaz.fr')[0] ?: 'audit.sowaz.fr';

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($apiBody),
        CURLOPT_TIMEOUT        => 35,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . trim($apiKey),
            'Referer: https://' . $serverHost . '/'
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
    $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';

    if ($httpCode !== 200 || $text === '') {
        $rawMsg = $decoded['error']['message'] ?? ('Erreur API Gemini HTTP ' . $httpCode);
        if (stripos($rawMsg, 'Permission denied on the service') !== false || $httpCode === 403) {
            $rawMsg = "Google AI Studio refuse l'accès au projet (HTTP 403 : Permission denied on the service). "
                    . "Causes fréquentes : (1) restriction 'Référent HTTP' active sur la clé dans Google Cloud Console (choisissez 'Aucune restriction'), "
                    . "(2) projet Free Tier suspendu/restreint dans AI Studio (créez un nouveau projet + nouvelle clé), ou (3) activez Groq en secours dans proxy.php.";
        }
        return ['ok' => false, 'text' => '', 'httpCode' => $httpCode ?: 502, 'error' => $rawMsg];
    }

    return ['ok' => true, 'text' => $text, 'httpCode' => 200, 'error' => ''];
}

function executeGroqRequest(string $apiKey, string $model, string $systemPrompt, string $userPrompt, bool $expectJson): array
{
    $endpoint = 'https://api.groq.com/openai/v1/chat/completions';
    $apiBody = [
        'model'       => $model,
        'messages'    => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt]
        ],
        'temperature' => 0.3
    ];
    if ($expectJson) {
        $apiBody['response_format'] = ['type' => 'json_object'];
    }

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($apiBody),
        CURLOPT_TIMEOUT        => 35,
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

    if ($httpCode !== 200 || $text === '') {
        $msg = $decoded['error']['message'] ?? ('Erreur API Groq HTTP ' . $httpCode);
        return ['ok' => false, 'text' => '', 'httpCode' => $httpCode ?: 502, 'error' => $msg];
    }

    return ['ok' => true, 'text' => $text, 'httpCode' => 200, 'error' => ''];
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
        'version'         => '2.4.1',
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
        $sampleMd = "# Test de pièce jointe SEO & GEO Studio IA (V2.4.1)\n\nSi vous lisez ce fichier `.md` en pièce jointe, le formatage MIME fonctionne parfaitement.";
        dispatchAuditEmail($mailConfig, [
            'toEmail'    => $testTo,
            'subject'    => 'Test pièce jointe — SEO & GEO Studio IA (sowaz.fr)',
            'textBody'   => "Bonjour,\n\nCeci est un e-mail de test confirmant que votre relais proxy.php (V2.4.1) expédie bien le texte et la pièce jointe avec copie CCI vers {$REPORT_BCC_EMAIL}.\n\nMode utilisé : " . ($SMTP_HOST !== '' ? "SMTP Authentifié ({$SMTP_HOST})" : "mail() natif PHP"),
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
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; SowazAuditBot/2.4; +https://sowaz.fr)',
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
// 9. ACTION "AI" : APPEL SÉCURISÉ AVEC BASCULE AUTOMATIQUE (FAILOVER V2.4)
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
                'modelUsed'         => $primary === 'groq' ? $GROQ_MODEL : $GEMINI_MODEL,
                'failoverTriggered' => false
            ]);
            exit;
        }
    }

    // Bascule automatique sur le fournisseur secondaire (HTTP 429 quota, HTTP 403 projet restreint, 503 ou réseau)
    if ($ENABLE_AI_FAILOVER && $hasSecondaryKey) {
        $secondaryResult = $runProvider($secondary);
        if ($secondaryResult['ok']) {
            echo json_encode([
                'text'              => $secondaryResult['text'],
                'providerUsed'      => $secondary,
                'modelUsed'         => $secondary === 'groq' ? $GROQ_MODEL : $GEMINI_MODEL,
                'failoverTriggered' => true,
                'primaryError'      => $primaryResult['error']
            ]);
            exit;
        }

        http_response_code($secondaryResult['httpCode'] ?: 502);
        echo json_encode([
            'error' => "Échec sur {$primary} ({$primaryResult['error']}) et sur le secours {$secondary} ({$secondaryResult['error']})."
        ]);
        exit;
    }

    http_response_code($primaryResult['httpCode'] ?: 502);
    echo json_encode(['error' => $primaryResult['error']]);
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

    $auditedUrl  = trim((string)($payload['auditedUrl'] ?? 'Site analysé'));
    $globalScore = (string)($payload['globalScore'] ?? '--');
    $sections    = is_array($payload['selectedSections'] ?? null) ? $payload['selectedSections'] : [];
    $sectionsStr = !empty($sections) ? implode(', ', array_map('strval', $sections)) : 'Audit complet';

    $mimeType    = $format === 'pdf' ? 'application/pdf' : 'text/markdown; charset=UTF-8';
    $formatLabel = strtoupper($format);
    $subject     = "Votre rapport d'audit SEO & GEO (.{$formatLabel}) — {$auditedUrl}";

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
            'message' => "Rapport .{$formatLabel} envoyé à {$recipientEmail} (avec copie CCI à {$REPORT_BCC_EMAIL})."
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
echo json_encode(['error' => 'Action non reconnue. Mettez à jour proxy.php sur votre serveur avec la version V2.4.1.']);
