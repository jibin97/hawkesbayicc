<?php

declare(strict_types=1);

namespace App\Forms;

use App\Config\Env;
use App\Content;
use App\Contact\ContactRepository;
use App\Inquiries\InquiryRepository;
use App\Mail\SmtpMailer;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Processes a public form POST: spam checks → validation → save → email alert.
 * Returns the state the page template needs to render the form again (errors) or the success panel.
 */
final class FormHandler
{
    private const HONEYPOT        = 'website';
    private const RATE_LIMIT      = 5;    // submissions…
    private const RATE_WINDOW_MIN = 60;   // …per IP per hour

    /**
     * 'after' is the email alert, to run once the response has been sent (so slow SMTP never delays the visitor).
     *
     * @param array<string, mixed> $post
     * @return array{status: 'sent'|'invalid'|'error', values: array<string,mixed>, errors: array<string,string>, message: ?string, after: ?callable}
     */
    public static function handle(string $form, array $post, string $ip): array
    {
        $schema = Schema::get($form);
        $fields = Schema::fields($form);
        $state  = ['status' => 'invalid', 'values' => [], 'errors' => [], 'message' => null, 'after' => null];

        // ---- Spam checks. Bots get a fake success so they don't learn what tripped them. ----
        $honeypot = $post[self::HONEYPOT] ?? '';
        try {
            $token = FormToken::check($post['_token'] ?? null, $form);
        } catch (RuntimeException $e) {
            error_log("Form {$form}: " . $e->getMessage());
            $state['status']  = 'error';
            $state['message'] = "Sorry, we couldn't send your form just now. Please call us on 021 1642979.";
            return $state;
        }
        if ((is_string($honeypot) && $honeypot !== '') || !is_string($honeypot) || $token === 'too_fast') {
            return ['status' => 'sent'] + $state;
        }

        [$values, $errors] = Validator::validate($fields, $post);
        $state['values'] = $values;

        if ($token === 'invalid' || $token === 'expired') {
            $state['status']  = 'error';
            $state['message'] = 'This form expired. Please check your details and send it again.';
            return $state;
        }
        if ($errors !== []) {
            $state['errors'] = $errors;
            return $state;
        }

        // ---- Save ----
        $map    = $schema['map'];
        $ipHash = FormToken::hashIp($ip);
        try {
            $recent = $form === 'contact'
                ? ContactRepository::countRecentFromIp($ipHash, self::RATE_WINDOW_MIN)
                : InquiryRepository::countRecentFromIp($ipHash, self::RATE_WINDOW_MIN);
            if ($recent >= self::RATE_LIMIT) {
                $state['status']  = 'error';
                $state['message'] = "We've received several messages from you recently. Please call us on 021 1642979 instead.";
                return $state;
            }

            // Contact form messages have their own table; enrolments and bookings go to `inquiries`.
            $id = $form === 'contact' ? ContactRepository::create([
                'name'    => (string) $values['name'],
                'email'   => (string) $values['email'],
                'phone'   => (string) ($values['phone'] ?? ''),
                'topic'   => (string) $values['topic'],
                'message' => (string) $values['message'],
                'ip_hash' => $ipHash,
            ]) : InquiryRepository::create([
                'type'    => $form,
                'name'    => (string) $values[$map['name']],
                'email'   => (string) $values[$map['email']],
                'phone'   => isset($map['phone']) ? (string) ($values[$map['phone']] ?? '') : null,
                'subject' => ($schema['subject'])($values),
                'message' => isset($map['message']) ? (string) ($values[$map['message']] ?? '') : null,
                'details' => $values,
                'ip_hash' => $ipHash,
            ]);
        } catch (PDOException | RuntimeException $e) {
            error_log("Form {$form}: could not save inquiry: " . $e->getMessage());
            $state['status']  = 'error';
            $state['message'] = "Sorry, we couldn't send your form just now. Please try again, or call us on 021 1642979.";
            return $state;
        }

        // ---- Email alert (failure is logged and recorded, never shown to the visitor) ----
        $state['status'] = 'sent';
        $state['after']  = static function () use ($id, $form, $schema, $fields, $values): void {
            self::notify($id, $form, $schema, $fields, $values);
            if ($form === 'contact') {
                self::acknowledge($id, $values);
            }
        };

        return $state;
    }

