<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

final readonly class RefinementResult
{
    private function __construct(
        public ?string $text,
        public ?SoapSections $sections,
        public ?AIFailure $failure
    ) {
    }

    public static function success(SoapSections $sections): self
    {
        return new self($sections->toLabeledText(), $sections, null);
    }

    public static function failure(AIFailure $failure): self
    {
        return new self(null, null, $failure);
    }

    public function isSuccessful(): bool
    {
        return $this->failure === null;
    }
}
