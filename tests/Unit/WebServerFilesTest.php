<?php

namespace App\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What nginx writes in its own answers holds nothing decoded from the visitor's address, and never leads back to http.
 *
 * $uri is the decoded path. $scheme is http behind the proxy, which holds the certificate.
 */
final class WebServerFilesTest extends TestCase
{
    private const FOLDER = __DIR__.'/../../deployments/docker/';

    /** @return iterable<string, array{string}> */
    public static function files(): iterable
    {
        foreach (glob(self::FOLDER.'{web,proxy}/{conf.d,conf.d.dev}/*.conf', \GLOB_BRACE) as $file) {
            yield substr($file, \strlen(self::FOLDER)) => [$file];
        }
    }

    #[DataProvider('files')]
    public function testAnAnswerHoldsNothingDecodedFromTheAddress(string $file): void
    {
        $lines = preg_replace('/#.*$/m', '', file_get_contents($file));

        preg_match_all('/\b(?:return|add_header|error_page)\s[^;{}]*;/', $lines, $answers);
        foreach ($answers[0] as $answer) {
            self::assertDoesNotMatchRegularExpression('/\$(?:uri|document_uri|args?|query_string|scheme|\d)\b|\$arg_/', $answer);
        }

        // A rewrite answers a redirect too, but for one that stays inside the server (break, last).
        preg_match_all('/\brewrite\s[^;]*;/', $lines, $rewrites);
        foreach ($rewrites[0] as $rewrite) {
            self::assertMatchesRegularExpression('/\s(?:break|last);$/', $rewrite);
        }
    }
}
