<?php

namespace App\Enums;

enum GenerationStatus: string
{
    case Submitting = 'submitting';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function isTerminal(): bool
    {
        return $this === self::Succeeded || $this === self::Failed;
    }

    public function canStartProcessing(): bool
    {
        return $this === self::Submitting || $this === self::Queued;
    }

    /** @return list<string> */
    public static function filterValues(): array
    {
        return [self::Queued->value, self::Processing->value, self::Succeeded->value, self::Failed->value];
    }
}
