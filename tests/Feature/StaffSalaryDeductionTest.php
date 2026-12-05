<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Party;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StaffSalaryDeductionTest extends TestCase
{
    use DatabaseMigrations;

    public function test_purchase_return_deducts_staff_salary_and_reverses_correctly_when_deleted(): void
    {
        $user = User::factory()->create(['role' => 'owner']);
        $account = Account::create([
            'name' => 'Staff Salary Test Cash',
            'type' => 'cash',
            'opening_balance' => 0,
            'current_balance' => 0,
        ]);
        $party = Party::create([
            'name' => 'Salary Test Staff',
            'type' => 'staff',
            'opening_balance' => 0,
            'current_balance' => 0,
        ]);

        DB::statement('PRAGMA ignore_check_constraints = ON');
        try {
            $salaryBill = Transaction::create([
                'date' => now()->subDays(2)->toDateString(),
                'type' => 'purchase_bill',
                'party_id' => $party->id,
                'account_id' => $account->id,
                'amount' => 100,
                'created_by' => $user->id,
            ]);
            Transaction::create([
                'date' => now()->subDay()->toDateString(),
                'type' => 'payment_out',
                'party_id' => $party->id,
                'account_id' => $account->id,
                'amount' => 40,
                'created_by' => $user->id,
            ]);
            $this->assertEquals(-60, $party->recalculateCurrentBalance());

            $this->actingAs($user)
                ->post(route('transactions.store'), [
                    'date' => now()->toDateString(),
                    'type' => 'purchase_return',
                    'party_id' => $party->id,
                    'account_id' => $account->id,
                    'amount' => 60,
                    'original_transaction_id' => $salaryBill->id,
                ])
                ->assertRedirect(route('transactions.index', ['view' => 'returns']))
                ->assertSessionHas('success', 'Purchase Return recorded and staff salary deduction applied successfully.');
        } finally {
            DB::statement('PRAGMA ignore_check_constraints = OFF');
        }

        $purchaseReturn = Transaction::where('type', 'purchase_return')->firstOrFail();
        $this->assertEquals(0, $party->refresh()->recalculateCurrentBalance());

        $ledgerResponse = $this->get(route('ledgers.party', [
            'party_id' => $party->id,
            'from_date' => now()->toDateString(),
            'to_date' => now()->toDateString(),
        ]));
        $ledgerResponse->assertOk();
        $entry = $ledgerResponse->viewData('transactions')->first();
        $this->assertSame('purchase_return', $entry->type);
        $this->assertEquals(60, $entry->debit);
        $this->assertEquals(0, $entry->credit);
        $this->assertEquals(0, $entry->running_balance);
        $this->assertEquals(0, $ledgerResponse->viewData('closingBalance'));

        $purchaseReturn->status = 'submitted';
        $purchaseReturn->save();
        $this->delete(route('transactions.destroy', $purchaseReturn), [
            'delete_reason' => 'Incorrect salary deduction',
        ])->assertRedirect(route('transactions.index'));

        $this->assertEquals(-60, $party->refresh()->recalculateCurrentBalance());
    }
}
