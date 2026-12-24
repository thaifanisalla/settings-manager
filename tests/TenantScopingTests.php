<?php

namespace Mrluke\Settings\Tests;

use Illuminate\Support\Facades\Cache;
use Mrluke\Configuration\Host;
use Mrluke\Settings\Manager;
use Mrluke\Settings\TenantContext;

/**
 * Tenant scoping is the one behaviour in this fork that leaks data when it is
 * wrong, so every path that can carry a value between tenants is covered here:
 * the query, the in-memory bag, and the cache key.
 *
 * @license MIT
 */
class TenantScopingTests extends TestCase
{
    private ?string $tenant = null;

    public function setUp(): void
    {
        parent::setUp();

        TenantContext::resolveUsing(fn () => $this->tenant);
    }

    public function tearDown(): void
    {
        TenantContext::resolveUsing(null);

        parent::tearDown();
    }

    private function manager(): Manager
    {
        return new Manager($this->getManagerConfiguration());
    }

    /**
     * A cached bag, so the cache key is exercised rather than bypassed.
     */
    private function cachedManager(): Manager
    {
        $config = $this->getManagerConfiguration()->toArray();
        $config['bags']['database'] = [
            'driver' => 'database',
            'cache' => true,
            'lifetime' => 60,
        ];

        return new Manager(new Host($config));
    }

    public function testSettingIsStoredAgainstTheCurrentTenant()
    {
        $this->tenant = '7';

        $this->manager()->bag('database')->register('theme', 'dark', 'string');

        $this->assertDatabaseHas('settings', [
            'tenant_id' => '7',
            'bag' => 'database',
            'key' => 'theme',
            'value' => 'dark',
        ]);
    }

    public function testOneTenantCannotReadAnothersSetting()
    {
        $this->tenant = 'alpha';
        $this->manager()->bag('database')->register('theme', 'dark', 'string');

        $this->tenant = 'beta';

        $this->assertNull($this->manager()->bag('database')->get('theme'));
        $this->assertSame('fallback', $this->manager()->bag('database')->get('theme', 'fallback'));
    }

    public function testSameKeyHoldsADifferentValuePerTenant()
    {
        $this->tenant = 'alpha';
        $this->manager()->bag('database')->register('theme', 'dark', 'string');

        $this->tenant = 'beta';
        $this->manager()->bag('database')->register('theme', 'light', 'string');

        $this->tenant = 'alpha';
        $this->assertSame('dark', $this->manager()->bag('database')->get('theme'));

        $this->tenant = 'beta';
        $this->assertSame('light', $this->manager()->bag('database')->get('theme'));
    }

    /**
     * The failure this guards: Manager caches bag instances, and a bag keeps
     * loaded settings in memory. Reusing ONE manager across tenants is exactly
     * what a queue worker does.
     */
    public function testOneManagerReusedAcrossTenantsDoesNotServeStaleData()
    {
        $manager = $this->manager();

        $this->tenant = 'alpha';
        $manager->bag('database')->register('theme', 'dark', 'string');
        $this->assertSame('dark', $manager->bag('database')->get('theme'));

        $this->tenant = 'beta';
        $this->assertNull($manager->bag('database')->get('theme'));

        $manager->bag('database')->register('theme', 'light', 'string');

        $this->tenant = 'alpha';
        $this->assertSame('dark', $manager->bag('database')->get('theme'));
    }

    public function testCacheKeyIsNotSharedBetweenTenants()
    {
        Cache::flush();

        $this->tenant = 'alpha';
        $this->cachedManager()->bag('database')->register('theme', 'dark', 'string');
        $this->assertSame('dark', $this->cachedManager()->bag('database')->get('theme'));

        $this->tenant = 'beta';

        $this->assertNull($this->cachedManager()->bag('database')->get('theme'));
    }

    public function testWithoutAResolverSettingsAreUnscoped()
    {
        TenantContext::resolveUsing(null);

        $this->manager()->bag('database')->register('theme', 'dark', 'string');

        $this->assertDatabaseHas('settings', [
            'tenant_id' => null,
            'key' => 'theme',
        ]);

        $this->assertSame('dark', $this->manager()->bag('database')->get('theme'));
    }

    public function testANullTenantIsNotTreatedAsATenant()
    {
        $this->tenant = null;
        $this->manager()->bag('database')->register('theme', 'shared', 'string');

        $this->tenant = 'alpha';

        $this->assertNull($this->manager()->bag('database')->get('theme'));
    }

    public function testForgetOnlyRemovesTheCurrentTenantsSetting()
    {
        $this->tenant = 'alpha';
        $this->manager()->bag('database')->register('theme', 'dark', 'string');

        $this->tenant = 'beta';
        $this->manager()->bag('database')->register('theme', 'light', 'string');
        $this->manager()->bag('database')->forget('theme');

        $this->assertDatabaseMissing('settings', ['tenant_id' => 'beta', 'key' => 'theme']);
        $this->assertDatabaseHas('settings', ['tenant_id' => 'alpha', 'key' => 'theme']);
    }

    public function testUpdateDoesNotTouchAnotherTenantsRow()
    {
        $this->tenant = 'alpha';
        $this->manager()->bag('database')->register('theme', 'dark', 'string');

        $this->tenant = 'beta';
        $this->manager()->bag('database')->register('theme', 'light', 'string');
        $this->manager()->bag('database')->set('theme', 'solarized');

        $this->assertDatabaseHas('settings', ['tenant_id' => 'alpha', 'value' => 'dark']);
        $this->assertDatabaseHas('settings', ['tenant_id' => 'beta', 'value' => 'solarized']);
    }
}
