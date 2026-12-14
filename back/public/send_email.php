<?php
/**
 * send_email.php — Mont Passot (Nosy Be, Madagascar)
 *
 * PROVISOIRE (étape 1) : sera remplacé par le formulaire de contact géré par Laravel.
 * Les identifiants SMTP sont lus dans back/.env (MAIL_*).
 *
 * Reçoit les formulaires du site (JSON ou POST classique) et les envoie
 * par SMTP avec les identifiants du fichier .env.
 *
 * Réponse JSON :
 *   { success: true,  code: "sent" }
 *   { success: false, code: "validation", errors: { champ: "required|email|too_short|too_long" } }
 *   { success: false, code: "rate_limited" | "send_failed" | "config" | "bad_request" | "method" }
 *
 * Ajouter un formulaire : ajouter une entrée dans $FORMS ci-dessous,
 * puis mettre data-form-type="<clé>" sur la balise <form>.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
date_default_timezone_set('Indian/Antananarivo');

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

/* ------------------------------------------------------------------ */
/* Outils                                                              */
/* ------------------------------------------------------------------ */

function respond($status, array $payload)
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function logMsg($message)
{
    error_log('[MONT PASSOT] ' . $message);
}

/** Lit un fichier .env (KEY=VALUE, # commentaires, guillemets optionnels). */
function loadEnv($path)
{
    $env = [];
    if (!is_readable($path)) return $env;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        list($key, $value) = explode('=', $line, 2);
        $key   = trim($key);
        $value = trim($value);
        $len   = strlen($value);
        if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        $env[$key] = $value;
    }
    return $env;
}

/** Supprime tout retour à la ligne (anti injection d'en-têtes). */
function oneLine($value)
{
    return trim(preg_replace('/[\r\n\t]+/', ' ', (string) $value));
}

/** Encode un texte pour un en-tête e-mail (RFC 2047) si besoin. */
function encodeHeader($text)
{
    $text = oneLine($text);
    if (preg_match('/[^\x20-\x7E]/', $text)) {
        return '=?UTF-8?B?' . base64_encode($text) . '?=';
    }
    return $text;
}

function formatAddress($email, $name = '')
{
    $email = oneLine($email);
    $name  = oneLine($name);
    if ($name === '') return "<{$email}>";
    if (preg_match('/[^\x20-\x7E]/', $name)) return encodeHeader($name) . " <{$email}>";
    return '"' . addcslashes($name, '"\\') . "\" <{$email}>";
}

function strLength($value)
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function esc($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/* ------------------------------------------------------------------ */
/* Formulaires acceptés                                                */
/* ------------------------------------------------------------------ */

$FORMS = [
    'contact' => [
        'title'         => 'Nouveau message de contact',
        'subject'       => 'Contact site web',
        'subject_field' => 'subject',   // champ ajouté à l'objet de l'e-mail
        'fields'        => [
            'name'    => ['label' => 'Nom',     'required' => true, 'min' => 2,  'max' => 100],
            'email'   => ['label' => 'E-mail',  'required' => true, 'type' => 'email', 'max' => 150],
            'subject' => ['label' => 'Sujet',   'required' => true, 'min' => 2,  'max' => 150],
            'message' => ['label' => 'Message', 'required' => true, 'min' => 10, 'max' => 5000, 'multiline' => true],
        ],
    ],
];

/* ------------------------------------------------------------------ */
/* Configuration                                                       */
/* ------------------------------------------------------------------ */

// .env à côté de ce fichier, ou un dossier au-dessus (hors public_html)
$env = loadEnv(__DIR__ . '/.env');
if (!$env) $env = loadEnv(dirname(__DIR__) . '/.env');

$cfg = [
    'host'       => isset($env['MAIL_HOST']) ? $env['MAIL_HOST'] : '',
    'port'       => isset($env['MAIL_PORT']) ? (int) $env['MAIL_PORT'] : 465,
    'encryption' => strtolower(isset($env['MAIL_ENCRYPTION']) ? $env['MAIL_ENCRYPTION'] : 'ssl'),
    'username'   => isset($env['MAIL_USERNAME']) ? $env['MAIL_USERNAME'] : '',
    'password'   => isset($env['MAIL_PASSWORD']) ? $env['MAIL_PASSWORD'] : '',
    'from'       => isset($env['MAIL_FROM_ADDRESS']) ? $env['MAIL_FROM_ADDRESS'] : '',
    'from_name'  => isset($env['MAIL_FROM_NAME']) ? $env['MAIL_FROM_NAME'] : 'Mont Passot',
    'to'         => isset($env['MAIL_TO_ADDRESS']) ? $env['MAIL_TO_ADDRESS'] : '',
    'to_name'    => isset($env['MAIL_TO_NAME']) ? $env['MAIL_TO_NAME'] : 'Mont Passot',
    'debug'      => isset($env['APP_DEBUG']) && strtolower($env['APP_DEBUG']) === 'true',
];
if ($cfg['from'] === '') $cfg['from'] = $cfg['username'];

/* ------------------------------------------------------------------ */
/* Requête                                                             */
/* ------------------------------------------------------------------ */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['success' => false, 'code' => 'method', 'message' => 'Méthode non autorisée.']);
}

