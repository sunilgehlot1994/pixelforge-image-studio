<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class AdminReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admins_cannot_view_the_report(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create())->get('/admin/report')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_report_reconciles_utc_completion_day_with_provider_usage(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create();
        Generation::create([
            'user_id' => $user->id, 'status' => 'succeeded', 'prompt' => 'A mountain',
            'size' => '1024x1024', 'quality' => 'low', 'estimated_provider_nanos' => 100,
            'provider_cost_nanos' => 150, 'user_charge_picos' => 18_750, 'completed_at' => '2026-12-14 23:59:59',
        ]);
        Http::fake(['pixelforge.promptedit.dev/v1/usage*' => Http::response([
            'data' => [['date' => '2026-12-14', 'cost_usd' => '0.000000150']],
        ])]);

        $this->actingAs($admin)->get('/admin/report?start_date=2026-12-14&end_date=2026-12-14')
            ->assertOk()->assertInertia(fn(Assert $page) => $page->component('AdminReport')
                ->where('providerAvailable', true)
                ->where('days.0.local_cost', '0.000000150')
                ->where('days.0.provider_cost', '0.000000150')
                ->where('days.0.difference', '0.00000000000')
                ->where('days.0.credit_spend', '0.00000018750')
                ->where('days.0.profit', '0.00000003750')
                ->where('days.0.users.0.email', $user->email));
        Http::assertSent(fn($request) => str_contains($request->url(), 'start_date=2026-12-14')
            && str_contains($request->url(), 'end_date=2026-12-14'));
    }

    public function test_provider_outage_is_visible_and_local_report_remains_available(): void
    {
        Http::fake(['pixelforge.promptedit.dev/v1/usage*' => Http::response([], 503)]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get('/admin/report?start_date=2026-12-14&end_date=2026-12-14')
            ->assertOk()->assertInertia(fn(Assert $page) => $page
                ->where('providerAvailable', false)->where('days.0.provider_cost', null));
    }
}
