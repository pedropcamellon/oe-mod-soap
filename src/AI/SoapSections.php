<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

final readonly class SoapSections
{
    public function __construct(
        public string $subjective,
        public string $objective,
        public string $assessment,
        public string $plan
    ) {
    }

    public function toLabeledText(): string
    {
        $sections = [
            'Subjective' => $this->subjective,
            'Objective' => $this->objective,
            'Assessment' => $this->assessment,
            'Plan' => $this->plan,
        ];
        $labeledSections = [];
        foreach ($sections as $label => $text) {
            $text = trim($text);
            $labeledSections[] = $label . ':' . ($text === '' ? '' : ' ' . $text);
        }

        return implode("\n\n", $labeledSections);
    }
}
