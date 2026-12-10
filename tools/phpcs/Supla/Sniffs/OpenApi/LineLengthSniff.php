<?php

namespace Supla\Sniffs\OpenApi;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Standards\Generic\Sniffs\Files\LineLengthSniff as GenericLineLengthSniff;

/** Apply a separate line limit to OpenAPI attributes, leaving other PHP unchanged. */
class LineLengthSniff extends GenericLineLengthSniff {
    public $openApiLineLimit = 250;

    private array $openApiLines = [];

    public function process(File $phpcsFile, $stackPtr) {
        $tokens = $phpcsFile->getTokens();
        $source = $phpcsFile->getTokensAsString(0, $phpcsFile->numTokens);
        $this->openApiLines = [];
        if (preg_match('/\buse\s+OpenApi\\\\Spec\s+as\s+(\w+)\s*;/i', $source, $matches)) {
            foreach ($tokens as $index => $token) {
                if ($token['code'] !== T_ATTRIBUTE || !isset($token['attribute_closer'])) {
                    continue;
                }
                $end = $token['attribute_closer'];
                $content = $phpcsFile->getTokensAsString($index, $end - $index + 1);
                if (str_contains($content, $matches[1] . '\\')) {
                    for ($line = $token['line']; $line <= $tokens[$end]['line']; ++$line) {
                        $this->openApiLines[$line] = true;
                    }
                }
            }
        }
        return parent::process($phpcsFile, $stackPtr);
    }

    protected function checkLineLength($phpcsFile, $tokens, $stackPtr) {
        $line = $tokens[$stackPtr - 1]['line'];
        $lineLimit = $this->lineLimit;
        $absoluteLineLimit = $this->absoluteLineLimit;
        if (isset($this->openApiLines[$line])) {
            $this->lineLimit = $this->openApiLineLimit;
            $this->absoluteLineLimit = $this->openApiLineLimit;
        }
        parent::checkLineLength($phpcsFile, $tokens, $stackPtr);
        $this->lineLimit = $lineLimit;
        $this->absoluteLineLimit = $absoluteLineLimit;
    }
}
