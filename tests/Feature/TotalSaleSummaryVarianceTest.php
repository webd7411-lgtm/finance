<?php

namespace Tests\Feature;

use App\Models\Cashier;
use App\Models\ShiftClosing;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class TotalSaleSummaryVarianceTest extends TestCase
{
    use DatabaseMigrations;

    public function test_total_sale_summary_shows_shift_variance_with_sales_returns(): void
    {
        $user = User::factory()->create();
        $cashier = Cashier::create(['name' => 'Variance Test Cashier']);

        ShiftClosing::create([
            'date' => now()->toDateString(),
            'shift_type' => 'morning',
            'cashier_id' => $cashier->id,
            'total_sale' => 1000,
            'returns_amount' => 100,
            'difference' => 25,
        ]);

        $response = $this->actingAs($user)->get(route('reports.total-sale-summary', [
            'from_date' => now()->toDateString(),
            'to_date' => now()->toDateString(),
        ]));

        $response->assertOk();
        $this->assertSame(25.0, $response->viewData('totalShiftVariance'));
        $response->assertSee('Shift Variance (already included in total collections)');
        $response->assertSee('+ Rs. 25.00');
    }
}
