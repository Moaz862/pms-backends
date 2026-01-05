<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VendorInvoice;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayeeLedgerController extends Controller
{
    /**
     * Get payee ledger report
     */
    public function getPayeeLedger(Request $request)
    {
        $request->validate([
            'payee_id' => 'required',
            'payee_type' => 'required|in:vendor,owner,tenant,user',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        $payeeId = $request->payee_id;
        $payeeType = $request->payee_type;
        $startDate = $request->start_date;
        $endDate = $request->end_date;

        try {
            // Get payee details
            $payeeDetails = $this->getPayeeDetails($payeeId, $payeeType);
            
            if (!$payeeDetails) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payee not found'
                ], 404);
            }

            // Get transactions based on payee type
            $transactions = $this->getTransactions($payeeId, $payeeType, $startDate, $endDate);
            
            // Calculate summary
            $summary = $this->calculateSummary($transactions);

            return response()->json([
                'success' => true,
                'payee_details' => $payeeDetails,
                'transactions' => $transactions,
                'summary' => $summary,
                'period' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error('Error generating payee ledger', [
                'error' => $e->getMessage(),
                'payee_id' => $payeeId,
                'payee_type' => $payeeType
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to generate payee ledger',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get payee details
     */
    private function getPayeeDetails($payeeId, $payeeType)
    {
        if ($payeeType === 'user') {
            $user = User::find($payeeId);
            if ($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'type' => 'Employee',
                    'email' => $user->email,
                    'phone' => $user->phone ?? null
                ];
            }
        } else {
            $contact = Contact::where('id', $payeeId)->first();
            if ($contact) {
                return [
                    'id' => $contact->id,
                    'name' => $contact->name,
                    'type' => ucfirst($payeeType),
                    'email' => $contact->email,
                    'phone' => $contact->phone
                ];
            }
        }

        return null;
    }

    /**
     * Get transactions for the payee
     */
    private function getTransactions($payeeId, $payeeType, $startDate, $endDate)
    {
        $transactions = [];
        
        // Get vendor invoices
        if ($payeeType === 'vendor') {
            $invoices = VendorInvoice::where('vendor_id', $payeeId)
                ->whereBetween('invoice_date', [$startDate, $endDate])
                ->whereIn('status', ['SUBMITTED', 'APPROVED', 'PAID', 'PARTIALLY_PAID'])
                ->orderBy('invoice_date')
                ->orderBy('id')
                ->get();

            $runningBalance = 0;

            foreach ($invoices as $invoice) {
                // Invoice creates a debit (amount owed)
                $runningBalance += $invoice->total_amount;
                
                $transactions[] = [
                    'id' => 'INV-' . $invoice->id,
                    'date' => $invoice->invoice_date,
                    'type' => 'INVOICE',
                    'reference' => $invoice->invoice_number,
                    'description' => $invoice->description ?? 'Vendor invoice',
                    'debit' => (float)$invoice->total_amount,
                    'credit' => 0,
                    'balance' => $runningBalance,
                    'status' => $invoice->status
                ];

                // Get payments for this invoice
                $payments = DB::table('invoice_payments')
                    ->where('vendor_invoice_id', $invoice->id)
                    ->get();

                foreach ($payments as $payment) {
                    $runningBalance -= $payment->allocated_amount;
                    
                    // Get payment voucher details
                    $paymentVoucher = DB::table('payables')
                        ->where('id', $payment->payable_id)
                        ->first();

                    $transactions[] = [
                        'id' => 'PAY-' . $payment->id,
                        'date' => $payment->allocation_date,
                        'type' => 'PAYMENT',
                        'reference' => $paymentVoucher ? $paymentVoucher->voucher_number : 'PAY-' . $payment->id,
                        'description' => 'Payment for ' . $invoice->invoice_number,
                        'debit' => 0,
                        'credit' => (float)$payment->allocated_amount,
                        'balance' => $runningBalance,
                        'status' => 'PAID'
                    ];
                }
            }
        } elseif ($payeeType === 'user') {
            // Employee advances
            $invoices = VendorInvoice::where('payee_id', $payeeId)
                ->where('payee_type', 'user')
                ->where('payable_type', 'EMPLOYEE_ADVANCE')
                ->whereBetween('invoice_date', [$startDate, $endDate])
                ->whereIn('status', ['SUBMITTED', 'APPROVED', 'PAID', 'PARTIALLY_PAID'])
                ->orderBy('invoice_date')
                ->orderBy('id')
                ->get();

            $runningBalance = 0;

            foreach ($invoices as $invoice) {
                $runningBalance += $invoice->total_amount;
                
                $transactions[] = [
                    'id' => 'ADV-' . $invoice->id,
                    'date' => $invoice->invoice_date,
                    'type' => 'INVOICE',
                    'reference' => $invoice->invoice_number,
                    'description' => $invoice->description ?? 'Employee advance',
                    'debit' => (float)$invoice->total_amount,
                    'credit' => 0,
                    'balance' => $runningBalance,
                    'status' => $invoice->status
                ];

                // Get payments
                $payments = DB::table('invoice_payments')
                    ->where('vendor_invoice_id', $invoice->id)
                    ->get();

                foreach ($payments as $payment) {
                    $runningBalance -= $payment->allocated_amount;
                    
                    $transactions[] = [
                        'id' => 'PAY-' . $payment->id,
                        'date' => $payment->created_at,
                        'type' => 'PAYMENT',
                        'reference' => 'PAY-' . $payment->id,
                        'description' => 'Payment for advance',
                        'debit' => 0,
                        'credit' => (float)$payment->allocated_amount,
                        'balance' => $runningBalance,
                        'status' => 'PAID'
                    ];
                }
            }
        }
        // TODO: Add support for owner and tenant transactions

        // Sort by date (most recent first)
        usort($transactions, function($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });

        return $transactions;
    }

    /**
     * Calculate summary
     */
    private function calculateSummary($transactions)
    {
        $totalDebits = 0;
        $totalCredits = 0;
        $closingBalance = 0;

        foreach ($transactions as $txn) {
            $totalDebits += $txn['debit'];
            $totalCredits += $txn['credit'];
        }

        $closingBalance = $totalDebits - $totalCredits;

        return [
            'opening_balance' => 0, // Could be calculated from previous periods
            'total_debits' => $totalDebits,
            'total_credits' => $totalCredits,
            'closing_balance' => $closingBalance,
            'transaction_count' => count($transactions)
        ];
    }
}