    /**
     * @param array<string, mixed>       $schema
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed>       $values
     */
    public static function notify(int $id, string $form, array $schema, array $fields, array $values): void
    {
        $record = static function (?string $error) use ($id, $form): void {
            $form === 'contact' ? ContactRepository::recordAlert($id, $error) : InquiryRepository::recordEmail($id, $error);
        };
        // Contact form: the alert to the centre can be switched off in .env.
        if ($form === 'contact' && !Env::bool('CONTACT_NOTIFY_ENABLED', true)) {
            try {
                $record('Turned off (CONTACT_NOTIFY_ENABLED=false).');
            } catch (Throwable) {
            }
            return;
        }

        try {
            $mailer = SmtpMailer::fromEnv();
            if ($mailer === null) {
                $record('Mail not configured (MAIL_HOST empty).');
                return;
            }

            // Contact alerts go to CONTACT_NOTIFY_TO when set, otherwise to MAIL_NOTIFY_TO like the other forms.
            $to = $form === 'contact' ? trim((string) Env::get('CONTACT_NOTIFY_TO', '')) : '';
            $recipients = array_map('trim', explode(',', $to !== '' ? $to : (string) Env::get('MAIL_NOTIFY_TO', '')));
            $subject    = '[HBICC website] ' . ($schema['subject'])($values);

            $lines = ['New ' . $form . ' submission from the website.', ''];
            foreach ($fields as $f) {
                $v = $values[$f['name']] ?? '';
                if (is_array($v)) {
                    $v = $v === [] ? '—' : implode(', ', $v);
                } elseif (is_bool($v)) {
                    $v = $v ? 'Yes' : 'No';
                } elseif ($v === '') {
                    $v = '—';
                }
                $lines[] = ($f['report'] ?? $f['label']) . ":\n  " . str_replace("\n", "\n  ", (string) $v);
            }
            $appUrl = rtrim((string) Env::get('APP_URL', ''), '/');
            if ($appUrl !== '') {
                $lines[] = '';
                $lines[] = 'View in admin: ' . $appUrl . ($form === 'contact' ? '/admin/contact?id=' : '/admin/inquiry?id=') . $id;
            }

            $mailer->send($recipients, $subject, implode("\n", $lines), (string) $values[$schema['map']['email']]);
            $record(null);
        } catch (Throwable $e) {
            error_log("Form {$form} #{$id}: email alert failed: " . $e->getMessage());
            try {
                $record($e->getMessage());
            } catch (Throwable) {
                // Already logged; the inquiry itself is saved.
            }
        }
    }

    /**
     * Acknowledgement email to the person who used the contact form (CONTACT_ACK_ENABLED=true in .env).
     * It deliberately doesn't repeat their message: anyone can type any address into the form, so the email
     * must never carry text an outsider chose. Failures are logged; the message itself is already saved.
     *
     * @param array<string, mixed> $values
     */
    public static function acknowledge(int $id, array $values): void
    {
        if (!Env::bool('CONTACT_ACK_ENABLED', false)) {
            return;
        }
        try {
            $mailer = SmtpMailer::fromEnv();
            if ($mailer === null) {
                return;   // mail not configured; the admin page shows the ack as not sent
            }
            $site  = Content::get('site');
            $first = trim((string) preg_replace('/[^\p{L}\p{M}\' .-]/u', '', explode(' ', trim((string) $values['name']))[0]));
            $lines = [
                'Kia ora' . ($first !== '' ? ' ' . mb_substr($first, 0, 40) : '') . ',',
                '',
                'Thank you for contacting the ' . $site['name'] . '. We have received your message about "'
                    . $values['topic'] . '" and will get back to you as soon as we can.',
                '',
                'If it is urgent, please call us on ' . $site['contact']['phone_display'] . '.',
                '',
                'Ngā mihi,',
                $site['name'],
                rtrim((string) Env::get('APP_URL', $site['url']), '/'),
                '',
                'You are receiving this because this email address was entered in the contact form on our website.',
                'If that was not you, you can ignore this email.',
            ];
            $mailer->send([(string) $values['email']], 'We received your message: ' . $site['name'], implode("\n", $lines), $site['contact']['email']);
            ContactRepository::recordAck($id);
        } catch (Throwable $e) {
            error_log("Contact #{$id}: acknowledgement email failed: " . $e->getMessage());
        }
    }
}
