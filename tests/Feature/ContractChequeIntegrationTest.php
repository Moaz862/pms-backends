<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Contract;
use App\Models\Cheque;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

/**
 * Simple integration test for contract-to-cheque creation
 * This test uses the actual database without refresh
 */
class ContractChequeIntegrationTest extends TestCase
{
    /** @test */
    public function it_creates_contract_and_posts_cheques_to_listing()
    {
        // Arrange: Prepare contract data
        $startDate = now();
        $endDate = now()->addYear();
        
        $contractData = [
            'reference' => 'TEST-' . now()->format('ymd') . '-' . rand(1000, 9999),
            'property_id' => 2, // Use existing property from your database
            'property_name' => 'Sharjah Tower 1',
            'property_owner' => 'Ahmed Al Mansoori',
            'property_type' => 'Residential',
            'address' => 'Sharjah - Mahatta',
            'unit_id' => null,
            'unit_number' => 'A-101',
            'tenant_id' => null,
            'tenant_name' => 'John Doe Test',
            'tenant_contact' => '+971501234567',
            'tenant_email' => 'john.test@example.com',
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
            'rent_amount' => 100000,
            'security_deposit' => 5000,
            'payment_frequency' => 'QUARTERLY',
            'number_of_installments' => 4,
            'vat_percent' => 0,
            'status' => 'draft',
            'installment_schedule' => [
                [
                    'amount' => 25000,
                    'dueDate' => $startDate->copy()->addMonths(3)->format('Y-m-d')
                ],
                [
                    'amount' => 25000,
                    'dueDate' => $startDate->copy()->addMonths(6)->format('Y-m-d')
                ],
                [
                    'amount' => 25000,
                    'dueDate' => $startDate->copy()->addMonths(9)->format('Y-m-d')
                ],
                [
                    'amount' => 25000,
                    'dueDate' => $endDate->copy()->format('Y-m-d')
                ]
            ],
            'manual_installments' => [],
            'cheque_details' => [
                [
                    'cheque_number' => 'CHQ001',
                    'bank_name' => 'Emirates NBD',
                    'account_number' => '1234567890',
                    'payment_type' => 'Cheque'
                ],
                [
                    'cheque_number' => 'CHQ002',
                    'bank_name' => 'Emirates NBD',
                    'account_number' => '1234567890',
                    'payment_type' => 'Cheque'
                ],
                [
                    'cheque_number' => 'CHQ003',
                    'bank_name' => 'Emirates NBD',
                    'account_number' => '1234567890',
                    'payment_type' => 'Cheque'
                ],
                [
                    'cheque_number' => 'CHQ004',
                    'bank_name' => 'Emirates NBD',
                    'account_number' => '1234567890',
                    'payment_type' => 'Cheque'
                ]
            ],
            'include_utilities' => false,
            'include_internet' => false,
            'include_cleaning' => false,
            'include_parking' => true,
        ];

        // Act: Create contract via API
        $response = $this->postJson('/api/contracts', $contractData);

        // Debug: Output error if failed
        if ($response->status() !== 201) {
            dump($response->json());
            dump($response->getContent());
        }

        // Assert: Contract created successfully
        $response->assertStatus(201);
        $response->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'id',
                'contract_id',
                'reference',
                'property_owner',
                'tenant_name',
            ]
        ]);

        $contractId = $response->json('data.id');
        $contract = Contract::find($contractId);

        // Assert: Contract exists in database
        $this->assertNotNull($contract);
        $this->assertEquals($contractData['reference'], $contract->reference);
        $this->assertEquals($contractData['property_owner'], $contract->property_owner);

        // Assert: Cheques were created
        $cheques = Cheque::where('contract_id', $contractId)->get();
        $this->assertCount(4, $cheques, '4 cheques should be created for 4 installments');

        // Assert: All cheques have status NEW
        foreach ($cheques as $cheque) {
            $this->assertEquals('new', $cheque->status, 'Cheque status should be NEW');
        }

        // Assert: Receipt numbers are generated correctly
        $year = date('Y');
        foreach ($cheques as $cheque) {
            $this->assertNotNull($cheque->receipt, 'Receipt number should not be null');
            $this->assertStringStartsWith("RCP-{$year}-", $cheque->receipt, 'Receipt should start with RCP-YYYY-');
            $this->assertMatchesRegularExpression(
                "/^RCP-{$year}-\d{5}$/",
                $cheque->receipt,
                'Receipt format should be RCP-YYYY-NNNNN'
            );
        }

        // Assert: Property and tenant details are synced
        foreach ($cheques as $cheque) {
            $this->assertEquals($contract->property_id, $cheque->property_id);
            $this->assertEquals($contract->property_name, $cheque->property_name);
            $this->assertEquals($contract->tenant_name, $cheque->tenant_name);
            $this->assertEquals($contractData['property_owner'], $cheque->pay_to);
            $this->assertEquals($contract->tenant_name, $cheque->received_from);
        }

        // Assert: Cheque amounts match installment schedule
        $chequeAmounts = $cheques->pluck('amount')->toArray();
        $expectedAmounts = array_column($contractData['installment_schedule'], 'amount');
        sort($chequeAmounts);
        sort($expectedAmounts);
        $this->assertEquals($expectedAmounts, $chequeAmounts, 'Cheque amounts should match installment schedule');

        // Assert: Fee items are assigned correctly
        $feeItems = $cheques->pluck('fee_item')->filter()->toArray();
        $this->assertContains('1st Installment', $feeItems);
        $this->assertContains('2nd Installment', $feeItems);

        // Act: Retrieve cheques from listing API
        $chequesListResponse = $this->getJson('/api/cheques?contract_id=' . $contractId);

        // Assert: Cheques appear in listing
        $chequesListResponse->assertStatus(200);
        $chequesListData = $chequesListResponse->json('data');
        $this->assertIsArray($chequesListData);
        $this->assertGreaterThanOrEqual(4, count($chequesListData), 'At least 4 cheques should appear in listing');

        // Cleanup: Delete test data
        $this->cleanupTestData($contractId);

        echo "\n✅ TEST PASSED: Contract created and cheques posted to listing successfully!\n";
        echo "   - Contract ID: {$contractId}\n";
        echo "   - Contract Reference: {$contract->reference}\n";
        echo "   - Cheques Created: " . count($cheques) . "\n";
        echo "   - All cheques have status: NEW\n";
        echo "   - All cheques have receipt numbers (RCP-{$year}-XXXXX)\n";
        echo "   - Property owner: {$contractData['property_owner']}\n";
        echo "   - Tenant: {$contractData['tenant_name']}\n\n";
    }

    /** @test */
    public function it_creates_vat_cheques_for_commercial_property()
    {
        // Arrange
        $startDate = now();
        $endDate = now()->addYear();
        
        $contractData = [
            'reference' => 'COMM-TEST-' . now()->format('ymd') . '-' . rand(1000, 9999),
            'property_id' => 2,
            'property_name' => 'Commercial Plaza',
            'property_owner' => 'Dubai Properties LLC',
            'property_type' => 'Commercial',
            'address' => 'Dubai - Business Bay',
            'tenant_name' => 'ABC Trading LLC',
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
            'rent_amount' => 200000,
            'payment_frequency' => 'SEMI_ANNUAL',
            'number_of_installments' => 2,
            'vat_percent' => 5,
            'status' => 'draft',
            'installment_schedule' => [
                ['amount' => 100000, 'dueDate' => $startDate->copy()->addMonths(6)->format('Y-m-d')],
                ['amount' => 100000, 'dueDate' => $endDate->copy()->format('Y-m-d')]
            ],
            'manual_installments' => [],
            'cheque_details' => [
                ['cheque_number' => 'COM001', 'bank_name' => 'ADCB', 'payment_type' => 'Cheque'],
                ['cheque_number' => 'COM002', 'bank_name' => 'ADCB', 'payment_type' => 'Cheque'],
                ['cheque_number' => 'COM003', 'bank_name' => 'ADCB', 'payment_type' => 'Cheque'],
                ['cheque_number' => 'COM004', 'bank_name' => 'ADCB', 'payment_type' => 'Cheque'],
            ],
        ];

        // Act
        $response = $this->postJson('/api/contracts', $contractData);

        // Assert
        $response->assertStatus(201);
        $contractId = $response->json('data.id');
        
        $cheques = Cheque::where('contract_id', $contractId)->get();
        
        // Should have 2 installments + 2 VAT = 4 cheques
        $this->assertCount(4, $cheques, '2 installment cheques + 2 VAT cheques = 4 total');

        // Check VAT cheques exist
        $vatCheques = $cheques->filter(function($cheque) {
            return str_contains(strtolower($cheque->fee_item ?? ''), 'vat');
        });
        
        $this->assertCount(2, $vatCheques, '2 VAT cheques should be created');

        // Cleanup
        $this->cleanupTestData($contractId);

        echo "\n✅ VAT TEST PASSED: Commercial property created with VAT cheques!\n";
        echo "   - Total Cheques: " . count($cheques) . " (2 installments + 2 VAT)\n\n";
    }

    /**
     * Cleanup test data
     */
    protected function cleanupTestData($contractId)
    {
        try {
            // Delete cheques first (due to foreign key)
            Cheque::where('contract_id', $contractId)->delete();
            
            // Delete contract
            Contract::where('id', $contractId)->delete();
            
            echo "   - Test data cleaned up successfully\n";
        } catch (\Exception $e) {
            echo "   - Warning: Cleanup failed: " . $e->getMessage() . "\n";
        }
    }
}
