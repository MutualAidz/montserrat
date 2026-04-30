<?php

namespace Tests\Feature\Http\Controllers;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * @see \App\Http\Controllers\GateController
 */
final class HealthControllerTest extends TestCase
{
    use DatabaseTransactions;
    use withFaker;

    // TODO: develop funcitonal tests
    // for now, I am not actually going to test the functionality but just ensure the controller methods function

    #[Test]
    public function index_returns_an_ok_response(): void
    {
        $user = $this->createUserWithPermission('show-admin-menu');

        $response = $this->actingAs($user)->get(route('admin.health.index'));

        $response->assertOk();
        $response->assertViewIs('health.index');
        $response->assertViewHas('results');
        $response->assertSeeText('Database Health Checks');
    }

    #[Test]
    public function check_reconciled_balance_transactions_missing_payments_only_returns_reconciled_transactions_without_active_payments(): void
    {
        $user = $this->createUserWithPermission('show-admin-menu');
        $controller = new \App\Http\Controllers\HealthController;

        $targetBalanceTransactionId = 'txn_issue_563_target';

        DB::table('stripe_balance_transaction')->insert([
            [
                'payout_id' => 'po_target',
                'balance_transaction_id' => $targetBalanceTransactionId,
                'charge_id' => 'ch_target',
                'description' => 'Target reconciled transaction without payment',
                'total_amount' => 42.50,
                'reconcile_date' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payout_id' => 'po_unreconciled',
                'balance_transaction_id' => 'txn_issue_563_unreconciled',
                'charge_id' => 'ch_unreconciled',
                'description' => 'Unreconciled transaction should be excluded',
                'total_amount' => 20.00,
                'reconcile_date' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payout_id' => 'po_with_active_payment',
                'balance_transaction_id' => 'txn_issue_563_with_active_payment',
                'charge_id' => 'ch_with_active_payment',
                'description' => 'Reconciled transaction with active payment should be excluded',
                'total_amount' => 30.00,
                'reconcile_date' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payout_id' => 'po_with_soft_deleted_payment',
                'balance_transaction_id' => 'txn_issue_563_with_soft_deleted_payment',
                'charge_id' => 'ch_with_soft_deleted_payment',
                'description' => 'Reconciled transaction with soft-deleted payment should be included',
                'total_amount' => 35.00,
                'reconcile_date' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $sbtWithActivePaymentId = DB::table('stripe_balance_transaction')
            ->where('balance_transaction_id', 'txn_issue_563_with_active_payment')
            ->value('id');
        $sbtWithSoftDeletedPaymentId = DB::table('stripe_balance_transaction')
            ->where('balance_transaction_id', 'txn_issue_563_with_soft_deleted_payment')
            ->value('id');

        DB::table('Donations_payment')->insert([
            'stripe_balance_transaction_id' => $sbtWithActivePaymentId,
            'payment_amount' => 30.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('Donations_payment')->insert([
            'stripe_balance_transaction_id' => $sbtWithSoftDeletedPaymentId,
            'payment_amount' => 35.00,
            'deleted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $results = $this->actingAs($user)->app->call([$controller, 'check_reconciled_balance_transactions_missing_payments']);
        $returnedIds = $results->pluck('balance_transaction_id')->all();

        $this->assertContains($targetBalanceTransactionId, $returnedIds);
        $this->assertContains('txn_issue_563_with_soft_deleted_payment', $returnedIds);
        $this->assertNotContains('txn_issue_563_unreconciled', $returnedIds);
        $this->assertNotContains('txn_issue_563_with_active_payment', $returnedIds);
    }
}
