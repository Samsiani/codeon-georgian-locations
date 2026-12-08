<?php

declare(strict_types=1);

namespace CodeOn\Framework\Tests\Updates;

use CodeOn\Framework\Updates\UpdateChecker;
use PHPUnit\Framework\TestCase;

final class UpdateCheckerTest extends TestCase
{
    protected function setUp(): void
    {
        wp_test_reset();
    }

    /** @param array<string,mixed> $manifest */
    private function checker(array $manifest): UpdateChecker
    {
        // A cached manifest: manifest() returns it without an HTTP request.
        set_site_transient('codeon-demo_update_manifest', $manifest);
        return new UpdateChecker(
            'codeon-demo',
            'codeon-demo/codeon-demo.php',
            'demo',
            '1.0.0',
            static fn (): string => 'key',
            'https://codeon.ge/plugins/demo',
            '8.1',
            '6.2',
            'CODEON_DEMO_BUILD_ID',
            ['icons' => [], 'banners' => []],
        );
    }

    public function testTestedVersionReachesTheUpdateRowAndTheDetailsPopup(): void
    {
        $checker = $this->checker(['version' => '1.1.0', 'download_url' => 'https://codeon.ge/zip', 'tested' => '7.2']);

        $transient = $checker->injectUpdate((object) ['response' => []]);
        self::assertSame('7.2', $transient->response['codeon-demo/codeon-demo.php']->tested);

        $info = $checker->pluginsApi(false, 'plugin_information', (object) ['slug' => 'codeon-demo']);
        self::assertIsObject($info);
        self::assertSame('7.2', $info->tested);
    }

    public function testMissingTestedVersionIsAnEmptyString(): void
    {
        $checker = $this->checker(['version' => '1.1.0', 'download_url' => 'https://codeon.ge/zip']);

        $transient = $checker->injectUpdate((object) ['response' => []]);
        self::assertSame('', $transient->response['codeon-demo/codeon-demo.php']->tested);

        $info = $checker->pluginsApi(false, 'plugin_information', ['slug' => 'codeon-demo']);
        self::assertIsObject($info);
        self::assertSame('', $info->tested);
    }

    public function testOtherPluginsAndActionsAreLeftAlone(): void
    {
        $checker = $this->checker(['version' => '1.1.0', 'tested' => '7.2']);

        self::assertFalse($checker->pluginsApi(false, 'plugin_information', (object) ['slug' => 'another-plugin']));
        self::assertFalse($checker->pluginsApi(false, 'query_plugins', (object) ['slug' => 'codeon-demo']));
    }
}
