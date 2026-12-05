<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Party;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class PurchaseBillDateTest extends TestCase
{
    use DatabaseMigrations;

    public function test_purchase_bill_date_is_limited_to_the_previous_month(): void
    {
        $user = User::factory()->create();
        $account = Account::create([
            'name' => 'Test Cash Account',
            'type' => 'cash',
            'opening_balance' => 0,
            'current_balance' => 0,
        ]);
        $party = Party::create([
            'name' => 'Date Limit Supplier',
            'type' => 'supplier',
            'opening_balance' => 0,
            'current_balance' => 0,
        ]);
        $minimumDate = now()->subMonth()->toDateString();
        $tooOldDate = now()->subMonth()->subDay()->toDateString();

        $this->actingAs($user)
            ->from(route('transactions.index'))
            ->post(route('transactions.store'), [
                'date' => $tooOldDate,
                'type' => 'purchase_bill',
                'party_id' => $party->id,
                'account_id' => $account->id,
                'amount' => 100,
            ])
            ->assertSessionHasErrors('date');

        $this->post(route('transactions.store'), [
            'date' => $minimumDate,
            'type' => 'purchase_bill',
            'party_id' => $party->id,
            'account_id' => $account->id,
            'amount' => 100,
        ])->assertSessionDoesntHaveErrors('date');

        $formResponse = $this->get(route('transactions.index'));
        $formResponse->assertOk();
        $formResponse->assertSee('Bill Date');
        $formResponse->assertSee('min="' . $minimumDate . '"', false);
    }
}