if (!$cfg['host'] || !$cfg['username'] || !$cfg['password'] || !$cfg['to']
    || !filter_var($cfg['to'], FILTER_VALIDATE_EMAIL)) {
    logMsg('Configuration .env incomplète ou introuvable.');
    respond(500, ['success' => false, 'code' => 'config', 'message' => 'Configuration e-mail incomplète.']);
}

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) $data = $_POST;
if (!is_array($data) || !$data) {
    respond(400, ['success' => false, 'code' => 'bad_request', 'message' => 'Requête vide.']);
}

// Pot de miel anti-robot : champ caché que seul un robot remplit
if (!empty($data['website'])) {
    respond(200, ['success' => true, 'code' => 'sent']);
}

$formType = isset($data['form_type']) ? oneLine($data['form_type']) : 'contact';
if (!isset($FORMS[$formType])) {
    respond(400, ['success' => false, 'code' => 'bad_request', 'message' => 'Type de formulaire inconnu.']);
}
$form = $FORMS[$formType];

/* ------------------------------------------------------------------ */
/* Validation                                                          */
/* ------------------------------------------------------------------ */

$values = [];
$errors = [];
foreach ($form['fields'] as $key => $rule) {
    $value = isset($data[$key]) && is_scalar($data[$key]) ? trim((string) $data[$key]) : '';
    if (empty($rule['multiline'])) $value = oneLine($value);
    $len = strLength($value);

    if ($value === '') {
        if (!empty($rule['required'])) $errors[$key] = 'required';
    } elseif (isset($rule['type']) && $rule['type'] === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
        $errors[$key] = 'email';
    } elseif (isset($rule['min']) && $len < $rule['min']) {
        $errors[$key] = 'too_short';
    } elseif (isset($rule['max']) && $len > $rule['max']) {
        $errors[$key] = 'too_long';
    }
    $values[$key] = $value;
}

if ($errors) {
    respond(422, [
        'success' => false,
        'code'    => 'validation',
        'errors'  => $errors,
        'message' => 'Veuillez corriger les champs indiqués.',
    ]);
}

/* ------------------------------------------------------------------ */
/* Limite d'envoi : 8 messages / 10 minutes / adresse IP               */
/* ------------------------------------------------------------------ */

$ip       = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
$rateFile = sys_get_temp_dir() . '/montpassot_rl_' . md5($ip);
$now      = time();
$hits     = [];
if (is_readable($rateFile)) {
    $hits = json_decode((string) file_get_contents($rateFile), true) ?: [];
    $hits = array_values(array_filter($hits, function ($t) use ($now) { return $t > $now - 600; }));
}
if (count($hits) >= 8) {
    respond(429, ['success' => false, 'code' => 'rate_limited', 'message' => 'Trop de messages envoyés. Réessayez dans quelques minutes.']);
}

/* ------------------------------------------------------------------ */
/* Contenu de l'e-mail                                                 */
/* ------------------------------------------------------------------ */

$visitorEmail = isset($values['email']) ? $values['email'] : '';
$visitorName  = isset($values['name']) ? $values['name'] : '';

$subject = $form['subject'];
if (!empty($form['subject_field']) && !empty($values[$form['subject_field']])) {
    $subject .= ' — ' . $values[$form['subject_field']];
}
if ($visitorName !== '') $subject .= ' (' . $visitorName . ')';

$dateStr = date('d/m/Y à H:i');

