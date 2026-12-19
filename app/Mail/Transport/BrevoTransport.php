<?php

declare(strict_types=1);

namespace App\Mail\Transport;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\HttpClientException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Symfony Mailer transport backed by Brevo's transactional email API.
 *
 * Registered as the `brevo` mail transport (see {@see \App\Providers\FoundationServiceProvider}),
 * so setting `MAIL_MAILER=brevo` routes every `Mail::send()` / Mailable / mailed
 * notification through Brevo with no other code changes. For lower-level control
 * (templates, tags, queued one-off sends) the Brevo notification channel remains
 * available.
 */
final class BrevoTransport extends AbstractTransport
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $key,
        private readonly string $endpoint,
    ) {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'brevo';
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        try {
            $response = $this->http
                ->withHeaders([
                    'api-key' => $this->key,
                    'accept' => 'application/json',
                ])
                ->connectTimeout(10)
                ->timeout(15)
                ->asJson()
                ->post($this->endpoint, $this->payload($email, $message->getEnvelope()))
                ->throw();
        } catch (HttpClientException $exception) {
            throw new TransportException(sprintf('Unable to send email through Brevo: %s', $exception->getMessage()), $exception->getCode(), previous: $exception);
        }

        if (is_string($messageId = $response->json('messageId'))) {
            $message->setMessageId($messageId);
        }
    }

    /**
     * Build the Brevo `POST /v3/smtp/email` payload from the Symfony message.
     *
     * @return array<string, mixed>
     */
    private function payload(Email $email, Envelope $envelope): array
    {
        return array_filter([
            'sender' => $this->sender($email, $envelope),
            'to' => $this->addresses($email->getTo()),
            'cc' => $this->addresses($email->getCc()),
            'bcc' => $this->addresses($email->getBcc()),
            'replyTo' => $this->address($email->getReplyTo()[0] ?? null),
            'subject' => $email->getSubject(),
            'htmlContent' => $email->getHtmlBody(),
            'textContent' => $email->getTextBody(),
            'headers' => $this->headers($email),
            'attachment' => $this->attachments($email),
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * @return array{email: string, name?: string}
     */
    private function sender(Email $email, Envelope $envelope): array
    {
        $from = $email->getFrom()[0] ?? $envelope->getSender();

        return $this->address($from) ?? ['email' => (string) config('mail.from.address')];
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return array<int, array{email: string, name?: string}>
     */
    private function addresses(array $addresses): array
    {
        return array_values(array_filter(array_map(
            $this->address(...),
            $addresses,
        )));
    }

    /**
     * @return array{email: string, name?: string}|null
     */
    private function address(?Address $address): ?array
    {
        if (! $address instanceof Address) {
            return null;
        }

        $contact = ['email' => $address->getAddress()];

        if ($address->getName() !== '') {
            $contact['name'] = $address->getName();
        }

        return $contact;
    }

    /**
     * Forward only custom `X-*` headers; Brevo derives the sender, recipients,
     * subject and MIME structure itself from the dedicated payload fields.
     *
     * @return array<string, string>
     */
    private function headers(Email $email): array
    {
        $headers = [];

        foreach ($email->getHeaders()->all() as $header) {
            if (str_starts_with(mb_strtolower($header->getName()), 'x-')) {
                $headers[$header->getName()] = $header->getBodyAsString();
            }
        }

        return $headers;
    }

    /**
     * @return array<int, array{name: string, content: string}>
     */
    private function attachments(Email $email): array
    {
        $attachments = [];

        foreach ($email->getAttachments() as $attachment) {
            $attachments[] = [
                'name' => $this->attachmentName($attachment),
                'content' => base64_encode($attachment->getBody()),
            ];
        }

        return $attachments;
    }

    private function attachmentName(DataPart $attachment): string
    {
        return $attachment->getFilename()
            ?? $attachment->getName()
            ?? 'attachment';
    }
}
