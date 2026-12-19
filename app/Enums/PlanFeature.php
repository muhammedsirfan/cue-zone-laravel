<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Features a plan can switch on. AI voice is listed so plans can carry it, but
 * it stays locked until the AI voice phase ships.
 */
enum PlanFeature: string
{
    case Sms = 'sms';
    case Whatsapp = 'whatsapp';
    case Reports = 'reports';
    case CustomBranding = 'custom_branding';
    case AiVoice = 'ai_voice';

    /**
     * @return list<array{label: string, value: string, disabled: bool}>
     */
    public static function options(): array
    {
        return array_map(fn (self $feature): array => [
            'label' => $feature->label(),
            'value' => $feature->value,
            'disabled' => ! $feature->isAvailable(),
        ], self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Sms => 'SMS notifications',
            self::Whatsapp => 'WhatsApp notifications',
            self::Reports => 'Reports',
            self::CustomBranding => 'Custom branding',
            self::AiVoice => 'AI voice (coming later)',
        };
    }

    public function isAvailable(): bool
    {
        return $this !== self::AiVoice;
    }
}
