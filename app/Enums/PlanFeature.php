<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Features a plan can switch on.
 */
enum PlanFeature: string
{
    case Sms = 'sms';
    case Whatsapp = 'whatsapp';
    case Reports = 'reports';
    case CustomBranding = 'custom_branding';
    case AiChat = 'ai_chat';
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
            self::AiChat => 'AI chat',
            self::AiVoice => 'AI voice',
        };
    }

    public function isAvailable(): bool
    {
        return true;
    }
}
