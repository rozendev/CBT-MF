<?php

declare(strict_types=1);

namespace App\Libraries\WordImport\RichContent;

/**
 * Explicit per-node result DTO for OMML equation conversion.
 * Never throws; forces callers to handle converted, bypassed, and failed states explicitly.
 */
final class OmmlConversionResult
{
    public const STATUS_CONVERTED         = 'converted';
    public const STATUS_BYPASSED_DISABLED = 'bypassed_disabled';
    public const STATUS_FAILED            = 'failed';

    public function __construct(
        public readonly string $status,
        public readonly string $mathml,
        public readonly string $linearText,
        public readonly ?string $reasonCode = null,
        public readonly ?string $reasonMessage = null,
    ) {
    }

    public static function converted(string $mathml, string $linearText): self
    {
        return new self(self::STATUS_CONVERTED, $mathml, $linearText, null, null);
    }

    public static function bypassedDisabled(string $linearText): self
    {
        return new self(self::STATUS_BYPASSED_DISABLED, '', $linearText, null, null);
    }

    public static function failed(string $reasonCode, string $reasonMessage, string $linearText = ''): self
    {
        return new self(self::STATUS_FAILED, '', $linearText, $reasonCode, $reasonMessage);
    }

    public function isConverted(): bool
    {
        return $this->status === self::STATUS_CONVERTED;
    }
}