$rowsHtml = '';
$rowsText = '';
$longHtml = '';
foreach ($form['fields'] as $key => $rule) {
    $value = $values[$key];
    if ($value === '') continue;
    if (!empty($rule['multiline'])) {
        $longHtml .= "<tr><td colspan='2' style='padding:18px 0 6px;font:600 12px Arial,sans-serif;color:#1f5e4a;text-transform:uppercase;letter-spacing:1px;'>" . esc($rule['label']) . "</td></tr>"
                   . "<tr><td colspan='2' style='padding:16px 18px;background:#f0f7f3;border-left:4px solid #4ade80;border-radius:6px;font:15px/1.7 Arial,sans-serif;color:#0d1f1a;'>" . nl2br(esc($value)) . "</td></tr>";
        $rowsText .= "\n" . $rule['label'] . " :\n" . $value . "\n";
    } else {
        $display = (isset($rule['type']) && $rule['type'] === 'email')
            ? "<a href='mailto:" . esc($value) . "' style='color:#1f5e4a;'>" . esc($value) . "</a>"
            : esc($value);
        $rowsHtml .= "<tr><td style='padding:8px 12px 8px 0;font:600 14px Arial,sans-serif;color:#1f5e4a;white-space:nowrap;vertical-align:top;'>" . esc($rule['label']) . " :</td>"
                   . "<td style='padding:8px 0;font:14px Arial,sans-serif;color:#0d1f1a;'>" . $display . "</td></tr>";
        $rowsText .= $rule['label'] . ' : ' . $value . "\n";
    }
}
$rowsHtml .= "<tr><td style='padding:8px 12px 8px 0;font:600 14px Arial,sans-serif;color:#1f5e4a;white-space:nowrap;'>Reçu le :</td>"
           . "<td style='padding:8px 0;font:14px Arial,sans-serif;color:#0d1f1a;'>" . esc($dateStr) . "</td></tr>";
$rowsText .= 'Reçu le : ' . $dateStr . "\n";

$replyButton = $visitorEmail !== ''
    ? "<p style='text-align:center;margin:28px 0 0;'><a href='mailto:" . esc($visitorEmail) . "?subject=" . rawurlencode('Re: ' . $subject) . "' style='display:inline-block;background:#4ade80;color:#0d1f1a;padding:13px 30px;border-radius:8px;font:700 14px Arial,sans-serif;text-decoration:none;'>Répondre à " . esc($visitorName ?: $visitorEmail) . "</a></p>"
    : '';

$htmlBody = "<!DOCTYPE html><html lang='fr'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>" . esc($form['title']) . "</title></head>"
    . "<body style='margin:0;padding:0;background:#e8efeb;'>"
    . "<table role='presentation' width='100%' cellpadding='0' cellspacing='0' style='background:#e8efeb;padding:24px 12px;'><tr><td align='center'>"
    . "<table role='presentation' width='100%' cellpadding='0' cellspacing='0' style='max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;'>"
    . "<tr><td style='background:#0d1f1a;padding:30px 28px;text-align:center;border-bottom:4px solid #d9a441;'>"
    . "<div style='font:700 12px Arial,sans-serif;letter-spacing:3px;color:#4ade80;text-transform:uppercase;'>Mont Passot · Nosy Be</div>"
    . "<h1 style='margin:10px 0 0;font:700 22px Arial,sans-serif;color:#ffffff;'>" . esc($form['title']) . "</h1>"
    . "</td></tr>"
    . "<tr><td style='padding:28px;'>"
    . "<table role='presentation' width='100%' cellpadding='0' cellspacing='0'>" . $rowsHtml . $longHtml . "</table>"
    . $replyButton
    . "</td></tr>"
    . "<tr><td style='background:#f0f7f3;padding:18px 28px;text-align:center;font:12px/1.6 Arial,sans-serif;color:#6b8d7d;'>"
    . "Message envoyé depuis le formulaire du site Mont Passot<br>Mont Passot — Nosy Be, Madagascar · +261 32 03 316 56"
    . "</td></tr>"
    . "</table></td></tr></table></body></html>";

$textBody = $form['title'] . "\n" . str_repeat('=', 40) . "\n\n" . $rowsText
          . "\n--\nMont Passot — Nosy Be, Madagascar\n";

/* ------------------------------------------------------------------ */
/* Client SMTP                                                         */
/* ------------------------------------------------------------------ */

class SmtpMailer
{
    private $socket;
    private $cfg;
    public  $lastError = '';

    public function __construct(array $cfg)
    {
        $this->cfg = $cfg;
    }

