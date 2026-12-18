<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class NoSoapWritePathTest extends TestCase
{
    public function testModuleSourceDoesNotWriteToOpenEmrSoapForms(): void
    {
        $moduleRoot = dirname(__DIR__);
        $writePattern = '/\b(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+'
            . '(?:(?:[`"]?[A-Za-z0-9_]+[`"]?)\s*\.\s*)?'
            . '[`"]?(?:form_soap|forms)[`"]?\b/i';
        $violations = [];

        foreach (['src', 'public'] as $directory) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(
                    $moduleRoot . DIRECTORY_SEPARATOR . $directory,
                    FilesystemIterator::SKIP_DOTS
                )
            );

            foreach ($files as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }

                $source = file_get_contents($file->getPathname());
                self::assertNotFalse($source);
                if (preg_match($writePattern, $source, $match) === 1) {
                    $violations[] = $file->getPathname() . ': ' . $match[0];
                }
            }
        }

        self::assertSame([], $violations, implode("\n", $violations));
    }
}
