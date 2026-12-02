<?php

namespace Tests\Feature;

use App\Services\Tagore\PlatformHealthService;
use Tests\TestCase;

class TagorePlatformHealthServiceTest extends TestCase
{
    public function test_owner_platform_health_uses_real_probes_and_does_not_fake_host_level_success(): void
    {
        $snapshot = app(PlatformHealthService::class)->snapshot();

        $this->assertSame('healthy', $snapshot['checks']['database']['status']);
        $this->assertContains($snapshot['checks']['cache']['status'], ['healthy', 'critical']);
        $this->assertContains($snapshot['checks']['queue']['status'], ['healthy', 'warning', 'critical']);
        $this->assertContains($snapshot['checks']['storage']['status'], ['healthy', 'warning', 'critical']);
        $this->assertSame('not_configured', $snapshot['checks']['backup']['status']);
        $this->assertSame('not_configured', $snapshot['checks']['tls']['status']);
        $this->assertSame('not_configured', $snapshot['checks']['container']['status']);
        $this->assertContains($snapshot['overall_status'], ['warning', 'healthy', 'critical']);
        $this->assertSame('Connected', $snapshot['database']);
    }
}
