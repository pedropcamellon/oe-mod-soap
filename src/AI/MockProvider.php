<?php

declare(strict_types=1);

namespace OpenEMR\Modules\Soap\AI;

final class MockProvider implements RefinementProviderInterface
{
    public function testConnection(): ConnectionResult
    {
        return ConnectionResult::success();
    }

    /**
     * Keeps normalized input in Subjective and fills the other sections with fixed mock placeholders.
     */
    public function refine(string $noteText): RefinementResult
    {
        $text = trim($noteText);
        $text = (string) preg_replace('/[ \t]+/', ' ', $text);
        return RefinementResult::success(new SoapSections(
            $text,
            'Mock objective.',
            'Mock assessment.',
            'Mock plan.'
        ));
    }
}
