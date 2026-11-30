<?php

/**
 * The markup of the pages reads without its style: no separator written as text between items, the style draws it (w4os-dot).
 */
describe('The templates of the helpers', function () {
    test('write no separator between items as text: the dot is the style, so a page reads without it and is not read out', function () {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/templates', FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            // The text of the markup alone: no comment, no tag, no expression of Twig
            $text = (string) preg_replace('/\{#.*?#\}|\{%.*?%\}|\{\{.*?\}\}/s', '', (string) file_get_contents((string) $file));
            preg_match('/[·›»‹«•]|&(middot|raquo|laquo|rsaquo|lsaquo|bull);|>\s*\|\s*</u', $text) === 1 && $found[] = $file->getFilename();
        }

        expect($found)->toBe([])
            ->and((string) file_get_contents(dirname(__DIR__, 2) . '/templates/layouts/base-layout.twig'))->toContain('<span class="w4os-dot">');
    });
});
