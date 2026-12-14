<?php

namespace App\Tests\Utils;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class CompactOpenApiAttributesTest extends TestCase {
    public function testLineLimitsForOpenApiAndOtherCode(): void {
        $root = dirname(__DIR__, 2);
        $sourceFile = tempnam(sys_get_temp_dir(), 'oa-lines-') . '.php';
        $configFile = tempnam(sys_get_temp_dir(), 'oa-rules-') . '.xml';
        $sniffs = $root . '/tools/phpcs/Supla/Sniffs/OpenApi/';
        $compact = htmlspecialchars($sniffs . 'CompactAttributesSniff.php', ENT_XML1);
        $length = htmlspecialchars($sniffs . 'LineLengthSniff.php', ENT_XML1);
        $within = str_repeat('a', 190);
        $tooLong = str_repeat('b', 225);
        $overLimit = str_repeat('d', 260);
        $ordinary = str_repeat('c', 200);
        $source = "<?php\nuse OpenApi\\Spec as OAS;\n"
            . "#[OAS\\Schema(\n    description: '$within'\n)]\nclass A {}\n"
            . "#[OAS\\Schema(\n    description: '$tooLong'\n)]\nclass B {}\n"
            . "#[OAS\\Schema(description: '$overLimit')]\nclass C {}\n"
            . "\$ordinary = '$ordinary';\n";
        $config = "<ruleset name=\"OpenApi\"><rule ref=\"$compact\"/><rule ref=\"$length\"><properties>"
            . '<property name="lineLimit" value="160"/><property name="absoluteLineLimit" value="200"/>'
            . '<property name="ignoreComments" value="true"/></properties></rule></ruleset>';
        try {
            file_put_contents($sourceFile, $source);
            file_put_contents($configFile, $config);
            $fixer = new Process([PHP_BINARY, $root . '/vendor/bin/phpcbf', '--standard=' . $configFile, $sourceFile]);
            $fixer->run();
            $fixed = file_get_contents($sourceFile);
            $this->assertStringContainsString("#[OAS\\Schema(description: '$within')]", $fixed);
            $this->assertStringContainsString("#[OAS\\Schema(\n    description: '$tooLong'\n)]", $fixed);

            $check = new Process([PHP_BINARY, $root . '/vendor/bin/phpcs', '--standard=' . $configFile, $sourceFile]);
            $check->run();
            $this->assertSame(1, $check->getExitCode());
            $this->assertStringContainsString('maximum limit of 200 characters', $check->getOutput());
            $this->assertStringContainsString('maximum limit of 250 characters', $check->getOutput());
        } finally {
            unlink($sourceFile);
            unlink($configFile);
            unlink(substr($sourceFile, 0, -4));
            unlink(substr($configFile, 0, -4));
        }
    }

    public function testFixesOnlyShortOpenApiArguments(): void {
        $source = <<<'PHP'
            <?php
            use OpenApi\Spec as OAS;
            #[OAS\Schema(
                component: 'Example',
                properties: [
                    new OAS\Property(
                        property: 'name',
                        schema: new OAS\Schema(
                            type: 'string',
                            description: 'a  b'
                        )
                    )
                ]
            )]
            #[Other(
                value: 'untouched'
            )]
            class Example {}
            #[OAS\Schema(
                // Preserve comments in deliberately expanded attributes.
                component: 'Commented'
            )]
            class Commented {}
            PHP;
        $sourceFile = tempnam(sys_get_temp_dir(), 'oa-source-');
        $configFile = tempnam(sys_get_temp_dir(), 'oa-config-');
        rename($sourceFile, $sourceFile . '.php');
        rename($configFile, $configFile . '.xml');
        $sourceFile .= '.php';
        $configFile .= '.xml';
        $root = dirname(__DIR__, 2);
        $sniff = htmlspecialchars($root . '/tools/phpcs/Supla/Sniffs/OpenApi/CompactAttributesSniff.php', ENT_XML1);
        try {
            file_put_contents($sourceFile, $source);
            file_put_contents($configFile, "<ruleset name=\"OpenApi\"><rule ref=\"$sniff\"/></ruleset>");
            $fixer = new Process([PHP_BINARY, $root . '/vendor/bin/phpcbf', '--standard=' . $configFile, $sourceFile]);
            $fixer->run();
            $this->assertSame(1, $fixer->getExitCode(), $fixer->getErrorOutput() . $fixer->getOutput());
            $fixed = file_get_contents($sourceFile);
            $this->assertStringContainsString(
                "new OAS\\Property(property: 'name', schema: new OAS\\Schema(type: 'string', description: 'a  b'))",
                $fixed
            );
            $this->assertStringContainsString("#[Other(\n    value: 'untouched'\n)]", $fixed);
            $this->assertStringContainsString(
                "#[OAS\\Schema(\n    // Preserve comments in deliberately expanded attributes.\n    component: 'Commented'\n)]",
                $fixed
            );
            $this->assertSame(0, (new Process([PHP_BINARY, '-l', $sourceFile]))->mustRun()->getExitCode());

            $check = new Process([PHP_BINARY, $root . '/vendor/bin/phpcs', '--standard=' . $configFile, $sourceFile]);
            $check->run();
            $this->assertSame(0, $check->getExitCode(), $check->getOutput() . $check->getErrorOutput());
        } finally {
            unlink($sourceFile);
            unlink($configFile);
        }
    }
}
