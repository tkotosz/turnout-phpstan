<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests;

use PHPUnit\Framework\Assert;

/**
 * For the tests that run `phpstan analyse` on a fixture: the errors its comments expect
 * (`// error: <identifier>: <message start>`, each about the next line of code), and the errors
 * PHPStan reports.
 */
final class PHPStanErrors
{
    /** @return array<string, non-empty-string> "line identifier" → the message's start */
    public static function expected(string $fixture): array
    {
        $expected = [];
        $pending = [];
        foreach (file($fixture, FILE_IGNORE_NEW_LINES) ?: [] as $i => $line) {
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

    /** @return array<string, string> "line identifier" → the message, as PHPStan reports them with this configuration */
    public static function reported(string $config): array
    {
        $phpstan = escapeshellarg(\dirname(__DIR__) . '/vendor/bin/phpstan');
        $config = escapeshellarg($config);
        // a cached result would hide a change in the extension
        exec("$phpstan clear-result-cache --configuration $config 2>&1", $output, $exitCode);
        Assert::assertSame(0, $exitCode, implode("\n", $output));
        $output = [];
        exec("$phpstan analyse --configuration $config --error-format json --no-progress 2>/dev/null", $output);
        $json = implode("\n", $output);

        /** @var array{totals: array{errors: int}, files: array<string, array{messages: list<array{line: int, identifier: string, message: string}>}>} $result */
        $result = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        Assert::assertSame(0, $result['totals']['errors'], 'PHPStan failed outside the fixture: ' . $json);

        $reported = [];
        foreach ($result['files'] as $file) {
            foreach ($file['messages'] as $message) {
                $reported[$message['line'] . ' ' . $message['identifier']] = $message['message'];
            }
        }

        return $reported;
    }

    /**
     * Every error expected is reported on its line, starting as expected, and no other.
     *
     * @param array<string, non-empty-string> $expected
     * @param array<string, string> $reported
     */
    public static function assertSame(array $expected, array $reported): void
    {
        Assert::assertSame(
            array_keys($expected),
            array_keys($reported),
            'errors on these lines: ' . json_encode($reported, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );
        foreach ($expected as $where => $start) {
            Assert::assertStringStartsWith($start, $reported[$where]);
        }
    }
}