    private function read()
    {
        $response = '';
        while (($line = fgets($this->socket, 1024)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $response;
    }

    private function command($cmd, $expected, $label = null)
    {
        if ($cmd !== null) fwrite($this->socket, $cmd . "\r\n");
        $response = $this->read();
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, (array) $expected, true)) {
            $step = $label ?: ($cmd !== null ? strtok($cmd, ' ') : 'CONNEXION');
            throw new RuntimeException("SMTP {$step} : " . trim($response ?: 'pas de réponse du serveur'));
        }
        return $response;
    }

    public function send($to, $toName, $replyTo, $replyName, $subject, $html, $text)
    {
        $c = $this->cfg;
        try {
            $context = stream_context_create(['ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
                'peer_name'        => $c['host'],
            ]]);
            $scheme = $c['encryption'] === 'ssl' ? 'ssl' : 'tcp';
            $this->socket = @stream_socket_client(
                "{$scheme}://{$c['host']}:{$c['port']}", $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $context
            );
            if (!$this->socket) {
                throw new RuntimeException("Connexion à {$c['host']}:{$c['port']} impossible : {$errstr} ({$errno})");
            }
            stream_set_timeout($this->socket, 20);

            $helo = isset($_SERVER['SERVER_NAME']) && $_SERVER['SERVER_NAME'] !== '' ? $_SERVER['SERVER_NAME'] : 'localhost';
            $helo = preg_replace('/[^A-Za-z0-9.\-]/', '', $helo) ?: 'localhost';

            $this->command(null, 220);
            $this->command("EHLO {$helo}", 250);

            if ($c['encryption'] === 'tls') {
                $this->command('STARTTLS', 220);
                $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) $crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                if (!stream_socket_enable_crypto($this->socket, true, $crypto)) {
                    throw new RuntimeException('Échec de STARTTLS');
                }
                $this->command("EHLO {$helo}", 250);
            }

            $this->command('AUTH LOGIN', 334);
            $this->command(base64_encode($c['username']), 334, 'AUTH (identifiant)');
            $this->command(base64_encode($c['password']), 235, 'AUTH (mot de passe)');

            $this->command('MAIL FROM:<' . oneLine($c['from']) . '>', 250);
            $this->command('RCPT TO:<' . oneLine($to) . '>', [250, 251]);
            $this->command('DATA', 354);

            $fromDomain = substr(strrchr($c['from'], '@'), 1) ?: 'localhost';
            $boundary   = 'mp_' . bin2hex(random_bytes(12));

            $headers = [
                'Date: ' . date('r'),
                'From: ' . formatAddress($c['from'], $c['from_name']),
                'To: ' . formatAddress($to, $toName),
                'Subject: ' . encodeHeader($subject),
                'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $fromDomain . '>',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
                'X-Mailer: MontPassot-Site',
            ];
            if ($replyTo) $headers[] = 'Reply-To: ' . formatAddress($replyTo, $replyName);

            $message = implode("\r\n", $headers) . "\r\n\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . rtrim(chunk_split(base64_encode($text), 76, "\r\n")) . "\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . rtrim(chunk_split(base64_encode($html), 76, "\r\n")) . "\r\n"
                . "--{$boundary}--";

            // Point en début de ligne doublé (RFC 5321)
            $message = preg_replace('/^\./m', '..', $message);

            $this->command($message . "\r\n.", 250, 'DATA (contenu)');
            fwrite($this->socket, "QUIT\r\n");
            fclose($this->socket);
            return true;
        } catch (Exception $e) {
            $this->lastError = $e->getMessage();
            if (is_resource($this->socket)) fclose($this->socket);
            return false;
        }
    }
}

/* ------------------------------------------------------------------ */
/* Envoi                                                               */
/* ------------------------------------------------------------------ */

$mailer = new SmtpMailer($cfg);
$sent   = $mailer->send(
    $cfg['to'], $cfg['to_name'],
    $visitorEmail, $visitorName,
    $subject, $htmlBody, $textBody
);

if ($sent) {
    $hits[] = $now;
    @file_put_contents($rateFile, json_encode($hits), LOCK_EX);
    logMsg("Formulaire [{$formType}] envoyé.");
    respond(200, ['success' => true, 'code' => 'sent', 'message' => 'Message envoyé avec succès.']);
}

logMsg("Formulaire [{$formType}] ÉCHEC : " . $mailer->lastError);
$payload = ['success' => false, 'code' => 'send_failed', 'message' => "L'envoi a échoué. Réessayez ou contactez-nous directement."];
if ($cfg['debug']) $payload['debug'] = $mailer->lastError;
respond(502, $payload);
