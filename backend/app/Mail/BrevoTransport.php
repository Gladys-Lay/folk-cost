<?php

namespace App\Mail;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Envía los correos del sistema por la API de Brevo (https://api.brevo.com/v3/smtp/email)
 * usando la "clave API" de Brevo (xkeysib-...). Se activa con MAIL_MAILER=brevo en el .env.
 */
class BrevoTransport extends AbstractTransport
{
    public function __construct(private string $clave)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if ($this->clave === '') {
            throw new RuntimeException('Falta BREVO_API_KEY en el .env.');
        }

        $correo = MessageConverter::toEmail($message->getOriginalMessage());
        $remitente = $correo->getFrom()[0];

        $direcciones = fn (array $lista) => array_map(
            fn (Address $a) => array_filter(['email' => $a->getAddress(), 'name' => $a->getName() ?: null]),
            $lista
        );
        $texto = fn ($cuerpo) => is_resource($cuerpo) ? stream_get_contents($cuerpo) : $cuerpo;

        $datos = array_filter([
            'sender' => ['email' => $remitente->getAddress(), 'name' => $remitente->getName() ?: config('app.name')],
            'to' => $direcciones($correo->getTo()),
            'cc' => $direcciones($correo->getCc()) ?: null,
            'bcc' => $direcciones($correo->getBcc()) ?: null,
            'replyTo' => ($r = $correo->getReplyTo()) ? $direcciones($r)[0] : null,
            'subject' => $correo->getSubject(),
            'htmlContent' => $texto($correo->getHtmlBody()),
            'textContent' => $texto($correo->getTextBody()),
        ]);

        $respuesta = Http::withHeaders(['api-key' => $this->clave, 'accept' => 'application/json'])
            ->timeout(20)
            ->post('https://api.brevo.com/v3/smtp/email', $datos);

        if ($respuesta->failed()) {
            throw new RuntimeException('Brevo respondió '.$respuesta->status().': '.($respuesta->json('message') ?? $respuesta->body()));
        }
    }

    public function __toString(): string
    {
        return 'brevo';
    }
}
