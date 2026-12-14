<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class MailerService
{
    public function __construct(
        private MailerInterface $mailer,
        private ParameterBagInterface $params,
        private LoggerInterface $logger,
        private ParametreService $parametreService
    ) {}

    private function escape(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /** N'autorise que les liens http(s) afin d'empêcher les URL de type javascript: */
    private function isSafeUrl(?string $url): bool
    {
        if (!$url) {
            return false;
        }
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return \is_string($scheme) && \in_array(strtolower($scheme), ['http', 'https'], true);
    }

    function generateMailBody($bodyMessage, $bodyLink, $footerMessage = "")
    {
        // Le message est échappé puis les retours à la ligne sont conservés
        $safeMessage = nl2br($this->escape($bodyMessage));
        $safeFooter = $this->escape($footerMessage);
        $safeLogo = $this->escape($this->params->get('email_logo'));

        if ($this->isSafeUrl($bodyLink)) {
            $safeLink = $this->escape($bodyLink);
            $bodyButton = <<<EOF
            <a href="$safeLink" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 10px 20px; background-color: #007BFF; color: #fff; text-decoration: none; border-radius: 5px;">Cliquez ici</a>
            EOF;
        } else {
            $bodyButton = "";
        }
        return <<<HTML
               <html>
    <head>
        <style>
            body {
                font-family: Arial, sans-serif;
                background-color: #f4f4f4;
                margin:0; padding:0;
            }
            .container {
                width: 100%;
                padding: 20px 0;
                display: flex;
                justify-content: center;
            }
            .card {
                background: #ffffff;
                padding: 30px;
                border-radius: 10px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
                max-width: 500px;
                text-align: center;
            }
            h1 {
                color: #333;
            }
            p {
                color: #555;
                font-size: 16px;
            }
            .footer {
                margin-top: 20px;
                font-size: 12px;
                color: #aaa;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="card">
                <img src="$safeLogo" alt="Logo" style="width: auto; max-width: 100%; max-height: 120px; object-fit: contain;">
                <p>$safeMessage</p>
                $bodyButton
                <div class="footer">$safeFooter</div>
            </div>
        </div>
    </body>
    </html>
    HTML;
    }

    function sendEmailToUser(string|array $user_mail, $sujet, $bodyMessage, $bodyLink = null, $footerMessage = "Ce mail a été envoyé automatiquement, merci de ne pas y répondre.")
    {

        try {
            $email = (new Email())
                ->from($this->params->get('noreply'))
                ->to(...(array) $user_mail)
                ->subject('[' . $this->parametreService->getApplicationSettings()[ParametreService::NOM_APPLICATION] . '] ' . $sujet)
                ->html($this->generateMailBody($bodyMessage, $bodyLink, $footerMessage))
                ->text($bodyMessage);

            $this->mailer->send($email);
        } catch (\Exception $e) {
            $this->logger->error("Erreur lors de l'envoi de l'email à " . implode(", ", (array) $user_mail) . " : " . $e->getMessage());
        }
    }
}
