<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Routes misused are reported where they are written: runs `phpstan analyse` on
 * tests/routes/errors.php and compares its errors with the `// error: <identifier>: <message start>`
 * comments there (each about the next line of code).
 */
final class RouteErrorsTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/routes/errors.php';
    private const string CONFIG = __DIR__ . '/routes/phpstan.neon';

    public function testEveryMisuseIsReportedOnItsLine(): void
    {
        $expected = self::expectedErrors();
        $reported = self::reportedErrors();

        self::assertSame(array_keys($expected), array_keys($reported), 'errors on these lines: ' . json_encode($reported, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        foreach ($expected as $where => $start) {
            self::assertStringStartsWith($start, $reported[$where]);
        }
    }

    /** @return array<string, non-empty-string> "line identifier" → the message's start, from the comments in the fixture */
    private static function expectedErrors(): array
    {
        $expected = [];
        $pending = [];
        foreach (file(self::FIXTURE, FILE_IGNORE_NEW_LINES) ?: [] as $i => $line) {
            $line = trim($line);
            if (preg_match('~^// error: (\S+): (.+)$~', $line, $match) === 1) {
                $pending[] = [$match[1], $match[2]];
                continue;
            }
            if ($line === '' || str_starts_with($line, '//')) {
                continue;
            }
            foreach ($pending as [$identifier, $start]) {
                $expected[($i + 1) . " $identifier"] = $start;
            }
            $pending = [];
        }

        return $expected;
    }

    /** @return array<string, string> "line identifier" → the message, as PHPStan reports them */
    private static function reportedErrors(): array
    {
        $phpstan = escapeshellarg(\dirname(__DIR__) . '/vendor/bin/phpstan');
        $config = escapeshellarg(self::CONFIG);
        // a cached result would hide a change in the extension
        exec("$phpstan clear-result-cache --configuration $config 2>&1", $output, $exitCode);
        self::assertSame(0, $exitCode, implode("\n", $output));
        $output = [];
        exec("$phpstan analyse --configuration $config --error-format json --no-progress 2>/dev/null", $output);
        $json = implode("\n", $output);

        /** @var array{totals: array{errors: int}, files: array<string, array{messages: list<array{line: int, identifier: string, message: string}>}>} $result */
        $result = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(0, $result['totals']['errors'], 'PHPStan failed outside the fixture: ' . $json);

        $reported = [];
        foreach ($result['files'] as $file) {
            foreach ($file['messages'] as $message) {
                $reported[$message['line'] . ' ' . $message['identifier']] = $message['message'];
            }
        }

        return $reported;
    }
}
