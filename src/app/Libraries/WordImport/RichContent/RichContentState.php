<?php

declare(strict_types=1);

namespace App\Libraries\WordImport\RichContent;

/**
 * Explicit lifecycle & per-document circuit-breaker state for Word RichContent
 * conversion (OMML -> MathML Core & reference table cell spans).
 */
final class RichContentState
{
    public const STATE_READY                   = 'ready';
    public const STATE_DISABLED_BY_CONFIG      = 'disabled_by_config';
    public const STATE_UNAVAILABLE_MISSING_EXT = 'unavailable_missing_ext';
    public const STATE_TRIPPED                 = 'tripped';

    /** @var list<string> */
    public const STATES = [
        self::STATE_READY,
        self::STATE_DISABLED_BY_CONFIG,
        self::STATE_UNAVAILABLE_MISSING_EXT,
        self::STATE_TRIPPED,
    ];

    public const DEFAULT_TRIP_THRESHOLD = 3;

    private string $baseState;
    private string $currentState;
    private int $failureCount = 0;
    private int $tripThreshold;

    public function __construct(
        ?bool $enabledOverride = null,
        ?bool $hasDomOverride = null,
        int $tripThreshold = self::DEFAULT_TRIP_THRESHOLD
    ) {
        $this->tripThreshold = max(1, $tripThreshold);

        $enabled = $enabledOverride ?? self::resolveEnvEnabled();
        $hasDom  = $hasDomOverride ?? (class_exists(\DOMDocument::class) && class_exists(\DOMXPath::class));

        if (!$enabled) {
            $this->baseState = self::STATE_DISABLED_BY_CONFIG;
        } elseif (!$hasDom) {
            $this->baseState = self::STATE_UNAVAILABLE_MISSING_EXT;
        } else {
            $this->baseState = self::STATE_READY;
        }

        $this->currentState = $this->baseState;
    }

    public static function resolveEnvEnabled(): bool
    {
        $raw = $_ENV['CBT_WORD_RICH_CONTENT']
            ?? $_SERVER['CBT_WORD_RICH_CONTENT']
            ?? getenv('CBT_WORD_RICH_CONTENT');

        if ($raw === false || $raw === null || $raw === '') {
            return true;
        }

        $normalized = strtolower(trim((string) $raw));
        return !in_array($normalized, ['0', 'false', 'off', 'no'], true);
    }

    public function current(): string
    {
        return $this->currentState;
    }

    public function isReady(): bool
    {
        return $this->currentState === self::STATE_READY;
    }

    public function isDisabled(): bool
    {
        return $this->currentState === self::STATE_DISABLED_BY_CONFIG;
    }

    public function isTripped(): bool
    {
        return $this->currentState === self::STATE_TRIPPED;
    }

    public function failureCount(): int
    {
        return $this->failureCount;
    }

    public function tripThreshold(): int
    {
        return $this->tripThreshold;
    }

    public function recordFailure(): string
    {
        if ($this->currentState === self::STATE_READY) {
            $this->failureCount++;
            if ($this->failureCount >= $this->tripThreshold) {
                $this->currentState = self::STATE_TRIPPED;
            }
        } elseif ($this->currentState === self::STATE_TRIPPED) {
            $this->failureCount++;
        }

        return $this->currentState;
    }

    public function resetDocumentCircuit(): void
    {
        $this->failureCount = 0;
        if ($this->currentState === self::STATE_TRIPPED) {
            $this->currentState = $this->baseState;
        }
    }
}
