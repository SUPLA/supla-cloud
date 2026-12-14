<?php

namespace Supla\Sniffs\OpenApi;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Tokens;

/**
 * Keep short OpenAPI attribute arguments together without touching other attributes.
 */
class CompactAttributesSniff implements Sniff {
    public int $lineLimit = 250;

    private array $aliases = [];

    public function register() {
        return [T_ATTRIBUTE];
    }

    public function process(File $phpcsFile, $stackPtr) {
        $tokens = $phpcsFile->getTokens();
        $attributeEnd = $tokens[$stackPtr]['attribute_closer'] ?? null;
        if ($attributeEnd === null) {
            return;
        }

        $contents = $phpcsFile->getTokensAsString($stackPtr, $attributeEnd - $stackPtr + 1);
        $file = $phpcsFile->getFilename();
        if (!array_key_exists($file, $this->aliases)) {
            $source = $phpcsFile->getTokensAsString(0, $phpcsFile->numTokens);
            $this->aliases[$file] = preg_match('/\buse\s+OpenApi\\\\Spec\s+as\s+(\w+)\s*;/i', $source, $matches)
                ? $matches[1] : null;
        }
        if ($this->aliases[$file] === null || !str_contains($contents, $this->aliases[$file] . '\\')) {
            return;
        }

        for ($i = $stackPtr + 1; $i < $attributeEnd; ++$i) {
            $end = $tokens[$i]['parenthesis_closer'] ?? $tokens[$i]['bracket_closer'] ?? null;
            if ($end === null || $end > $attributeEnd || $tokens[$i]['line'] === $tokens[$end]['line']) {
                continue;
            }

            $replacement = [];
            $compact = '';
            for ($j = $i; $j <= $end; ++$j) {
                if (isset(Tokens::$commentTokens[$tokens[$j]['code']])) {
                    continue 2;
                }
                $text = $tokens[$j]['content'];
                if ($tokens[$j]['code'] === T_WHITESPACE) {
                    $firstWhitespace = $j;
                    while ($j + 1 <= $end && $tokens[$j + 1]['code'] === T_WHITESPACE) {
                        $text .= $tokens[++$j]['content'];
                    }
                    if (str_contains($text, "\n")) {
                        $previous = $firstWhitespace - 1;
                        $next = $j + 1;
                        $text = in_array($tokens[$previous]['content'], ['(', '['], true)
                            || in_array($tokens[$next]['content'], [')', ']'], true) ? '' : ' ';
                        for ($k = $firstWhitespace; $k <= $j; ++$k) {
                            $replacement[$k] = $k === $firstWhitespace ? $text : '';
                        }
                    }
                }
                $compact .= $text;
            }

            $start = $i;
            while ($start > $stackPtr && $tokens[$start - 1]['line'] === $tokens[$i]['line']) {
                --$start;
            }
            $last = $end;
            while ($last < $attributeEnd && $tokens[$last + 1]['line'] === $tokens[$end]['line']) {
                ++$last;
            }
            $prefix = $phpcsFile->getTokensAsString($start, $i - $start);
            if ($start === $stackPtr) {
                $prefix = str_repeat(' ', $tokens[$stackPtr]['column'] - 1) . $prefix;
            }
            $suffix = $phpcsFile->getTokensAsString($end + 1, $last - $end);
            if (strlen($prefix . $compact . $suffix) > $this->lineLimit) {
                continue;
            }

            if ($phpcsFile->addFixableError('Short OpenAPI attribute arguments should fit on one line', $i, 'Compact')) {
                $phpcsFile->fixer->beginChangeset();
                foreach ($replacement as $index => $text) {
                    $phpcsFile->fixer->replaceToken($index, $text);
                }
                $phpcsFile->fixer->endChangeset();
            }
            $i = $end;
        }
    }
}
