<?php
declare(strict_types=1);

namespace SuperSoft\Component\MailMerger\Site\Helper;

use Joomla\CMS\Factory;

final class Mailer
{
    public static function make(array $params, \Joomla\CMS\User\User $user, ?string $debugLogPath = null): \Joomla\CMS\Mail\Mail
    {
        $mailer = Factory::getMailer(); // Global Mail Settings

        // ➤ Δεν πειράζουμε το From αν δεν υπάρχει ρητό mail_from.
        $fromParam = (string)($params['mail_from'] ?? '');
        $fromNameParam = (string)($params['mail_from_name'] ?? '');

        if ($fromParam !== '') {
            // Αν έχει γίνει override από component (μάλλον δε θα δουλέψει)
            $name = $fromNameParam !== '' ? $fromNameParam : $mailer->FromName;
            $mailer->setSender([$fromParam, $name]);
        } else {
            // Κρατάμε ό,τι έχει ρυθμιστεί global (From & FromName από Global Configuration)
            if ($fromNameParam !== '') {
                // Μόνο το όνομα μπορούμε να το «στολίσουμε» χωρίς να αλλάξει e-mail
                $mailer->FromName = $fromNameParam;
            }
        }

        // Προαιρετικό SENDER (on-behalf).
        if (!empty($params['on_behalf_mode'])) {
            $senderEmail = (string)($params['smtp_user'] ?? '');
            if (filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
                $mailer->addCustomHeader('Sender: ' . $senderEmail);
            }
        }

        // Reply-To: πάντα του καθηγητή, για να πηγαίνουν οι απαντήσεις σωστά.
        if (filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            $mailer->addReplyTo($user->email, $user->name);
        }

        // HTML
        $mailer->isHtml(true);
        $mailer->Encoding = 'base64';

        // SMTP debug στο αρχείο (αν ζητηθεί)
        if ($debugLogPath) {
            // 2 = client+server msgs (αρκετά)
            $mailer->SMTPDebug = 2; // client & server messages
            $logFile = $debugLogPath;
            $mailer->Debugoutput = static function ($str, $level) use ($logFile) {
                @file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . "][$level] $str\n", FILE_APPEND);
            };
        }

        return $mailer;
    }

    public static function makeAlt(string $html): string
    {
        $t = preg_replace('/\s+/u', ' ', strip_tags($html));
        return trim((string)$t);
    }
}
