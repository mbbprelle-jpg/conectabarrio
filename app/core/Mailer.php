<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

/**
 * Envío de correo vía SMTP (PHPMailer).
 * Brevo: smtp-relay.brevo.com:587, SMTP_USER = login @smtp-brevo.com,
 * SMTP_PASS = clave SMTP secreta. SMTP_FROM_EMAIL debe estar verificado en Brevo.
 */
class Mailer
{
    public static function isConfigured(): bool
    {
        return SMTP_HOST !== '' && SMTP_USER !== '' && SMTP_PASS !== '';
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public static function send(string $to, string $subject, string $htmlBody, ?string $replyTo = null, ?string $bcc = null): array
    {
        if (!self::isConfigured()) {
            return ['ok' => false, 'error' => 'SMTP no configurado (SMTP_HOST, SMTP_USER, SMTP_PASS).'];
        }

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Correo destinatario inválido.'];
        }

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->Port = SMTP_PORT;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USER;
            $mail->Password = SMTP_PASS;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;

            if (SMTP_ENCRYPTION === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif (SMTP_ENCRYPTION === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPAutoTLS = false;
                $mail->SMTPSecure = false;
            }

            $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
            if ($replyTo !== null && $replyTo !== '') {
                $mail->addReplyTo($replyTo);
            }
            $mail->addAddress($to);
            if ($bcc !== null && $bcc !== '' && strcasecmp($bcc, $to) !== 0 && filter_var($bcc, FILTER_VALIDATE_EMAIL)) {
                $mail->addBCC($bcc);
            }
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = strip_tags($htmlBody);

            $mail->send();
            return ['ok' => true];
        } catch (MailerException $e) {
            return ['ok' => false, 'error' => $mail->ErrorInfo ?: $e->getMessage()];
        }
    }

    /**
     * Un solo envío: el destinatario visible es el remitente y el resto va en copia oculta.
     *
     * @param string[] $ocultos
     * @return array{ok: bool, error?: string, enviados?: int, resultados?: array<string, array{ok: bool, error?: string}>}
     */
    public static function sendOculto(string $subject, string $htmlBody, array $ocultos): array
    {
        if (!self::isConfigured()) {
            return ['ok' => false, 'error' => 'SMTP no configurado (SMTP_HOST, SMTP_USER, SMTP_PASS).'];
        }
        $destinos = [];
        foreach ($ocultos as $correo) {
            $correo = trim((string)$correo);
            if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                $destinos[mb_strtolower($correo, 'UTF-8')] = $correo;
            }
        }
        $destinos = array_values($destinos);
        if ($destinos === []) {
            return ['ok' => false, 'error' => 'No hay destinatarios válidos.'];
        }

        $enviados = 0;
        $ultimoError = '';
        $resultados = [];
        foreach (array_chunk($destinos, 40) as $grupo) {
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = SMTP_HOST;
                $mail->Port = SMTP_PORT;
                $mail->SMTPAuth = true;
                $mail->Username = SMTP_USER;
                $mail->Password = SMTP_PASS;
                $mail->CharSet = PHPMailer::CHARSET_UTF8;
                if (SMTP_ENCRYPTION === 'ssl') {
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                } elseif (SMTP_ENCRYPTION === 'tls') {
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                } else {
                    $mail->SMTPAutoTLS = false;
                    $mail->SMTPSecure = false;
                }
                $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
                $mail->addAddress(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
                foreach ($grupo as $correo) {
                    if (strcasecmp($correo, SMTP_FROM_EMAIL) !== 0) {
                        $mail->addBCC($correo);
                    }
                }
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body = $htmlBody;
                $mail->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $htmlBody)), ENT_QUOTES, 'UTF-8'));
                $mail->send();
                $enviados += count($grupo);
                foreach ($grupo as $correo) {
                    $resultados[mb_strtolower($correo, 'UTF-8')] = ['ok' => true];
                }
            } catch (MailerException $e) {
                $ultimoError = $mail->ErrorInfo ?: $e->getMessage();
                foreach ($grupo as $correo) {
                    $resultados[mb_strtolower($correo, 'UTF-8')] = ['ok' => false, 'error' => $ultimoError];
                }
            }
        }
        if ($enviados === 0) {
            return [
                'ok' => false,
                'error' => $ultimoError !== '' ? $ultimoError : 'No se pudo enviar.',
                'enviados' => 0,
                'resultados' => $resultados,
            ];
        }
        $out = ['ok' => true, 'enviados' => $enviados, 'resultados' => $resultados];
        if ($ultimoError !== '') {
            $out['error'] = $ultimoError;
        }
        return $out;
    }
}
